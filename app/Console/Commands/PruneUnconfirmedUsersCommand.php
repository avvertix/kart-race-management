<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\DeleteUser;
use App\Models\Enrollment;
use App\Models\Licence;
use App\Models\LicenceRequest;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

class PruneUnconfirmedUsersCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'users:prune-unconfirmed';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Delete the accounts created with a one-time code more than 7 days ago whose code was never entered';

    /**
     * Execute the console command. An account waiting for a code just sent is kept, and so is one with licences or
     * enrollments: it should have none before the address is confirmed, but they would be left without their User.
     */
    public function handle(DeleteUser $deleteUser): int
    {
        $users = User::query()
            ->where('awaiting_code_since', '<', now()->subDays(7))
            ->whereNull('email_verified_at')
            ->whereNull('password')
            ->whereDoesntHave('oneTimePasswords', fn (Builder $query) => $query->where('expires_at', '>', now()))
            ->whereNotIn('id', Enrollment::query()->whereNotNull('user_id')->select('user_id'))
            ->whereNotIn('id', LicenceRequest::query()->whereNotNull('user_id')->select('user_id'))
            ->whereNotIn('id', Licence::query()->whereNotNull('user_id')->select('user_id'))
            ->get();

        $users->each(fn (User $user) => $deleteUser($user));

        $this->info("Deleted {$users->count()} unconfirmed accounts.");

        return self::SUCCESS;
    }
}
