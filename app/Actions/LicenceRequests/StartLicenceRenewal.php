<?php

declare(strict_types=1);

namespace App\Actions\LicenceRequests;

use App\Actions\TransferParticipationLicence;
use App\Enums\LicenceProvider;
use App\Enums\LicenceRequestPaymentStatus;
use App\Enums\LicenceRequestStatus;
use App\Models\Licence;
use App\Models\LicenceRequest;
use App\Models\Participant;
use App\Models\User;
use App\Support\LicenceCatalogue;
use Illuminate\Auth\Access\AuthorizationException;

class StartLicenceRenewal
{
    /**
     * Start a draft renewal, empty or pre-filled from a Licence the User manages: holder and, for a licence emitted on the
     * platform, the parents entered then; while its provider is still offered, also provider, previous number, competitor
     * licence and Licence Type while still offered. Otherwise the requester chooses the provider, pre-selected only when
     * one provider has Licence Types. It is for the given year, by default the one renewals are open for. An Enrollment
     * whose option covers the renewal covers the request afterwards, see LicenceRequest::coverWith().
     *
     * A race participation of a Driver the User linked starts it pre-filled from the race registration instead, see
     * fromParticipation().
     *
     * @throws AuthorizationException when the Licence is managed by another User, or the participation is not linked to them
     */
    public function __invoke(User $user, Licence|Participant|null $previous = null, ?int $validityYear = null): LicenceRequest
    {
        if ($previous instanceof Participant) {
            return $this->fromParticipation($user, $previous, $validityYear);
        }

        if ($previous !== null && $previous->user_id !== $user->getKey()) {
            throw new AuthorizationException;
        }

        $licenceType = $previous?->licenceTypeData();

        $isOffered = $licenceType !== null && $licenceType->active;

        $isProviderOffered = $previous !== null && in_array($previous->provider, LicenceCatalogue::providers(), true);

        return LicenceRequest::create([
            'user_id' => $user->getKey(),
            'status' => LicenceRequestStatus::Draft,
            'payment_status' => LicenceRequestPaymentStatus::AwaitingPrice,
            'provider' => $isProviderOffered ? $previous->provider : $this->onlyProvider(),
            'validity_year' => $validityYear ?? LicenceRequest::validityYearFor(now()),
            'licence_type' => $isOffered ? $licenceType->code : null,
            'includes_competitor' => $isOffered && $previous->includes_competitor,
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
            'previous_licence_number' => $participation->driver['licence_number'] ?? null,
            'holder' => TransferParticipationLicence::holder($participation),
            'parents' => [],
        ]);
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
