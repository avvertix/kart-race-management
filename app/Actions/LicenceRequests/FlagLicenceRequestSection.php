<?php

declare(strict_types=1);

namespace App\Actions\LicenceRequests;

use App\Enums\LicenceRequestSection;
use App\Enums\LicenceRequestStatus;
use App\Models\LicenceRequest;
use App\Models\LicenceRequestChangeRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FlagLicenceRequestSection
{
    /**
     * Flag a section with a note for the requester, e.g. a wrong birth place. The requester sees it
     * straight away, and gets it by email with the other comments, see SendLicenceRequestComments. The details are to
     * check again once fixed.
     *
     * @throws ValidationException when the request is not being reviewed, the section is not part of it or the note is missing
     */
    public function __invoke(LicenceRequest $licenceRequest, User $organizer, LicenceRequestSection $section, string $note): LicenceRequestChangeRequest
    {
        Validator::make(['section' => $section->value, 'note' => $note], [
            'section' => ['required', Rule::in(array_map(fn (LicenceRequestSection $section): string => $section->value, $licenceRequest->sections()))],
            'note' => 'required|string|max:1000',
        ])->validate();

        return DB::transaction(function () use ($licenceRequest, $organizer, $section, $note) {
            $locked = $licenceRequest->lockForReview(
                LicenceRequestStatus::underReview(),
                $organizer,
                __('You can comment only until the request is verified.'),
            );

            if ($section->documentKind() === null) {
                $locked->update(['details_viewed_at' => null, 'changed_sections' => $locked->changed_sections ?? []]);
            }

            return $locked->changeRequests()->create([
                'section' => $section,
                'note' => $note,
            ]);
        });
    }
}
