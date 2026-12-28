<?php

declare(strict_types=1);

namespace App\Actions\LicenceRequests;

use App\Enums\LicenceRequestStatus;
use App\Models\LicenceRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReviewLicenceRequestDetails
{
    /**
     * Mark the licence, holder and parents as viewed, or back to check.
     *
     * @param  ?string  $fingerprint  the details the organizer is looking at, see LicenceRequest::detailsFingerprint()
     *
     * @throws ValidationException when the request is not being checked, or the details are not complete, have a comment or changed meanwhile
     */
    public function __invoke(LicenceRequest $licenceRequest, User $organizer, bool $isViewed, ?string $fingerprint = null): LicenceRequest
    {
        return DB::transaction(function () use ($licenceRequest, $organizer, $isViewed, $fingerprint) {
            $locked = $licenceRequest->lockForReview(
                LicenceRequestStatus::underReview(),
                $organizer,
                __('The details can be checked only until the request is verified.'),
            );

            if (! $isViewed) {
                $locked->update(['details_viewed_at' => null]);

                return $locked;
            }

            if ($fingerprint !== null && $fingerprint !== $locked->detailsFingerprint()) {
                throw ValidationException::withMessages(['request' => __('The driver just changed the details: check them again.')]);
            }

            if (! $locked->areDetailsReady()) {
                throw ValidationException::withMessages(['request' => __('The details are not complete yet, or have a comment to fix.')]);
            }

            $locked->update(['details_viewed_at' => now(), 'changed_sections' => []]);

            return $locked;
        });
    }
}
