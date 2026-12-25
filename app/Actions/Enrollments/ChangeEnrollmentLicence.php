<?php

declare(strict_types=1);

namespace App\Actions\Enrollments;

use App\Actions\LicenceRequests\StartLicenceRenewal;
use App\Enums\EnrollmentStatus;
use App\Enums\LicenceRequestStatus;
use App\Models\BibReservation;
use App\Models\Championship;
use App\Models\Enrollment;
use App\Models\Licence;
use App\Models\LicenceRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ChangeEnrollmentLicence
{
    public function __construct(
        private StartLicenceRenewal $startLicenceRenewal,
        private GrantEnrollmentEntitlements $grantEnrollmentEntitlements,
    ) {}

    /**
     * Give a submitted Enrollment whose Licence Request was rejected another Licence: one of the User, an open request,
     * or a renewal started now for the championship's year. The Enrollment keeps its payment and race number; when its
     * option covers the renewal, the new or chosen request is covered too, unless
     * another request already uses that cover. A Licence already holding a race number in the championship can't take one more.
     *
     * @param  array{licence?: ?string, licence_request?: ?string, renew?: ?string, had_licence?: ?string}  $input  ULIDs, or `new` for a driver not on the platform, and whether they had a licence last year, see SubmitEnrollment::firstLicenceAnswer()
     *
     * @throws ValidationException
     */
    public function __invoke(Enrollment $enrollment, User $user, array $input): Enrollment
    {
        $championship = $enrollment->championship;

        $validated = Validator::make($input, SubmitEnrollment::subjectRules($user, $championship))->validate();

        $isFirstLicence = SubmitEnrollment::firstLicenceAnswer($input, isset($validated['licence_request']) ? LicenceRequest::query()->where('ulid', $validated['licence_request'])->first() : null);

        $changed = DB::transaction(function () use ($enrollment, $user, $championship, $validated, $isFirstLicence) {
            Championship::query()->whereKey($championship->getKey())->lockForUpdate()->firstOrFail();

            $locked = $enrollment->lockInStatus([EnrollmentStatus::Submitted], 'enrollment', __('Only a submitted enrollment can change licence.'));

            if (! $locked->needsLicence()) {
                throw ValidationException::withMessages(['enrollment' => __('The enrollment still waits for its licence request.')]);
            }

            $coversRenewal = $locked->option?->covers_licence_renewal === true
                && LicenceRequest::query()->where('covering_enrollment_id', $locked->getKey())->where('status', '!=', LicenceRequestStatus::Rejected)->doesntExist();

            $licence = Licence::findByUlid($validated['licence'] ?? null);
            $licenceRequest = null;

            if (isset($validated['licence_request'])) {
                $licenceRequest = LicenceRequest::query()->where('ulid', $validated['licence_request'])->enrollableIn($championship)->lockForUpdate()->first();

                if ($licenceRequest === null) {
                    throw ValidationException::withMessages(['licence_request' => __('The licence request is no longer open: enroll the licence instead.')]);
                }

                if ($isFirstLicence !== null) {
                    $licenceRequest->update(['is_first_licence' => $isFirstLicence]);
                }
            }

            if (filled($validated['renew'] ?? null)) {
                $licenceRequest = ($this->startLicenceRenewal)(
                    $user,
                    SubmitEnrollment::renewalSource($validated['renew']),
                    $championship->start_at->year,
                    $isFirstLicence,
                    forEnrollment: true,
                );
            }

            if ($licenceRequest !== null && $coversRenewal) {
                $licenceRequest->coverWith($locked);
            }

            Enrollment::ensureNotEnrolled($championship, $licence, $licenceRequest, except: $locked);

            $reservations = $locked->reservations()->notReleased()->get();

            if ($licence !== null && $reservations->isNotEmpty() && PickRaceNumber::reservationHeldBy($championship, $licence, $locked) !== null) {
                throw ValidationException::withMessages(['licence' => __('This licence already holds a race number in the championship.')]);
            }

            $locked->update([
                'licence_id' => $licence?->getKey(),
                'licence_request_id' => $licence === null ? $licenceRequest?->getKey() : null,
                'payment_allowed_at' => null,
                'payment_allowed_by' => null,
            ]);

            if ($licence !== null) {
                $reservations->each(fn (BibReservation $reservation) => $reservation->update([
                    'licence_id' => $licence->getKey(),
                    'driver' => $licence->holder->fullName(),
                    'driver_licence' => $licence->number,
                    'driver_licence_hash' => $licence->number_hash,
                    'licence_type' => $licence->race_licence_category,
                ]));
            }

            return $locked;
        });

        ($this->grantEnrollmentEntitlements)($changed);

        return $changed;
    }
}
