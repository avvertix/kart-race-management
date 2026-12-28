<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\LicenceRequestStatus;
use App\Enums\LicenceRequestTurn;
use App\Models\LicenceRequest;
use App\Support\LicenceRequestQueue;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LicenceRequestReviewController extends Controller
{
    /**
     * The requests, oldest first: those in progress with something to check, or waiting for the driver, or those of one
     * status; all or only first licences. The review itself is App\Livewire\LicenceRequestReview.
     */
    public function index(Request $request): View
    {
        $this->authorize('viewAny', LicenceRequest::class);

        $request->validate([
            'status' => ['nullable', Rule::enum(LicenceRequestStatus::class)],
            'turn' => ['nullable', Rule::enum(LicenceRequestTurn::class)],
            'first_licence' => ['nullable', 'boolean'],
        ]);

        $status = $request->enum('status', LicenceRequestStatus::class);
        $turn = $status === null ? $request->enum('turn', LicenceRequestTurn::class) ?? LicenceRequestTurn::Organizer : null;
        $onlyFirstLicences = $request->boolean('first_licence');
        $queue = LicenceRequestQueue::load($onlyFirstLicences);

        return view('licence-request-review.index', [
            'status' => $status,
            'turn' => $turn,
            'queue' => $queue,
            'onlyFirstLicences' => $onlyFirstLicences,
            'requestsToProcess' => ($onlyFirstLicences ? LicenceRequestQueue::load() : $queue)->count(LicenceRequestTurn::Organizer),
            'licenceRequests' => LicenceRequest::query()
                ->with(['documents', 'changeRequests'])
                ->when($status, fn ($query) => $query->where('status', $status))
                ->when($turn, fn ($query, LicenceRequestTurn $turn) => $query->whereKey($queue->ids($turn)))
                ->when($onlyFirstLicences, fn ($query) => $query->where('is_first_licence', true))
                ->orderBy('submitted_at')
                ->orderBy('created_at')
                ->paginate(50)
                ->withQueryString(),
        ]);
    }
}
