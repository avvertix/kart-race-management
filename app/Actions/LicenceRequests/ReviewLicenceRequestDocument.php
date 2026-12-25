<?php

declare(strict_types=1);

namespace App\Actions\LicenceRequests;

use App\Enums\LicenceRequestDocumentStatus;
use App\Enums\LicenceRequestStatus;
use App\Models\LicenceRequestDocument;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ReviewLicenceRequestDocument
{
    /**
     * Mark an uploaded document or signed form as viewed, back to review, or flag it with a comment for the requester.
     * The requester sees the comment straight away, and gets it by email with the others, see SendLicenceRequestComments;
     * any other status clears it.
     *
     * @param  ?string  $hash  the file the organizer is looking at
     *
     * @throws ValidationException when the request is not being reviewed a flag has no comment or the requester replaced the file meanwhile
     */
    public function __invoke(LicenceRequestDocument $document, User $organizer, LicenceRequestDocumentStatus $status, ?string $note = null, ?string $hash = null): LicenceRequestDocument
    {
        $isFlagged = $status === LicenceRequestDocumentStatus::Flagged;

        if ($isFlagged) {
            Validator::make(['note' => $note], ['note' => 'required|string|max:1000'])->validate();
        }

        return DB::transaction(function () use ($document, $organizer, $status, $isFlagged, $note, $hash) {
            $document->licenceRequest->lockForReview(
                LicenceRequestStatus::underReview(),
                $organizer,
                __('You can check the documents only until the request is verified.'),
            );

            $document = $document->fresh();

            if ($document === null || ($hash !== null && $document->hash !== $hash)) {
                throw ValidationException::withMessages(['request' => __('The driver just replaced this file: check the new one.')]);
            }

            $document->update([
                'status' => $status,
                'note' => $isFlagged ? $note : null,
            ]);

            return $document;
        });
    }
}
