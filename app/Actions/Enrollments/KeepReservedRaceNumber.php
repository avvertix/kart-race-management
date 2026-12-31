<?php

declare(strict_types=1);

namespace App\Actions\Enrollments;

use App\Enums\BibReservationStatus;
use App\Enums\LicenceSource;
use App\Models\BibReservation;
use App\Models\Championship;
use App\Models\Enrollment;
use App\Models\Licence;
use App\Models\LicenceRequest;
use App\Models\Participant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Let a Driver who renews keep the race number reserved with last year's licence number, e.g. copied from last season.
 * The Enrollment gets its own reservation, and the one it replaces is released until the Enrollment is withdrawn or
 * rejected, see Enrollment::releaseNumbers().
 */
class KeepReservedRaceNumber
{
    /**
     * Give the reserved number to the Enrollment, confirmed as it was. It stays bound to last year's licence number until
     * the new licence is emitted. Call it inside PickRaceNumber::whileHolding() and a transaction.
     *
     * @throws ValidationException when the reservation was released or taken meanwhile
     */
    public function __invoke(Enrollment $enrollment, BibReservation $reserved, User $user): BibReservation
    {
        $locked = BibReservation::query()->whereKey($reserved->getKey())->lockForUpdate()->firstOrFail();

        if ($locked->status !== BibReservationStatus::Confirmed || (int) $locked->bib !== (int) $reserved->bib) {
            throw ValidationException::withMessages(['bib' => __('Race number :bib is not available anymore, pick another one.', ['bib' => $reserved->bib])]);
        }

        $this->replace($locked, $enrollment);

        $attributes = [
            'bib' => $locked->bib,
            'status' => BibReservationStatus::Confirmed,
            'driver' => $enrollment->holder()?->fullName() ?? $locked->driver,
            'driver_licence' => $locked->driver_licence,
            'driver_licence_hash' => $locked->driver_licence_hash,
            'licence_type' => $locked->licence_type,
        ];

        $own = $enrollment->reservations()->notReleased()->first();

        if ($own !== null) {
            $own->update($attributes);

            return $own;
        }

        return $enrollment->championship->reservations()->create([
            ...$attributes,
            'enrollment_id' => $enrollment->getKey(),
            'created_by_user_id' => $user->getKey(),
        ]);
    }

    /**
     * The confirmed reservation of the licence number that no Enrollment holds yet.
     */
    public static function find(Championship $championship, ?string $licenceHash): ?BibReservation
    {
        if ($licenceHash === null) {
            return null;
        }

        return BibReservation::query()
            ->inChamphionship($championship)
            ->where('status', BibReservationStatus::Confirmed)
            ->notExpired()
            ->whereNull('enrollment_id')
            ->licenceHash($licenceHash)
            ->first();
    }

    /**
     * The reservation an Enrollment waiting for a Licence Request can keep. The organizer can also use the one found with
     * a number that was only typed in the request.
     */
    public static function forEnrollment(Enrollment $enrollment, bool $byOrganizer = false): ?BibReservation
    {
        $licenceRequest = $enrollment->licence_id === null ? $enrollment->licenceRequest : null;

        return self::find($enrollment->championship, $byOrganizer ? $licenceRequest?->previous_licence_number_hash : self::provenLicenceHash($licenceRequest));
    }

    /**
     * The hash of last year's licence number, when more than the User's word says it is their Driver's: a verified or
     * emitted Licence they manage, or a confirmed race linked to their account. Null when the number was only typed in.
     */
    public static function provenLicenceHash(Licence|LicenceRequest|Participant|null $renewed): ?string
    {
        if ($renewed instanceof Licence) {
            return $renewed->isVerifiedOrEmitted() ? $renewed->number_hash : null;
        }

        if ($renewed instanceof Participant) {
            return $renewed->confirmed_at === null ? null : $renewed->driver_licence;
        }

        $hash = $renewed?->previous_licence_number_hash;

        if ($hash === null || $renewed->user_id === null) {
            return null;
        }

        $isProven = Licence::query()
            ->where('user_id', $renewed->user_id)
            ->where('number_hash', $hash)
            ->where(fn (Builder $query) => $query->where('source', LicenceSource::Emitted)->orWhereNotNull('verified_at'))
            ->exists()
            || Participant::query()
                ->registered()
                ->confirmed()
                ->where('driver_licence', $hash)
                ->where(fn (Builder $query) => $query->where('claimed_by', $renewed->user_id)->orWhere('added_by', $renewed->user_id))
                ->exists();

        return $isProven ? $hash : null;
    }

    /**
     * Leave the Driver one reservation once the Licence is emitted, also when its number changed: the one of the
     * Enrollment replaces any other; without one, the reserved number moves to the new Licence. Call it inside the
     * transaction that gives the Licence to the Enrollment.
     */
    public function settle(Enrollment $enrollment, Championship $championship, Licence $licence, LicenceRequest $licenceRequest): void
    {
        $hasNumber = $enrollment->reservations()->notReleased()->exists();

        foreach (array_unique(array_filter([$licence->number_hash, self::provenLicenceHash($licenceRequest)])) as $licenceHash) {
            $reserved = self::find($championship, $licenceHash);

            if ($reserved === null) {
                continue;
            }

            if ($hasNumber) {
                $this->replace($reserved, $enrollment);

                continue;
            }

            $reserved->update([
                'licence_id' => $licence->getKey(),
                'driver_licence' => $licence->number,
                'driver_licence_hash' => $licence->number_hash,
                'licence_type' => $licence->race_licence_category,
            ]);

            $hasNumber = true;
        }
    }

    private function replace(BibReservation $reserved, Enrollment $enrollment): void
    {
        $reserved->update([
            'status' => BibReservationStatus::Released,
            'released_at' => now(),
            'replaced_by_enrollment_id' => $enrollment->getKey(),
        ]);
    }
}
