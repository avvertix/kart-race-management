<?php

declare(strict_types=1);

namespace App\Actions\LicenceRequests;

use App\Actions\TransferParticipationLicence;
use App\Enums\EnrollmentStatus;
use App\Enums\LicenceProvider;
use App\Enums\LicenceRequestPaymentStatus;
use App\Enums\LicenceRequestStatus;
use App\Models\Licence;
use App\Models\LicenceRequest;
use App\Models\Participant;
use App\Models\User;
use App\Support\LicenceCatalogue;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;

class StartLicenceRenewal
{
    /**
     * Start a draft request, empty or pre-filled from a Licence the User manages: holder and, for a licence emitted on the
     * platform, the parents entered then; while its provider is still offered, also provider, previous number, competitor
     * licence and Licence Type while still offered. Otherwise the requester chooses the provider, pre-selected only when
     * one provider has Licence Types. It is for the given year, by default the one renewals are open for. An Enrollment
     * whose option covers the renewal covers the request afterwards, see LicenceRequest::coverWith().
     *
     * An empty request can also be for a first licence, when the requester says so. It opens the User's empty draft for
     * the same year when there is one; an Enrollment takes only one no other active Enrollment waits for.
     *
     * A race participation of a Driver the User linked starts it pre-filled from the race registration instead, see
     * fromParticipation().
     *
     * @throws AuthorizationException when the Licence is managed by another User, or the participation is not linked to them
     */
    public function __invoke(User $user, Licence|Participant|null $previous = null, ?int $validityYear = null, ?bool $isFirstLicence = null, bool $forEnrollment = false): LicenceRequest
    {
        if ($previous instanceof Participant) {
            return $this->fromParticipation($user, $previous, $validityYear);
        }

        if ($previous !== null && $previous->user_id !== $user->getKey()) {
            throw new AuthorizationException;
        }

        $validityYear ??= LicenceRequest::validityYearFor(now());

        $empty = $previous === null ? $this->emptyDraft($user, $validityYear, $forEnrollment) : null;

        if ($empty !== null) {
            if ($isFirstLicence !== null) {
                $empty->update(['is_first_licence' => $isFirstLicence]);
            }

            return $empty;
        }

        $licenceType = $previous?->licenceTypeData();

        $isOffered = $licenceType !== null && $licenceType->active;

        $isProviderOffered = $previous !== null && in_array($previous->provider, LicenceCatalogue::providers(), true);

        return LicenceRequest::create([
            'user_id' => $user->getKey(),
            'status' => LicenceRequestStatus::Draft,
            'payment_status' => LicenceRequestPaymentStatus::AwaitingPrice,
            'provider' => $isProviderOffered ? $previous->provider : $this->onlyProvider(),
            'validity_year' => $validityYear,
            'licence_type' => $isOffered ? $licenceType->code : null,
            'includes_competitor' => $isOffered && $previous->includes_competitor,
            'is_first_licence' => $previous === null ? $isFirstLicence : false,
            'previous_licence_number' => $isProviderOffered ? $previous->number : null,
            'holder' => $previous?->holder,
            'parents' => array_values($previous?->licenceRequest?->parents?->all() ?? []),
        ]);
    }

    /**
     * Start a draft renewal pre-filled from a race participation of a Driver the User linked: the holder when the
     * registration has every detail a holder needs, the licence number as previous number, and the provider and Licence
     * Type the participation's licence category maps to, see TransferParticipationLicence::defaults().
     *
     * @throws AuthorizationException when the participation is not linked to the User
     */
    private function fromParticipation(User $user, Participant $participation, ?int $validityYear): LicenceRequest
    {
        if ($participation->claimed_by !== $user->getKey() && $participation->added_by !== $user->getKey()) {
            throw new AuthorizationException;
        }

        $defaults = TransferParticipationLicence::defaults($participation);
        $provider = LicenceProvider::tryFrom((string) $defaults['provider']);

        return LicenceRequest::create([
            'user_id' => $user->getKey(),
            'status' => LicenceRequestStatus::Draft,
            'payment_status' => LicenceRequestPaymentStatus::AwaitingPrice,
            'provider' => $provider ?? $this->onlyProvider(),
            'validity_year' => $validityYear ?? LicenceRequest::validityYearFor(now()),
            'licence_type' => $provider !== null ? $defaults['licence_type'] : null,
            'includes_competitor' => $provider !== null && $defaults['licence_type'] !== null,
            'is_first_licence' => false,
            'previous_licence_number' => $participation->driver['licence_number'] ?? null,
            'holder' => TransferParticipationLicence::holder($participation),
            'parents' => [],
        ]);
    }

    /**
     * The User's draft for the year with nothing filled in yet, rather one no Enrollment waits for.
     */
    private function emptyDraft(User $user, int $validityYear, bool $forEnrollment): ?LicenceRequest
    {
        return LicenceRequest::query()
            ->requestedBy($user)
            ->notStarted()
            ->where('validity_year', $validityYear)
            ->withExists(['enrollments as is_enrolled' => fn (Builder $query) => $query->whereIn('status', EnrollmentStatus::active())])
            ->oldest('id')
            ->get()
            ->sortBy('is_enrolled')
            ->first(fn (LicenceRequest $draft): bool => ! $forEnrollment || ! $draft->getAttribute('is_enrolled'));
    }

    /**
     * The provider to pre-select when only one has Licence Types.
     */
    private function onlyProvider(): ?LicenceProvider
    {
        $providers = LicenceCatalogue::providers();

        return count($providers) === 1 ? $providers[0] : null;
    }
}
