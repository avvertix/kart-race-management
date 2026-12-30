<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\EnrollmentStatus;
use App\Enums\LicenceRequestPaymentStatus;
use App\Enums\LicenceSource;
use App\Enums\PromoCodeStatus;
use App\Models\Enrollment;
use App\Models\Licence;
use App\Models\LicenceRequest;
use App\Models\PromoCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What happens to the Enrollments, Licence Requests and Licences of an account when it is deleted: what is paid,
 * confirmed or issued stays for the organizer without an owner, the rest is closed. See
 * docs/reference/lifecycles.md#deleted-accounts.
 */
final class AccountRecords
{
    /**
     * @param  Collection<int, Enrollment>  $enrollments
     * @param  Collection<int, LicenceRequest>  $licenceRequests
     * @param  Collection<int, Licence>  $licences
     * @param  Collection<int, PromoCode>  $promoCodes  those with something left to use
     */
    private function __construct(
        public readonly int $userId,
        private readonly Collection $enrollments,
        private readonly Collection $licenceRequests,
        private readonly Collection $licences,
        private readonly Collection $promoCodes,
    ) {}

    /**
     * The records of the account with the given id, which may be deleted already.
     *
     * @param  bool  $lock  lock the Enrollments and the Licence Requests for update, inside a transaction
     */
    public static function of(int $userId, bool $lock = false): self
    {
        $enrollments = Enrollment::query()
            ->where('user_id', $userId)
            ->with(['championship', 'licence', 'licenceRequest', 'payments', 'creditPromoCode.championship'])
            ->orderBy('id')
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())
            ->get();

