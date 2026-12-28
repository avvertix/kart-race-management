<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Actions\LicenceRequests\EmitLicence;
use App\Actions\LicenceRequests\FlagLicenceRequestSection;
use App\Actions\LicenceRequests\ForwardLicenceRequest;
use App\Actions\LicenceRequests\RecordLicenceRequestPaymentAtOffice;
use App\Actions\LicenceRequests\RejectLicenceRequest;
use App\Actions\LicenceRequests\RemoveLicenceRequestFlag;
use App\Actions\LicenceRequests\ReviewLicenceRequestDetails;
use App\Actions\LicenceRequests\ReviewLicenceRequestDocument;
use App\Actions\LicenceRequests\ReviewLicenceRequestPayment;
use App\Actions\LicenceRequests\SetLicenceRequestAmount;
use App\Actions\LicenceRequests\VerifyLicenceRequest;
use App\Data\RequiredDocument;
use App\Enums\LicenceProvider;
use App\Enums\LicenceRequestDocumentStatus;
use App\Enums\LicenceRequestPaymentStatus;
use App\Enums\LicenceRequestSection;
use App\Models\Enrollment;
use App\Models\LicenceRequest;
use App\Models\LicenceRequestDocument;
use App\Models\PaymentChannelType;
use App\Models\User;
use App\Support\LicenceCatalogue;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * The organizer's check of a Licence Request, part by part as the driver adds them: mark the details and each document as
 * viewed or comment on them, then verify the request with the amount to pay once everything is there and viewed.
 * Once verified and paid, the organizer emits the licence.
 */
#[Layout('layouts.app')]
class LicenceRequestReview extends Component
{
    use WithFileUploads;

    public LicenceRequest $licenceRequest;

    #[Url(as: 'document')]
    public ?int $selectedDocumentId = null;

    /**
     * What the comment being written is about: "document:<id>" or "section:<section>".
     */
    public ?string $commentingOn = null;

    /**
     * The hash of the file being commented, null for a section.
     */
    public ?string $commentedHash = null;

    public string $comment = '';

    /**
     * The amount to pay, in euro.
     */
    public string $amount = '';

    public string $rejectionReason = '';

    /**
     * The PaymentChannelType of a payment made at the organizer's office.
     */
    public string $officePaymentChannel = '';

    public string $number = '';

    public string $validityYear = '';

    public ?UploadedFile $temporaryLicence = null;

    public function mount(LicenceRequest $licenceRequest): void
    {
        $this->authorize('review', $licenceRequest);

        $this->licenceRequest = $licenceRequest;
        $amount = $licenceRequest->amount ?? ($licenceRequest->covering_enrollment_id === null ? LicenceCatalogue::fixedRenewalPrice() : null);
        $this->amount = $amount === null ? '' : number_format($amount / 100, 2, '.', '');
        $this->number = $licenceRequest->provider === LicenceProvider::Aci && ! $licenceRequest->isFirstLicence() ? ($licenceRequest->previous_licence_number ?? '') : '';
        $this->validityYear = (string) $licenceRequest->validity_year;
    }

    public function selectDocument(int $documentId): void
    {
        $this->authorize('review', $this->licenceRequest);

        $this->selectedDocumentId = $this->findDocument($documentId)->getKey();
    }

    /**
     * Mark the document as viewed, or back to check.
     *
     * @param  ?string  $hash  the file on the page, which the driver may have replaced meanwhile
     */
    public function toggleViewed(ReviewLicenceRequestDocument $reviewDocument, int $documentId, ?string $hash = null): void
    {
        $this->authorize('review', $this->licenceRequest);

        $document = $this->findDocument($documentId);

        $reviewDocument(
            $document,
            $this->user(),
            $document->status === LicenceRequestDocumentStatus::Accepted ? LicenceRequestDocumentStatus::Pending : LicenceRequestDocumentStatus::Accepted,
            hash: $hash,
        );
    }

    /**
     * Mark the licence, holder and parents as viewed, or back to check.
     *
     * @param  ?string  $fingerprint  the details on the page, which the driver may have changed meanwhile
     */
    public function toggleDetailsViewed(ReviewLicenceRequestDetails $reviewDetails, ?string $fingerprint = null): void
    {
        $this->authorize('review', $this->licenceRequest);

        $reviewDetails($this->licenceRequest, $this->user(), $this->licenceRequest->fresh()?->details_viewed_at === null, $fingerprint);
    }

    public function startComment(string $target, ?string $hash = null): void
    {
        $this->authorize('review', $this->licenceRequest);

        $this->commentedHash = $hash;

        $this->commentingOn = $target;
        $this->comment = '';
        $this->resetErrorBag();
    }

    public function cancelComment(): void
    {
        $this->commentingOn = null;
        $this->commentedHash = null;
        $this->comment = '';
    }

    /**
     * Save the comment on a document or section. The driver sees it straight away.
     */
    public function saveComment(ReviewLicenceRequestDocument $reviewDocument, FlagLicenceRequestSection $flagSection): void
    {
        $this->authorize('review', $this->licenceRequest);

        [$kind, $key] = explode(':', (string) $this->commentingOn, 2) + [1 => ''];

        match ($kind) {
            'document' => $reviewDocument($this->findDocument((int) $key), $this->user(), LicenceRequestDocumentStatus::Flagged, $this->comment, $this->commentedHash),
            'section' => $flagSection($this->licenceRequest, $this->user(), LicenceRequestSection::from($key), $this->comment),
            default => abort(404),
        };

        $this->cancelComment();
    }

