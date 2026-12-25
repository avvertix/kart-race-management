<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\LicenceRequests\SendLicenceRequestComments;
use App\Enums\LicenceRequestStatus;
use App\Models\LicenceRequest;
use Illuminate\Console\Command;

class SendLicenceRequestCommentsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'licence-requests:send-comments';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Email the requesters the comments of the organizer, once none was added for 30 minutes';

    /**
     * Execute the console command.
     */
    public function handle(SendLicenceRequestComments $sendComments): int
    {
        $count = 0;

        LicenceRequest::query()
            ->where('status', LicenceRequestStatus::Submitted)
            ->whereHas('user')
            ->with(['documents', 'changeRequests'])
            ->lazyById()
            ->filter(fn (LicenceRequest $licenceRequest): bool => $licenceRequest->hasCommentsToSend())
            ->each(function (LicenceRequest $licenceRequest) use ($sendComments, &$count): void {
                $count += (int) $sendComments($licenceRequest);
            });

        $this->info("Sent the comments on {$count} licence requests.");

        return self::SUCCESS;
    }
}
