<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\LicenceRequest;
use App\Notifications\LicenceRequestUnfinished;
use Illuminate\Console\Command;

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
    protected $description = 'Remind the Users whose licence request waits for them, after 3 and 7 days without activity';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $count = 0;

        LicenceRequest::query()
            ->openToRequester()
            ->with(['user', 'documents', 'changeRequests'])
            ->lazyById()
            ->each(function (LicenceRequest $licenceRequest) use (&$count): void {
                $reminder = $licenceRequest->hasRequesterToDo() ? $licenceRequest->dueReminder() : null;

                if ($reminder === null) {
                    return;
                }

                $licenceRequest->markReminded($reminder);
                $licenceRequest->user->notify(new LicenceRequestUnfinished($licenceRequest));

                $count++;
            });

        $this->info("Reminded the requesters of {$count} unfinished licence requests.");

        return self::SUCCESS;
    }
}
