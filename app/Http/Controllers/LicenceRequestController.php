<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\LicenceRequests\DeleteUnfinishedLicenceRequest;
use App\Actions\LicenceRequests\StartLicenceRenewal;
use App\Actions\SubmitPaymentProof;
use App\Data\RequiredDocument;
use App\Enums\LicenceDocument;
use App\Enums\LicenceDocumentKind;
use App\Models\Licence;
use App\Models\LicenceRequest;
use App\Models\LicenceRequestDocument;
use App\Support\LicenceCatalogue;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LicenceRequestController extends Controller
{
    /**
     * Start a renewal: empty, or pre-filled from one of the user's licences.
     */
    public function store(Request $request, StartLicenceRenewal $startRenewal): RedirectResponse
    {
        $this->authorize('create', LicenceRequest::class);

        $request->validate([
            'licence' => ['nullable', 'string'],
            'validity_year' => ['nullable', 'integer', Rule::in(LicenceRequest::requestableYears())],
        ]);

        $previous = $request->filled('licence')
            ? Licence::query()->managedBy($request->user())->where('ulid', $request->input('licence'))->firstOrFail()
            : null;

        $validityYear = $request->filled('validity_year') ? (int) $request->input('validity_year') : null;

        $licenceRequest = $startRenewal($request->user(), $previous, $validityYear);

        return redirect()->to($licenceRequest->requesterUrl());
    }

    /**
     * The request with its checklist and payment. Its requester finds them on the page of the Enrollment waiting for it,
     * when there is one.
     */
    public function show(Request $request, LicenceRequest $licenceRequest): View|RedirectResponse
    {
        $this->authorize('view', $licenceRequest);

        $url = $licenceRequest->requesterUrl();

        if ($licenceRequest->user_id === $request->user()->getKey() && $url !== route('licence-requests.show', $licenceRequest)) {
            $request->session()->reflash();

            return redirect()->to($url);
        }

        $licenceRequest->load(['latestPayment', 'coveringEnrollment.championship', 'changeRequests', 'documents', 'licence']);

        return view('licence-request.show', [
            'licenceRequest' => $licenceRequest,
        ]);
    }

    /**
     * The address of the form before the checklist, kept for links already sent.
     */
    public function edit(LicenceRequest $licenceRequest): RedirectResponse
    {
        $this->authorize('view', $licenceRequest);

        return redirect()->route('licence-requests.show', $licenceRequest);
    }

    /**
     * Delete a request never completed.
     */
    public function destroy(LicenceRequest $licenceRequest, DeleteUnfinishedLicenceRequest $deleteRequest): RedirectResponse
    {
        $this->authorize('delete', $licenceRequest);

        $deleteRequest($licenceRequest);

        return redirect()->route('my-licences.index')
            ->with('flash.banner', __('Licence request deleted.'));
    }

    /**
     * Upload the payment proof once the organizer set the amount.
     */
    public function pay(Request $request, LicenceRequest $licenceRequest, SubmitPaymentProof $submitPaymentProof): RedirectResponse
    {
        $this->authorize('pay', $licenceRequest);

        $request->validate([
            'proof' => ['required', 'file'],
        ]);

        $submitPaymentProof($licenceRequest, $request->file('proof'));

        return redirect()->to($licenceRequest->requesterUrl())
            ->with('flash.banner', __('Payment proof uploaded. The organizer will confirm it.'));
    }

    /**
     * Open an uploaded document or signed form.
     */
    public function document(LicenceRequest $licenceRequest, LicenceRequestDocument $document): BinaryFileResponse
    {
        $this->authorize('view', $licenceRequest);

        abort_unless($document->licence_request_id === $licenceRequest->getKey(), 404);

        return response()->file(Storage::disk('licence-documents')->path($document->path));
    }

    /**
     * A form to sign, pre-filled with the holder and the parents entered, or the one published by the provider.
     */
    public function form(LicenceRequest $licenceRequest, LicenceDocument $document): Response|RedirectResponse
    {
        $this->authorize('view', $licenceRequest);

        $isAskedFor = $licenceRequest->requiredDocuments(LicenceDocumentKind::SignedForm)
            ->contains(fn (RequiredDocument $required): bool => $required->document === $document);

        abort_unless($isAskedFor, 404);

        $providerFormUrl = LicenceCatalogue::formUrl($licenceRequest->provider, $document);

        if ($providerFormUrl !== null) {
            return redirect()->away($providerFormUrl);
        }

        return Pdf::loadView((string) $document->formView(), [
            'document' => $document,
            'licenceRequest' => $licenceRequest,
            'holder' => $licenceRequest->holder,
            'parents' => $licenceRequest->parentHolders(),
        ])->stream(Str::slug($document->label()).'.pdf');
    }
}
