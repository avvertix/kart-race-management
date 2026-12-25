<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\LicenceRequestStatus;
use App\Enums\NotificationType;
use App\Models\LicenceRequest;
use App\Models\User;
use App\Notifications\LicenceRequestSubmitted;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class NotifyOrganizersOfLicenceRequestsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'licence-requests:notify-organizers';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Tell the organizers, in one notification, which licence requests have something new to check';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $organizers = User::organizersToNotify(NotificationType::LicenceRequestSubmitted);

        $withNews = $organizers->isEmpty() ? collect() : LicenceRequest::query()
            ->where('status', LicenceRequestStatus::Submitted)
            ->with(['documents', 'changeRequests'])
            ->orderBy('submitted_at')
            ->get()
            ->filter(fn (LicenceRequest $licenceRequest): bool => $licenceRequest->hasNewsForOrganizers())
            ->values();

        if ($withNews->isNotEmpty()) {
            DB::transaction(function () use ($withNews, $organizers): void {
                $withNews->each(fn (LicenceRequest $licenceRequest) => $licenceRequest->markOrganizersNotified());

                Notification::send($organizers, new LicenceRequestSubmitted($withNews->pluck('ulid')->all()));
            });
        }

        $this->info("Told the organizers about {$withNews->count()} licence requests with something new to check.");

        return self::SUCCESS;
    }
}
