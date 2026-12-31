<?php

declare(strict_types=1);

namespace App\Actions\LicenceRequests;

use App\Models\LicenceRequest;
use App\Notifications\LicenceRequestChangesRequested;
use Illuminate\Support\Facades\DB;

class SendLicenceRequestComments
{
    /**
     * Email the requester the organizer's open comments, once none was added for a while, see
     * LicenceRequest::hasCommentsToSend(). They are on the requester's page from the moment they are written.
     *
     * @return bool whether they were sent
     */
    public function __invoke(LicenceRequest $licenceRequest): bool
    {
        return DB::transaction(function () use ($licenceRequest): bool {
            $locked = LicenceRequest::query()->whereKey($licenceRequest->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->hasCommentsToSend()) {
                return false;
            }

            LicenceRequest::withoutTimestamps(fn () => $locked->update(['changes_requested_at' => now()]));

            $locked->user?->notify(new LicenceRequestChangesRequested($locked));

            return true;
        });
    }
}