        $licenceRequests = LicenceRequest::query()
            ->where('user_id', $userId)
            ->orderBy('id')
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())
            ->get();

        return new self(
            $userId,
            $enrollments,
            $licenceRequests,
            Licence::query()->where('user_id', $userId)->orderBy('id')->get(),
            self::unusedPromoCodes($userId, $enrollments),
        );
    }

    /**
     * What has a payment proof waiting for the organizer: the account can't be deleted until it is reviewed.
     *
     * @return Collection<int, string>
     */
    public function underReview(): Collection
    {
        return $this->enrollments
            ->filter(fn (Enrollment $enrollment): bool => $enrollment->status->isActive() && $enrollment->hasPaymentUnderReview())
            ->map(fn (Enrollment $enrollment): string => $this->describeEnrollment($enrollment))
            ->toBase()
            ->concat($this->licenceRequests
                ->filter(fn (LicenceRequest $licenceRequest): bool => ! $licenceRequest->status->isClosed() && $licenceRequest->payment_status === LicenceRequestPaymentStatus::PaymentSubmitted)
                ->map(fn (LicenceRequest $licenceRequest): string => $this->describeLicenceRequest($licenceRequest)))
            ->values();
    }

    /**
     * What the person can't recover once the account is deleted, by kind, empty kinds left out.
     *
     * @return Collection<string, Collection<int, string>>
     */
    public function lost(): Collection
    {
        return collect([
            (string) __('Enrollments') => $this->lostEnrollments()->map(fn (Enrollment $enrollment): string => $this->describeEnrollment($enrollment)),
            (string) __('Licence requests') => $this->paidLicenceRequests()->map(fn (LicenceRequest $licenceRequest): string => $this->describeLicenceRequest($licenceRequest)),
            (string) __('Issued licences') => $this->issuedLicences()->map(fn (Licence $licence): string => collect([$licence->holder->fullName(), $licence->licenceTypeLabel(), (string) $licence->validity_year])->filter()->join(' · ')),
            (string) __('Promo codes') => $this->promoCodes->map(fn (PromoCode $promoCode): string => collect([$promoCode->code, $promoCode->championship->title, $promoCode->mode->describe($promoCode->entitlement->remaining ?? $promoCode->amount)])->join(' · ')),
        ])
            ->map(fn (Collection $descriptions): Collection => $descriptions->toBase()->values())
            ->filter(fn (Collection $descriptions): bool => $descriptions->isNotEmpty());
    }

    /**
     * Whether deleting the account closes something still open.
     */
    public function hasSomethingToClose(): bool
    {
        return $this->enrollmentsToWithdraw()->isNotEmpty() || $this->licenceRequestsToClose()->isNotEmpty() || $this->licencesToDelete()->isNotEmpty();
    }

    /**
     * Identifies what is lost, to tell whether it changed since the person was warned. Null when nothing is lost.
     */
    public function fingerprint(): ?string
    {
        $lost = [
            ...$this->lostEnrollments()->map(fn (Enrollment $enrollment): string => "enrollment:{$enrollment->ulid}:{$enrollment->status->value}:{$enrollment->paidAmount()}"),
            ...$this->paidLicenceRequests()->map(fn (LicenceRequest $licenceRequest): string => "licence-request:{$licenceRequest->ulid}"),
            ...$this->issuedLicences()->map(fn (Licence $licence): string => "licence:{$licence->ulid}"),
            ...$this->promoCodes->map(fn (PromoCode $promoCode): string => "promo-code:{$promoCode->ulid}"),
        ];

        return $lost === [] ? null : hash('sha256', implode('|', $lost));
    }

    /**
     * The submitted Enrollments with no payment.
     *
     * @return Collection<int, Enrollment>
     */
    public function enrollmentsToWithdraw(): Collection
    {
        return $this->enrollments->filter(fn (Enrollment $enrollment): bool => $enrollment->status === EnrollmentStatus::Submitted
            && ! $enrollment->hasPaymentUnderReview()
            && $enrollment->paidAmount() === 0);
    }

    /**
     * The open Licence Requests with no payment, unless an Enrollment that stays waits for them.
     *
     * @return Collection<int, LicenceRequest>
     */
    public function licenceRequestsToClose(): Collection
    {
        $awaited = $this->stayingEnrollments()->whereNotNull('licence_request_id')->pluck('licence_request_id')->all();

        return $this->licenceRequests->filter(fn (LicenceRequest $licenceRequest): bool => ! $licenceRequest->status->isClosed()
            && ! in_array($licenceRequest->payment_status, [LicenceRequestPaymentStatus::Paid, LicenceRequestPaymentStatus::PaymentSubmitted], true)
            && ! in_array($licenceRequest->getKey(), $awaited, true));
    }

    /**
     * The Licences not issued on the platform, unless an Enrollment that stays, or whose payment stays, names them.
     *
     * @return Collection<int, Licence>
     */
    public function licencesToDelete(): Collection
    {
        $needed = $this->stayingEnrollments()
            ->concat($this->lostEnrollments())
            ->flatMap(fn (Enrollment $enrollment): array => [$enrollment->licence_id, $enrollment->competitor_licence_id])
            ->filter()
            ->all();

        return $this->licences->filter(fn (Licence $licence): bool => $licence->source !== LicenceSource::Emitted && ! in_array($licence->getKey(), $needed, true));
    }

    /**
     * The Enrollments that are confirmed, or whose payment was not turned into a promo code.
     *
     * @return Collection<int, Enrollment>
     */
    public function lostEnrollments(): Collection
    {
        return $this->enrollments->filter(fn (Enrollment $enrollment): bool => $enrollment->status === EnrollmentStatus::Confirmed
            || ($enrollment->paidAmount() > 0 && $enrollment->credited_at === null));
    }

    /**
     * The promo codes the User claimed and did not use up, and those issued for their Enrollments and not claimed yet, in
     * championships not over.
     *
     * @param  Collection<int, Enrollment>  $enrollments
     * @return Collection<int, PromoCode>
     */
    private static function unusedPromoCodes(int $userId, Collection $enrollments): Collection
    {
        return PromoCode::query()
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query
                    ->where('status', PromoCodeStatus::Claimed)
                    ->where('claimed_by_user_id', $userId)
                    ->whereHas('entitlement', fn (Builder $query) => $query->where('remaining', '>', 0)))
                ->orWhere(fn (Builder $query) => $query
                    ->where('status', PromoCodeStatus::Unclaimed)
                    ->whereIn('id', $enrollments->pluck('credit_promo_code_id')->filter())))
            ->whereHas('championship', fn (Builder $query) => $query->whereNull('end_at')->orWhere('end_at', '>=', today()))
            ->with(['championship', 'entitlement'])
            ->orderBy('id')
            ->get();
    }

    /**
     * The paid Licence Requests no Licence was issued from, those rejected with a payment reported included.
     *
     * @return Collection<int, LicenceRequest>
     */
    private function paidLicenceRequests(): Collection
    {
        return $this->licenceRequests->filter(fn (LicenceRequest $licenceRequest): bool => $licenceRequest->licence_id === null
            && ($licenceRequest->payment_status === LicenceRequestPaymentStatus::Paid
                || ($licenceRequest->status->isClosed() && $licenceRequest->payment_status === LicenceRequestPaymentStatus::PaymentSubmitted)));
    }

    /**
     * @return Collection<int, Licence>
     */
    private function issuedLicences(): Collection
    {
        return $this->licences->where('source', LicenceSource::Emitted);
    }

    /**
     * The active Enrollments that name one of the account's Licences or Licence Requests and are not withdrawn with it,
     * those of other accounts included.
     *
     * @return Collection<int, Enrollment>
     */
    private function stayingEnrollments(): Collection
    {
        return Enrollment::query()
            ->active()
            ->whereKeyNot($this->enrollmentsToWithdraw()->pluck('id')->all())
            ->where(fn (Builder $query) => $query
                ->whereIn('licence_id', $this->licences->pluck('id'))
                ->orWhereIn('competitor_licence_id', $this->licences->pluck('id'))
                ->orWhereIn('licence_request_id', $this->licenceRequests->pluck('id')))
            ->get()
            ->toBase();
    }

    private function describeEnrollment(Enrollment $enrollment): string
    {
        $paid = $enrollment->paidAmount();

        return collect([
            $enrollment->championship->title,
            $enrollment->driverName(),
            $enrollment->status->label(),
            $paid > 0 ? (string) __('Paid: :amount', ['amount' => $enrollment->currency->format($paid)]) : null,
        ])->filter()->join(' · ');
    }

    private function describeLicenceRequest(LicenceRequest $licenceRequest): string
    {
        return collect([
            $licenceRequest->displayName(),
            $licenceRequest->licenceTypeLabel(),
            $licenceRequest->amountLabel(),
        ])->filter()->join(' · ');
    }
}
