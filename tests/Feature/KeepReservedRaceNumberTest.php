<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Enrollments\BringBackEnrollment;
use App\Actions\Enrollments\PickRaceNumber;
use App\Actions\Enrollments\RejectEnrollment;
use App\Actions\Enrollments\WithdrawEnrollment;
use App\Actions\LicenceRequests\EmitLicence;
use App\Enums\BibReservationStatus;
use App\Enums\LicenceRequestPaymentStatus;
use App\Models\BibReservation;
use App\Models\Championship;
use App\Models\Enrollment;
use App\Models\Licence;
use App\Models\LicenceRequest;
use App\Models\Participant;
use App\Models\User;
use App\Support\EnrollmentSubjects;
use App\View\Components\RaceNumberPicker;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Plannr\Laravel\FastRefreshDatabase\Traits\FastRefreshDatabase;
use Tests\EnablesLicencesAndEnrollments;
use Tests\TestCase;

class KeepReservedRaceNumberTest extends TestCase
{
    use EnablesLicencesAndEnrollments;
    use FastRefreshDatabase;

    private Championship $championship;

    private BibReservation $copied;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-05 10:00');

        Notification::fake();
        Storage::fake('licence-documents');

        $this->championship = Championship::factory()->openForEnrollment(reservesRaceNumber: true)->create([
            'start_at' => '2027-03-01',
            'end_at' => '2027-10-31',
        ]);
        $this->copied = BibReservation::factory()->recycle($this->championship)->withLicence('A200001')->create(['bib' => 5, 'driver' => 'Mario Rossi']);
    }

    public function test_renewing_a_verified_licence_keeps_the_number_copied_for_it(): void
    {
        $user = User::factory()->create();
        $previous = Licence::factory()->verified()->for($user)->create(['validity_year' => 2026, 'number' => 'A200001']);

        $this->assertSame(5, $this->heldBib($user, 'renew:'.$previous->ulid));

        $this->enroll($user, 'renew:'.$previous->ulid)->assertSessionHasNoErrors();

        $this->assertKeptBy($this->championship->enrollments()->sole());
    }

    public function test_renewing_from_a_race_linked_to_the_account_keeps_the_number_copied_for_it(): void
    {
        $user = User::factory()->create();
        $participation = $this->linkedRace($user);

        $this->assertSame(5, $this->heldBib($user, 'renew:race-'.$participation->uuid));

        $this->enroll($user, 'renew:race-'.$participation->uuid)->assertSessionHasNoErrors();

        $this->assertKeptBy($this->championship->enrollments()->sole());
    }

    public function test_a_declared_licence_not_verified_does_not_release_the_number(): void
    {
        $user = User::factory()->create();
        $declared = Licence::factory()->for($user)->create(['validity_year' => 2026, 'number' => 'A200001']);

        $this->assertNull($this->heldBib($user, 'renew:'.$declared->ulid));

        $this->enroll($user, 'renew:'.$declared->ulid, bib: 5)->assertSessionHasErrors('bib');

        $this->assertSame(BibReservationStatus::Confirmed, $this->copied->fresh()->status);
    }

    public function test_a_number_only_typed_in_is_left_to_the_organizer(): void
    {
        $enrollment = $this->waitingEnrollment(User::factory()->create());

        $this->actingAs($enrollment->user);
        $this->assertSame('r', (new RaceNumberPicker($this->championship, $enrollment))->states[5]);

        $this->put(route('my-enrollments.race-number.update', $enrollment), ['bib' => 5])->assertSessionHasErrors('bib');
        $this->assertSame(BibReservationStatus::Confirmed, $this->copied->fresh()->status);

        $this->actingAs(User::factory()->organizer()->create());
        $this->get(route('enrollments.show', $enrollment))
            ->assertSee('Number 5 is reserved for Mario Rossi')
            ->assertSee(__('Use number :bib', ['bib' => 5]));

        $this->put(route('enrollments.race-number.update', $enrollment), ['bib' => 5])->assertSessionHasNoErrors();

        $this->assertKeptBy($enrollment);
    }

    public function test_the_driver_of_an_enrollment_without_a_number_picks_only_the_one_reserved_for_them(): void
    {
        $user = User::factory()->create();
        $this->linkedRace($user);
        $enrollment = $this->waitingEnrollment($user);

        $this->actingAs($user);
        $picker = new RaceNumberPicker($this->championship, $enrollment);

        $this->assertSame('f', $picker->states[5]);
        $this->assertSame([__('Number :bib is reserved for :driver.', ['bib' => 5, 'driver' => 'Mario Rossi'])], $picker->heldNumbers->all());

        $this->put(route('my-enrollments.race-number.update', $enrollment), ['bib' => 77])
            ->assertSessionHasErrors(['bib' => __('The licence already has race number :bib reserved.', ['bib' => 5])]);
        $this->put(route('my-enrollments.race-number.update', $enrollment), ['bib' => 5])->assertSessionHasNoErrors();

        $this->assertKeptBy($enrollment);
    }

    public function test_the_emitted_licence_has_one_reservation_also_when_its_number_changed(): void
    {
        $user = User::factory()->create();
        $this->linkedRace($user);
        $enrollment = $this->waitingEnrollment($user);
        app(PickRaceNumber::class)($enrollment, 5, $user);

        $this->emit($enrollment, 'B300003');

        $this->assertOnlyReservation(5, 'B300003');
    }

    public function test_a_number_picked_before_the_licence_is_emitted_replaces_the_copied_one(): void
    {
        $enrollment = $this->waitingEnrollment(User::factory()->create());
        app(PickRaceNumber::class)($enrollment, 77, $enrollment->user);

        $this->emit($enrollment, 'A200001');

        $this->assertOnlyReservation(77, 'A200001');

        app(WithdrawEnrollment::class)($enrollment);

        $this->assertOnlyReservation(5, 'A200001');
    }

    public function test_a_reserved_number_moves_to_the_new_licence_when_the_enrollment_picked_none(): void
    {
        $user = User::factory()->create();
        $this->linkedRace($user);

        $this->emit($this->waitingEnrollment($user), 'B300003');

        $this->assertOnlyReservation(5, 'B300003');
    }

    public function test_withdrawing_or_rejecting_gives_the_copied_reservation_back_as_it_was(): void
    {
        $user = User::factory()->create();
        $this->linkedRace($user);
        $before = $this->copied->fresh()->only(['bib', 'driver', 'driver_licence', 'driver_licence_hash', 'status', 'enrollment_id', 'released_at', 'replaced_by_enrollment_id']);

        foreach ([fn (Enrollment $enrollment) => app(WithdrawEnrollment::class)($enrollment), fn (Enrollment $enrollment) => app(RejectEnrollment::class)($enrollment, 'Not eligible.')] as $close) {
            $enrollment = $this->waitingEnrollment($user);
            app(PickRaceNumber::class)($enrollment, 5, $user);

            $close($enrollment);

            $this->assertSame(0, $enrollment->reservations()->notReleased()->count());
            $this->assertEquals($before, $this->copied->fresh()->only(array_keys($before)));
        }
    }

    public function test_the_copied_reservation_stays_released_when_its_number_was_taken_meanwhile(): void
    {
        $user = User::factory()->create();
        $this->linkedRace($user);
        $enrollment = $this->waitingEnrollment($user);
        app(PickRaceNumber::class)($enrollment, 5, $user);
        app(PickRaceNumber::class)($enrollment, 77, User::factory()->organizer()->create(), byOrganizer: true);
        BibReservation::factory()->recycle($this->championship)->withLicence('C400004')->create(['bib' => 5]);

        app(WithdrawEnrollment::class)($enrollment);

        $this->assertOnlyReservation(5, 'C400004');
    }

    public function test_an_enrollment_brought_back_with_a_new_licence_number_finds_its_number(): void
    {
        $user = User::factory()->create();
        $this->linkedRace($user);
        $enrollment = $this->waitingEnrollment($user);
        app(PickRaceNumber::class)($enrollment, 5, $user);
        app(WithdrawEnrollment::class)($enrollment);
        $this->emit($enrollment, 'B300003');

        app(BringBackEnrollment::class)($enrollment);

        $this->assertOnlyReservation(5, 'B300003');
    }

    public function test_two_enrollments_cannot_keep_the_same_number(): void
    {
        $user = User::factory()->create();
        $this->linkedRace($user);
        $first = $this->waitingEnrollment($user);
        $second = $this->waitingEnrollment($user);
        app(PickRaceNumber::class)($first, 5, $user);

        $this->expectException(ValidationException::class);

        app(PickRaceNumber::class)($second, 5, $user);
    }

    private function enroll(User $user, string $subject, ?int $bib = null): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($user)->post(route('public.championships.enrollment.store', $this->championship), ['subject' => $subject, 'bib' => $bib]);
    }

    private function heldBib(User $user, string $subject): ?int
    {
        $bib = EnrollmentSubjects::for($user, $this->championship)->firstWhere('value', $subject)['heldBib'];

        return $bib === null ? null : (int) $bib;
    }

    /**
     * An Enrollment waiting for a request whose previous number was typed in.
     */
    private function waitingEnrollment(User $user): Enrollment
    {
        $licenceRequest = LicenceRequest::factory()->verified()->for($user)->create([
            'previous_licence_number' => 'A200001',
            'payment_status' => LicenceRequestPaymentStatus::Paid,
            'validity_year' => 2027,
        ]);

        return Enrollment::factory()->for($this->championship)->waitingFor($licenceRequest)->create();
    }

    private function linkedRace(User $user): Participant
    {
        return Participant::factory()
            ->for(Championship::factory()->create(['start_at' => '2026-03-01']))
            ->driver(['bib' => 5, 'first_name' => 'Mario', 'last_name' => 'Rossi', 'licence_number' => 'A200001', 'birth_date' => '2000-05-14'])
            ->create(['claimed_by' => $user->getKey(), 'confirmed_at' => now()->subMonths(6)]);
    }

    private function emit(Enrollment $enrollment, string $number): Licence
    {
        return app(EmitLicence::class)($enrollment->licenceRequest, User::factory()->organizer()->create(), $number, 2027, UploadedFile::fake()->create('licence.pdf', 100, 'application/pdf'));
    }

    private function assertKeptBy(Enrollment $enrollment): void
    {
        $this->assertOnlyReservation(5, 'A200001');
        $this->assertSame($enrollment->getKey(), $this->championship->reservations()->notReleased()->sole()->enrollment_id);
        $this->assertSame(BibReservationStatus::Released, $this->copied->fresh()->status);
    }

    private function assertOnlyReservation(int $bib, string $licenceNumber): void
    {
        $reservation = $this->championship->reservations()->notReleased()->sole();

        $this->assertSame($bib, (int) $reservation->bib);
        $this->assertSame($licenceNumber, $reservation->driver_licence);
        $this->assertSame(Licence::hashNumber($licenceNumber), $reservation->driver_licence_hash);
    }
}
