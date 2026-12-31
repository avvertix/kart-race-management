<?php

declare(strict_types=1);

namespace App\Actions\Enrollments;

use App\Enums\EnrollmentStatus;
use App\Models\Championship;
use App\Models\Enrollment;
use App\Models\User;
use App\Notifications\EnrollmentPaymentAllowed;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AllowEnrollmentPayment
{
    /**
     * The organizer gives the go-ahead to pay an Enrollment for a first licence, once they know which steps it needs,
     * and the driver is told how to pay. See Enrollment::waitsForPaymentGoAhead().
     *
     * @throws ValidationException when the Enrollment is not submitted, or its payment doesn't wait for the go-ahead
     */
    public function __invoke(Enrollment $enrollment, User $organizer): Enrollment
    {
        $allowed = DB::transaction(function () use ($enrollment, $organizer) {
            Championship::query()->whereKey($enrollment->championship_id)->lockForUpdate()->firstOrFail();

            $locked = $enrollment->lockInStatus([EnrollmentStatus::Submitted], 'payment', __('Only a submitted enrollment can get the go-ahead.'));

            if (! $locked->waitsForPaymentGoAhead()) {
                throw ValidationException::withMessages(['payment' => __('The payment is not waiting for a go-ahead.')]);
            }

            $locked->update(['payment_allowed_at' => now(), 'payment_allowed_by' => $organizer->getKey()]);

            return $locked;
        });

        $allowed->user?->notify(new EnrollmentPaymentAllowed($allowed));

        return $allowed;
    }
}
