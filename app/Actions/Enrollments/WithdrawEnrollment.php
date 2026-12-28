<?php

declare(strict_types=1);

namespace App\Actions\Enrollments;

use App\Actions\LicenceRequests\DeleteUnfinishedLicenceRequest;
use App\Enums\EnrollmentStatus;
use App\Models\Enrollment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WithdrawEnrollment
{
    public function __construct(private readonly DeleteUnfinishedLicenceRequest $deleteUnfinishedLicenceRequest) {}

    /**
     * Withdraw a submitted Enrollment, by its driver or the organizer, while no payment proof waits for review: a confirmed
     * one is final, so the driver never goes back to wildcard. Releases its race numbers and returns a Licence Request it
     * covered to its own payment. Before the first race the organizer can bring it back, see BringBackEnrollment, or
     * turn what was paid into a promo code, see CreditEnrollmentPayment.
     *
     * @param  bool  $deletesLicenceRequest  whether to delete the Licence Request it waits for, when never completed
     *
     * @throws ValidationException when the Enrollment can't be withdrawn
     */
    public function __invoke(Enrollment $enrollment, bool $deletesLicenceRequest = false): Enrollment
    {
        return DB::transaction(function () use ($enrollment, $deletesLicenceRequest) {
            $locked = $enrollment->lockInStatus([EnrollmentStatus::Submitted], 'enrollment', __('Only a submitted enrollment can be withdrawn: a confirmed one is final.'));

            if ($locked->hasPaymentUnderReview()) {
                throw ValidationException::withMessages(['enrollment' => __('A payment proof waits for review: confirm or reject it before withdrawing.')]);
            }

            $locked->update(['status' => EnrollmentStatus::Withdrawn]);

            $locked->releaseNumbersAndCoverage();

            $unfinished = $deletesLicenceRequest ? $locked->unfinishedLicenceRequest() : null;

            if ($unfinished !== null) {
                ($this->deleteUnfinishedLicenceRequest)($unfinished);

                $locked->update(['licence_request_id' => null]);
                $locked->unsetRelation('licenceRequest');
            }

            return $locked;
        });
    }
}
