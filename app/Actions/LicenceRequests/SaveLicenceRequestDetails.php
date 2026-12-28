<?php

declare(strict_types=1);

namespace App\Actions\LicenceRequests;

use App\Enums\LicenceRequestSection;
use App\Enums\LicenceRequestStatus;
use App\Models\LicenceRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaveLicenceRequestDetails
{
    public function __construct(private readonly RecordCompleteLicenceRequest $recordComplete) {}

    /**
     * Save the licence, the holder or the parents. Saving the holder for the first time declares that the details and the
     * documents are true, and hands the request to the organizer. Later changes go back to the organizer to be checked,
     * and fix the comments on the section. Uploads no longer asked for are deleted, e.g. those about a parent once the
     * holder is an adult.
     *
     * @param  array<string, mixed>  $attributes  the validated columns of the section
     *
     * @throws ValidationException when the organizer verified or closed the request, or it no longer fits its Enrollments
     */
    public function __invoke(LicenceRequest $licenceRequest, LicenceRequestSection $section, array $attributes): LicenceRequest
    {
        return DB::transaction(function () use ($licenceRequest, $section, $attributes) {
            $locked = $licenceRequest->lockForRequester();

            $before = $locked->detailsFingerprint();
            $isFix = $locked->isSectionFlagged($section);
            $isHandedOver = $section === LicenceRequestSection::Holder && $locked->status === LicenceRequestStatus::Draft;

            $locked->fill($attributes);

            if ($isHandedOver) {
                $locked->fill(['status' => LicenceRequestStatus::Submitted, 'submitted_at' => now()]);
            }

            if (! $locked->isUnderage()) {
                $locked->fill(['parents' => []]);
            }

            if ($isHandedOver || $isFix || $locked->detailsFingerprint() !== $before) {
                $locked->fill([
                    'details_saved_at' => now(),
                    'details_viewed_at' => null,
                    'changed_sections' => $locked->changed_sections === null
                        ? null
                        : array_values(array_unique([...$locked->changed_sections, $section->value])),
                ]);
            }

            $locked->save();

            $locked->ensureFitsEnrollments();
            $locked->resolveChangeRequests($section);
            $locked->forgetUploadsNoLongerAskedFor();

            ($this->recordComplete)($locked);

            return $locked;
        });
    }
}
