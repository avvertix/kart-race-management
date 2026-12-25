<?php

declare(strict_types=1);

namespace App\Actions\LicenceRequests;

use App\Data\RequiredDocument;
use App\Enums\LicenceRequestDocumentStatus;
use App\Enums\LicenceRequestSection;
use App\Models\LicenceRequest;
use App\Models\LicenceRequestDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use Throwable;

class StoreLicenceRequestUpload
{
    public function __construct(private readonly RecordCompleteLicenceRequest $recordComplete) {}

    /**
     * Store the file of a document or signed form the request asks for, replacing the previous one.
     * The organizer sees it straight away once the holder is saved. A replaced file waits for a new check and keeps the
     * organizer's note; the comments on its section count as fixed.
     *
     * @throws ValidationException when the request does not ask for it or no longer changes, the file cannot be replaced or is not valid
     */
    public function __invoke(LicenceRequest $licenceRequest, RequiredDocument $required, UploadedFile $file): LicenceRequestDocument
    {
        $this->ensureCanUpload($licenceRequest, $required);

        Validator::make(['file' => $file], [
            'file' => [
                'required',
                File::types(['pdf', 'jpg', 'png'])->max(10 * 1024),
            ],
        ])->validate();

        $path = $file->store("licence-requests/{$licenceRequest->ulid}", 'licence-documents');

        if ($path === false) {
            throw ValidationException::withMessages([
                'file' => __('The file could not be saved, please try again.'),
            ]);
        }

        $attributes = [
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime' => $file->getMimeType() ?? 'application/octet-stream',
            'size' => (int) $file->getSize(),
            'hash' => hash_file('sha512', Storage::disk('licence-documents')->path($path)),
            'status' => LicenceRequestDocumentStatus::Pending,
            'uploaded_at' => now(),
        ];

        $licenceRequest->unsetRelation('documents');

        try {
            return DB::transaction(function () use ($licenceRequest, $required, $attributes): LicenceRequestDocument {
                $locked = $licenceRequest->lockForRequester();

                $this->ensureCanUpload($locked, $required);

                $upload = $locked->uploadFor($required);

                if ($upload !== null) {
                    $replacedPath = $upload->path;

                    $upload->update($attributes);

                    DB::afterCommit(fn () => Storage::disk('licence-documents')->delete($replacedPath));
                } else {
                    $upload = $locked->documents()->create([
                        ...$attributes,
                        'document' => $required->document,
                        'parent_index' => $required->parentIndex,
                    ]);
                }

                $locked->unsetRelation('documents');
                $locked->resolveChangeRequests(LicenceRequestSection::forDocumentKind($required->document->kind()));

                ($this->recordComplete)($locked);

                return $upload;
            });
        } catch (Throwable $exception) {
            Storage::disk('licence-documents')->delete($path);

            throw $exception;
        }
    }

    /**
     * @throws ValidationException when the request does not ask for the document, or its file was already viewed
     */
    private function ensureCanUpload(LicenceRequest $licenceRequest, RequiredDocument $required): void
    {
        $isAskedFor = $licenceRequest->requiredDocuments($required->document->kind())
            ->contains(fn (RequiredDocument $asked): bool => $asked->key() === $required->key());

        if (! $isAskedFor) {
            throw ValidationException::withMessages([
                'file' => __('The request does not ask for this document.'),
            ]);
        }

        if (! $licenceRequest->canReplaceUpload($licenceRequest->uploadFor($required))) {
            throw ValidationException::withMessages([
                'file' => __('This document was accepted and cannot be changed.'),
            ]);
        }
    }
}
