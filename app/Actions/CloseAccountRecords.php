<?php

declare(strict_types=1);

namespace App\Actions;

use App\Actions\Enrollments\WithdrawEnrollment;
use App\Actions\LicenceRequests\DeleteUnfinishedLicenceRequest;
use App\Actions\LicenceRequests\PruneLicenceRequestDocuments;
use App\Enums\LicenceRequestStatus;
use App\Models\Enrollment;
use App\Models\Licence;
use App\Models\LicenceRequest;
use App\Support\AccountRecords;

class CloseAccountRecords
{
    public function __construct(
        private readonly WithdrawEnrollment $withdrawEnrollment,
        private readonly DeleteUnfinishedLicenceRequest $deleteUnfinishedLicenceRequest,
        private readonly PruneLicenceRequestDocuments $pruneLicenceRequestDocuments,
    ) {}

    /**
     * Close what a deleted account leaves open with no payment: withdraw its Enrollments, freeing their race numbers,
     * close its Licence Requests, deleting their documents, and delete the Licences not issued on the platform. The
     * rest stays without an owner. Nobody is notified. Call it inside a transaction, with the records locked.
     */
    public function __invoke(AccountRecords $records): void
    {
        $licenceRequests = $records->licenceRequestsToClose();
        $licences = $records->licencesToDelete();

        $records->enrollmentsToWithdraw()->each(fn (Enrollment $enrollment): Enrollment => ($this->withdrawEnrollment)($enrollment));

        $licenceRequests->each(fn (LicenceRequest $licenceRequest) => $this->close($licenceRequest));

        $licences->each(function (Licence $licence): void {
            Enrollment::query()->where('licence_id', $licence->getKey())->update(['licence_id' => null]);
            Enrollment::query()->where('competitor_licence_id', $licence->getKey())->update(['competitor_licence_id' => null]);

            $licence->delete();
        });

        // Without touching updated_at, which counts as activity
        foreach ([Enrollment::query(), LicenceRequest::query(), Licence::query()] as $query) {
            $query->where('user_id', $records->userId)->toBase()->update(['user_id' => null]);
        }
    }

    /**
     * Delete a request that was never complete, as its requester can. One that was is rejected, so the organizer still
     * sees what became of it.
     */
    private function close(LicenceRequest $licenceRequest): void
    {
        if ($licenceRequest->isUnfinished()) {
            ($this->deleteUnfinishedLicenceRequest)($licenceRequest);

            Enrollment::query()->where('licence_request_id', $licenceRequest->getKey())->update(['licence_request_id' => null]);

            return;
        }

        // Read again: withdrawing the Enrollment that covered it changed its payment
        $licenceRequest->refresh()->update([
            'status' => LicenceRequestStatus::Rejected,
            'rejected_at' => now(),
            'rejection_reason' => __('The account was deleted.'),
        ]);

        ($this->pruneLicenceRequestDocuments)($licenceRequest);
    }
}
