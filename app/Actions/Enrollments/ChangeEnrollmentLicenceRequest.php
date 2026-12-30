<?php

declare(strict_types=1);

namespace App\Actions\Enrollments;

use App\Enums\EnrollmentStatus;
use App\Models\Championship;
use App\Models\Enrollment;
use App\Models\LicenceRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The organizer moves a submitted Enrollment, waiting for a Licence Request, to another open driver request of the same
 * User, e.g. when the driver filled in more than one by mistake. The request is moved to the championship's year when
 * it is for another one, unless an active Enrollment waits for it. When the Enrollment's option covers the renewal, the
 * cover moves too: the request left behind goes back to its own payment, and a request already paid on its own keeps
 * its payment, refunded outside the platform. The Enrollment keeps its payment and race number.
 */
class ChangeEnrollmentLicenceRequest
{
    public function __construct(
        private GrantEnrollmentEntitlements $grantEnrollmentEntitlements,
    ) {}

    /**
     * @throws ValidationException
     */
    public function __invoke(Enrollment $enrollment, string $licenceRequestUlid): Enrollment
    {
        $championship = $enrollment->championship;
        $year = $championship->start_at->year;

        $changed = DB::transaction(function () use ($enrollment, $licenceRequestUlid, $championship, $year) {
            Championship::query()->whereKey($championship->getKey())->lockForUpdate()->firstOrFail();

            $locked = $enrollment->lockInStatus([EnrollmentStatus::Submitted], 'licence_request', __('Only a submitted enrollment can change licence request.'));

            if ($locked->licence_id !== null) {
                throw ValidationException::withMessages(['licence_request' => __('The enrollment already has a licence.')]);
            }

            $candidate = self::candidates($locked)->firstWhere('ulid', $licenceRequestUlid);

            if ($candidate === null) {
                throw ValidationException::withMessages(['licence_request' => __('The licence request is not available.')]);
            }

            $requests = LicenceRequest::query()
                ->whereKey(array_filter([$locked->licence_request_id, $candidate->getKey()]))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $target = $requests->get($candidate->getKey());
            $previous = $locked->licence_request_id === null ? null : $requests->get($locked->licence_request_id);

            if ($target->validity_year !== $year) {
                if (Enrollment::query()->whereBelongsTo($target)->active()->exists()) {
                    throw ValidationException::withMessages(['licence_request' => __('Another enrollment waits for this licence request: its year can\'t change to :year.', ['year' => $year])]);
                }

                $target->update(['validity_year' => $year]);
            }

            Enrollment::ensureNotEnrolled($championship, null, $target, except: $locked);

            $locked->update([
                'licence_request_id' => $target->getKey(),
                'payment_allowed_at' => null,
                'payment_allowed_by' => null,
            ]);

            if ($locked->option?->covers_licence_renewal === true) {
                if ($previous?->covering_enrollment_id === $locked->getKey()) {
                    $previous->uncover();
                }

                $target->coverWith($locked);
            }

            return $locked;
        });

        ($this->grantEnrollmentEntitlements)($changed);

        return $changed;
    }

    /**
     * The requests the Enrollment can move to: the open driver requests of its User, of any year, other than the one it
     * waits for. None once its account is deleted.
     *
     * @return Collection<int, LicenceRequest>
     */
    public static function candidates(Enrollment $enrollment): Collection
    {
        if ($enrollment->user_id === null) {
            return new Collection;
        }

        return LicenceRequest::query()
            ->where('user_id', $enrollment->user_id)
            ->when($enrollment->licence_request_id, fn (Builder $query, int $id) => $query->whereKeyNot($id))
            ->open()
            ->where(fn (Builder $query) => $query->whereNull('licence_type')->orWhere(fn (Builder $query) => $query->forDriverLicence()))
            ->with(['documents', 'changeRequests'])
            ->orderBy('id')
            ->get();
    }
}
