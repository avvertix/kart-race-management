<?php

declare(strict_types=1);

namespace App\Actions\LicenceRequests;

use App\Enums\LicenceRequestStatus;
use App\Models\Enrollment;
use App\Models\LicenceRequest;
use App\Notifications\EnrollmentNeedsAction;
use App\Notifications\LicenceRequestReceived;

class RecordCompleteLicenceRequest
{
    /**
     * Record the first time nothing is missing from the request, and tell its User that the organizer has everything. The
     * Users of the Enrollments waiting for it are told when the Competitor is still to name. Call it inside a
     * transaction, with the request locked.
     */
    public function __invoke(LicenceRequest $locked): void
    {
        if ($locked->status !== LicenceRequestStatus::Submitted || $locked->completed_at !== null || $locked->missingSections() !== []) {
            return;
        }

        $locked->update(['completed_at' => now()]);

        $locked->enrollments()->active()->whereNull('competitor_licence_id')->with(['championship', 'user', 'licenceRequest'])->get()
            ->filter(fn (Enrollment $enrollment): bool => $enrollment->isMissingCompetitor())
            ->each(fn (Enrollment $enrollment) => $enrollment->user?->notify(new EnrollmentNeedsAction($enrollment, needsLicence: false)));

        $locked->user?->notify(new LicenceRequestReceived($locked));
    }
}
