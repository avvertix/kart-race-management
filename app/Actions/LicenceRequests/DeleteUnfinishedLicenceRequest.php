<?php

declare(strict_types=1);

namespace App\Actions\LicenceRequests;

use App\Models\LicenceRequest;
use App\Models\LicenceRequestDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeleteUnfinishedLicenceRequest
{
    /**
     * Delete a request that was never complete, with its files, unless an Enrollment waits for it.
     *
     * @throws ValidationException when the request was already complete, or an Enrollment waits for it
     */
    public function __invoke(LicenceRequest $licenceRequest): void
    {
        DB::transaction(function () use ($licenceRequest): void {
            $locked = $licenceRequest->lockForRequester();

            if (! $locked->isUnfinished()) {
                throw ValidationException::withMessages(['request' => __('Only a request you never completed can be deleted: ask the organizer.')]);
            }

            if ($locked->enrollments()->active()->exists()) {
                throw ValidationException::withMessages(['request' => __('An enrollment waits for this request: withdraw the enrollment first.')]);
            }

            $locked->documents->each(fn (LicenceRequestDocument $document) => $document->deleteWithFile());

            $locked->changeRequests()->delete();

            $locked->delete();
        });
    }
}
