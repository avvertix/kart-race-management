<?php

declare(strict_types=1);

use App\Actions\CloseAccountRecords;
use App\Support\AccountRecords;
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
     * Apply to the accounts deleted before the rule in docs/reference/lifecycles.md#deleted-accounts what deleting one
     * does now. Running it again changes nothing: it only takes the records whose account no longer exists, and leaves
     * them without an owner.
     */
    public function process(): void
    {
        collect(['enrollments', 'licences', 'licence_requests'])
            ->flatMap(fn (string $table) => DB::table($table)
                ->whereNotNull('user_id')
                ->whereNotIn('user_id', DB::table('users')->select('id'))
                ->distinct()
                ->pluck('user_id'))
            ->unique()
            ->each(fn (int $userId) => DB::transaction(fn () => app(CloseAccountRecords::class)(AccountRecords::of($userId, lock: true))));
    }
};
