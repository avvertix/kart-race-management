<?php

declare(strict_types=1);

namespace App\Actions\LicenceRequests;

use App\Enums\LicenceRequestStatus;
use App\Models\LicenceRequestChangeRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RemoveLicenceRequestFlag
{
    /**
     * Remove a section flag the requester didn't fix yet.
     *
     * @throws ValidationException when the request is no longer being checked, or the flag was already fixed
     */
    public function __invoke(LicenceRequestChangeRequest $changeRequest, User $organizer): void
    {
        DB::transaction(function () use ($changeRequest, $organizer): void {
            $changeRequest->licenceRequest->lockForReview(
                LicenceRequestStatus::underReview(),
                $organizer,
                __('You can comment only until the request is verified.'),
            );

            $changeRequest = $changeRequest->fresh();

            if ($changeRequest === null) {
                return;
            }

            if ($changeRequest->resolved_at !== null) {
                throw ValidationException::withMessages(['request' => __('The flag was already fixed by the requester.')]);
            }

            $changeRequest->delete();
        });
    }
}
