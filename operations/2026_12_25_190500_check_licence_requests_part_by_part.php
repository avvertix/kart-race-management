<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use TimoKoerber\LaravelOneTimeOperations\OneTimeOperation;

return new class extends OneTimeOperation
{
    /**
     * Determine if the operation is being processed asynchronously.
     */
    protected bool $async = false;

    /**
     * The queue that the job will be dispatched to.
     */
    protected string $queue = 'default';

    /**
     * A tag name, that this operation can be filtered by.
     */
    protected ?string $tag = null;

    /**
     * Bring the Licence Requests sent before the send step was removed to the new flow, see docs/adr/0008. Running it again
     * changes nothing: a request sent since has `details_saved_at` from the start. It uses the query builder as the old
     * statuses no longer exist in LicenceRequestStatus, and to keep `updated_at`, which counts as activity.
     */
    public function process(): void
    {
        DB::transaction(function (): void {
            $sentBefore = DB::table('licence_requests')->whereNotNull('submitted_at')->whereNull('details_saved_at');

            // The organizers were told about each request, but not about the fixes in those not sent back yet
            $sentBefore->clone()
                ->where('status', '!=', 'changes_requested')
                ->update(['organizers_notified_at' => now()]);

            // A request could be sent only once complete
            $sentBefore->clone()->update([
                'details_saved_at' => DB::raw('submitted_at'),
                'completed_at' => DB::raw('submitted_at'),
            ]);

            DB::table('licence_requests')
                ->whereIn('status', ['in_review', 'changes_requested'])
                ->update(['status' => 'submitted']);
        });
    }
};
