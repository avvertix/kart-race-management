<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\BibReservationStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\LicenceSource;
use App\Enums\PaymentStatus;
use App\Models\Enrollment;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * The last thing that happened to an Enrollment, its payments, race number, Licence or Licence Request.
 */
class EnrollmentActivity
{
    private function __construct(
        public readonly string $label,
        public readonly CarbonInterface $at,
    ) {}

    /**
     * What happened last. Of things that happened together the first listed counts, e.g. confirming the Enrollment also
     * confirms its race number. Keep the dates the same as in latestFirst().
     */
    public static function latestOf(Enrollment $enrollment): self
    {
        $licence = $enrollment->licence;
        $licenceRequest = $enrollment->licenceRequest;
        $payment = $enrollment->payments->sortByDesc('updated_at')->first();
        $reservation = $enrollment->reservations
            ->filter(fn ($reservation): bool => $reservation->status->holdsTheNumber())
            ->sortByDesc('updated_at')
            ->first();

        return collect([
            $enrollment->status->isActive() ? null : [
                $enrollment->status === EnrollmentStatus::Withdrawn ? __('Enrollment withdrawn') : __('Enrollment rejected'),
                $enrollment->updated_at,
            ],
            [__('Enrollment confirmed'), $enrollment->confirmed_at],
            [__('Enrollment submitted'), $enrollment->created_at],
            $licence?->source === LicenceSource::Emitted
                ? [__('Licence emitted'), $licence->created_at]
                : [__('Licence verified'), $licence?->verified_at],
            $licenceRequest === null ? null : [$licenceRequest->status->subjectLabel(), $licenceRequest->updated_at],
            $payment === null ? null : [
                match ($payment->status) {
                    PaymentStatus::Submitted => __('Payment proof uploaded'),
                    PaymentStatus::Rejected => __('Payment rejected'),
                    default => __('Payment confirmed'),
                },
                $payment->updated_at,
            ],
            $reservation === null ? null : [
                $reservation->status === BibReservationStatus::Confirmed ? __('Race number confirmed') : __('Race number picked'),
                $reservation->updated_at,
            ],
        ])
            ->filter(fn (?array $activity): bool => $activity !== null && $activity[1] !== null)
            ->map(fn (array $activity): self => new self((string) $activity[0], $activity[1]))
            ->sortByDesc(fn (self $activity): int => $activity->at->getTimestamp())
            ->firstOrFail();
    }

    /**
     * Order the Enrollments by their last activity, the most recent first.
     *
     * @param  Builder<Enrollment>  $query
     */
    public static function latestFirst(Builder $query): void
    {
        $query->orderByRaw(<<<'SQL'
            greatest(
                enrollments.created_at,
                coalesce(enrollments.confirmed_at, enrollments.created_at),
                case when enrollments.status in (?, ?) then enrollments.updated_at else enrollments.created_at end,
                coalesce((select case when licences.source = ? then licences.created_at else licences.verified_at end from licences where licences.id = enrollments.licence_id), enrollments.created_at),
                coalesce((select licence_requests.updated_at from licence_requests where licence_requests.id = enrollments.licence_request_id), enrollments.created_at),
                coalesce((select max(payments.updated_at) from payments where payments.payable_type = ? and payments.payable_id = enrollments.id), enrollments.created_at),
                coalesce((select max(bib_reservations.updated_at) from bib_reservations where bib_reservations.enrollment_id = enrollments.id and bib_reservations.status <> ?), enrollments.created_at)
            ) desc
            SQL, [
            EnrollmentStatus::Rejected->value,
            EnrollmentStatus::Withdrawn->value,
            LicenceSource::Emitted->value,
            (new Enrollment)->getMorphClass(),
            BibReservationStatus::Released->value,
        ])->latest('id');
    }
}