    public function removeDocumentComment(int $documentId, ReviewLicenceRequestDocument $reviewDocument): void
    {
        $this->authorize('review', $this->licenceRequest);

        $reviewDocument($this->findDocument($documentId), $this->user(), LicenceRequestDocumentStatus::Pending);
    }

    public function removeSectionComment(int $changeRequestId, RemoveLicenceRequestFlag $removeFlag): void
    {
        $this->authorize('review', $this->licenceRequest);

        $removeFlag($this->licenceRequest->changeRequests()->findOrFail($changeRequestId), $this->user());
    }

    /**
     * Verify the request, setting the amount to pay.
     */
    public function verify(VerifyLicenceRequest $verifyRequest): void
    {
        $this->authorize('review', $this->licenceRequest);

        $amount = $this->licenceRequest->payment_status === LicenceRequestPaymentStatus::Covered ? null : $this->validatedAmountInCents();

        $verifyRequest($this->licenceRequest, $this->user(), $amount);

        Flux::modal('verify-request')->close();
    }

    public function changeAmount(SetLicenceRequestAmount $setAmount): void
    {
        $this->authorize('review', $this->licenceRequest);

        $setAmount($this->licenceRequest, $this->user(), $this->validatedAmountInCents());

        Flux::modal('change-amount')->close();
    }

    public function confirmPayment(ReviewLicenceRequestPayment $reviewPayment): void
    {
        $this->authorize('review', $this->licenceRequest);

        $reviewPayment($this->licenceRequest, $this->user(), confirm: true);
    }

    public function rejectPayment(ReviewLicenceRequestPayment $reviewPayment): void
    {
        $this->authorize('review', $this->licenceRequest);

        $reviewPayment($this->licenceRequest, $this->user(), confirm: false);
    }

    /**
     * Record a payment made by cash or credit card at the organizer's office.
     */
    public function recordOfficePayment(RecordLicenceRequestPaymentAtOffice $recordPayment): void
    {
        $this->authorize('review', $this->licenceRequest);

        $this->validate(
            ['officePaymentChannel' => ['required', Rule::in([PaymentChannelType::CASH->value, PaymentChannelType::CREDIT_CARD->value])]],
            attributes: ['officePaymentChannel' => __('Paid by')],
        );

        $recordPayment($this->licenceRequest, $this->user(), PaymentChannelType::from((int) $this->officePaymentChannel));

        $this->officePaymentChannel = '';

        Flux::modal('office-payment')->close();
    }

    public function handToProvider(ForwardLicenceRequest $forward): void
    {
        $this->authorize('review', $this->licenceRequest);

        $forward($this->licenceRequest, $this->user());
    }

    public function emit(EmitLicence $emitLicence): void
    {
        $this->authorize('review', $this->licenceRequest);

        $this->validate([
            'temporaryLicence' => ['required', 'file'],
            'number' => ['required', 'string', 'max:250'],
            'validityYear' => ['required', 'integer'],
        ], attributes: [
            'temporaryLicence' => __('Temporary licence (PDF)'),
            'number' => __('Licence number'),
            'validityYear' => __('Valid for the year'),
        ]);

        /** @var UploadedFile $temporaryLicence */
        $temporaryLicence = $this->temporaryLicence;

        $licence = $emitLicence($this->licenceRequest, $this->user(), $this->number, (int) $this->validityYear, $temporaryLicence);

        session()->flash('flash.banner', __('Licence emitted.'));

        $this->redirectRoute('licences.show', $licence);
    }

    public function reject(RejectLicenceRequest $reject): void
    {
        $this->authorize('review', $this->licenceRequest);

        $reject($this->licenceRequest, $this->user(), $this->rejectionReason);

        Flux::modal('reject-request')->close();
    }

    public function render(): View
    {
        $licenceRequest = $this->licenceRequest->refresh()->load(['user', 'documents', 'changeRequests', 'latestPayment', 'licence']);

        $requiredDocuments = $licenceRequest->allRequiredDocuments();

        $uploads = $requiredDocuments->map(fn (RequiredDocument $required) => $licenceRequest->uploadFor($required))->filter();

        return view('livewire.licence-request-review', [
            'requiredDocuments' => $requiredDocuments,
            'selectedDocument' => $uploads->firstWhere('id', $this->selectedDocumentId) ?? $uploads->firstWhere('status', LicenceRequestDocumentStatus::Pending) ?? $uploads->first(),
            'previousLicenceOfAnotherUser' => $licenceRequest->previousLicenceOfAnotherUser(),
            'renewalPrice' => LicenceCatalogue::renewalPriceLabel(),
            'enrollments' => $this->enrollments($licenceRequest),
        ]);
    }

    /**
     * The Enrollments waiting for the request, and the one covering it, with what the organizer checks at a glance.
     *
     * @return Collection<int, Enrollment>
     */
    private function enrollments(LicenceRequest $licenceRequest): Collection
    {
        return Enrollment::query()
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query->whereBelongsTo($licenceRequest)->active())
                ->when($licenceRequest->covering_enrollment_id !== null, fn (Builder $query) => $query->orWhereKey($licenceRequest->covering_enrollment_id)))
            ->with(['championship', 'option', 'reservations'])
            ->oldest()
            ->get();
    }

    private function findDocument(int $documentId): LicenceRequestDocument
    {
        return $this->licenceRequest->documents()->findOrFail($documentId);
    }

    /**
     * Validate the amount entered, in euro, accepting a decimal comma, and convert it to cents.
     */
    private function validatedAmountInCents(): int
    {
        $this->amount = str_replace(',', '.', mb_trim($this->amount));

        $this->validate(['amount' => 'required|numeric|decimal:0,2|min:0'], attributes: ['amount' => __('Amount (€)')]);

        return (int) round(((float) $this->amount) * 100);
    }

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}
