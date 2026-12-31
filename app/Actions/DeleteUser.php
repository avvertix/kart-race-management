<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Championship;
use App\Models\Enrollment;
use App\Models\Participant;
use App\Models\User;
use App\Support\AccountRecords;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeleteUser
{
    public function __construct(private readonly CloseAccountRecords $closeAccountRecords) {}

    /**
     * Delete the given user, detaching the participants they added or claimed and closing what they left open, see
     * CloseAccountRecords. Paid and confirmed Enrollments, paid Licence Requests and issued Licences stay without an owner.
     *
     * @param  ?string  $acknowledged  the fingerprint of what the person accepted to lose, see AccountRecords::fingerprint()
     *
     * @throws ValidationException while a payment proof waits for review, or when what is lost was not acknowledged as it is now
     */
    public function __invoke(User $user, ?string $acknowledged = null): void
    {
        // Read before the transaction, so that inside it the payments are read after the locks
        $championships = Enrollment::query()->where('user_id', $user->getKey())->active()->distinct()->pluck('championship_id');

        DB::transaction(function () use ($user, $acknowledged, $championships): void {
            Championship::query()->whereKey($championships->all())->orderBy('id')->lockForUpdate()->get();

            $records = AccountRecords::of($user->getKey(), lock: true);

            if ($records->underReview()->isNotEmpty()) {
                throw ValidationException::withMessages(['account' => __('A payment proof waits for the organizer\'s review: the account can be deleted once it is confirmed or rejected.')]);
            }

            if ($records->fingerprint() !== null && $records->fingerprint() !== $acknowledged) {
                throw ValidationException::withMessages(['account' => __('Read what can\'t be recovered and tick the box to confirm.')]);
            }

            ($this->closeAccountRecords)($records);

            Participant::where('added_by', $user->id)->update(['added_by' => null]);
            Participant::where('claimed_by', $user->id)->update(['claimed_by' => null]);

            $user->delete();
        });
    }
}
