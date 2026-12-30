<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\LicenceRequest;
use App\Notifications\LicenceRequestUnfinished;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RemindUnfinishedLicenceRequestsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'licence-requests:remind-unfinished';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Remind the Users, in one notification at most every 4 days, whose licence requests wait for them after 3 and 7 days without activity';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $dueByUser = LicenceRequest::query()
            ->openToRequester()
            ->whereHas('user')
            ->with(['user', 'documents', 'changeRequests', 'enrollments'])
            ->lazyById()
            ->filter(fn (LicenceRequest $licenceRequest): bool => $licenceRequest->hasRequesterToDo() && $licenceRequest->dueReminder() !== null)
            ->collect()
            ->groupBy('user_id')
            ->reject(fn (Collection $licenceRequests): bool => LicenceRequest::wasRecentlyReminded($licenceRequests->firstOrFail()->user));

        $dueByUser->each(fn (Collection $licenceRequests) => DB::transaction(function () use ($licenceRequests): void {
            $licenceRequests->each(fn (LicenceRequest $licenceRequest) => $licenceRequest->markReminded());

            $licenceRequests->firstOrFail()->user->notify(new LicenceRequestUnfinished($licenceRequests->pluck('ulid')->all()));
        }));

        $this->info("Reminded {$dueByUser->count()} users of {$dueByUser->flatten(1)->count()} unfinished licence requests.");

        return self::SUCCESS;
    }
}
