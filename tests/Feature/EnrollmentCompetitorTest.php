<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Enrollments\PickRaceNumber;
use App\Data\HolderData;
use App\Enums\BibReservationStatus;
use App\Enums\EnrollmentPaymentStatus;
use App\Enums\EnrollmentStatus;
use App\Models\Championship;
use App\Models\Enrollment;
use App\Models\Licence;
use App\Models\LicenceRequest;
use App\Models\User;
use Database\Factories\LicenceFactory;
use Illuminate\Validation\ValidationException;
use Plannr\Laravel\FastRefreshDatabase\Traits\FastRefreshDatabase;
use Tests\EnablesLicencesAndEnrollments;
use Tests\TestCase;

class EnrollmentCompetitorTest extends TestCase
{
    use EnablesLicencesAndEnrollments;
    use FastRefreshDatabase;

    public function test_an_underage_driver_needs_an_adult_competitor_other_than_themselves(): void
    {
        $championship = $this->championship();
        $user = User::factory()->create();
        $driver = Licence::factory()->for($user)->create(['holder' => $this->holder('Luca', 15), 'includes_competitor' => true]);
        $underage = Licence::factory()->for($user)->create(['holder' => $this->holder('Anna', 16), 'includes_competitor' => true]);
        $parent = Licence::factory()->for($user)->create(['holder' => $this->holder('Mario', 45), 'includes_competitor' => true]);

        $this->actingAs($user)
            ->get(route('public.championships.enrollment', $championship))
            ->assertSee('value="'.$parent->ulid.'"', false)
            ->assertDontSee('value="'.$underage->ulid.'"', false);

        foreach ([$driver, $underage] as $competitor) {
            $this->actingAs($user)
                ->post(route('public.championships.enrollment.store', $championship), ['subject' => 'licence:'.$driver->ulid, 'competitor_licence' => $competitor->ulid])
                ->assertSessionHasErrors('competitor_licence');
        }

        $this->actingAs($user)
            ->post(route('public.championships.enrollment.store', $championship), ['subject' => 'licence:'.$driver->ulid, 'competitor_licence' => $parent->ulid])
            ->assertSessionHasNoErrors();

        $this->assertTrue($championship->enrollments()->sole()->competitorLicence->is($parent));
    }

    public function test_the_parent_in_the_licence_request_acts_as_competitor(): void
    {
        $championship = $this->championship();
        $user = User::factory()->create();
        $previous = Licence::factory()->for($user)->create(['holder' => $this->holder('Luca', 15), 'validity_year' => $championship->start_at->year - 1]);

        $this->actingAs($user)
            ->post(route('public.championships.enrollment.store', $championship), ['subject' => 'renew:'.$previous->ulid])
            ->assertSessionHasNoErrors();

        $renewing = $championship->enrollments()->sole();

        $this->assertNull($renewing->competitor_licence_id);
        $this->assertNotContains(__('The driver is underage and no competitor is named.'), $renewing->missingForConfirmation());

        $this->actingAs($user)
            ->get(route('my-enrollments.show', $renewing))
            ->assertSee(__('The driver is underage: the parent or guardian you enter in the licence request acts as competitor.'));

        $emitted = Licence::factory()->verified()->for($user)->create([
            'holder' => $this->holder('Anna', 14),
            'licence_request_id' => LicenceRequest::factory()->underage()->for($user)->create()->getKey(),
        ]);

        $this->actingAs($user)
            ->post(route('public.championships.enrollment.store', $championship), ['subject' => 'licence:'.$emitted->ulid])
            ->assertSessionHasNoErrors();

        $enrollment = $championship->enrollments()->where('licence_id', $emitted->getKey())->sole();

        $this->assertSame('Mario Rossi', $enrollment->competitorParent()?->fullName());
        $this->assertFalse($enrollment->isMissingCompetitor());
        $this->assertNotContains(__('The driver is underage and no competitor is named.'), $enrollment->missingForConfirmation());

        $this->actingAs($user)
            ->get(route('my-enrollments.show', $enrollment))
            ->assertSee('Mario Rossi')
            ->assertSee(__('parent or guardian, from the licence request'));
    }

    public function test_the_licence_number_of_the_parent_acting_as_competitor_shows_on_the_enrollment(): void
    {
        $championship = $this->championship();
        $user = User::factory()->create();
        $parent = $this->holder('Mario', 45);
        $parent->licence_number = 'PARENT-123';
        $emitted = Licence::factory()->verified()->for($user)->create([
            'holder' => $this->holder('Anna', 14),
            'licence_request_id' => LicenceRequest::factory()->underage()->for($user)->create(['parents' => [$parent]])->getKey(),
        ]);

        $this->actingAs($user)
            ->post(route('public.championships.enrollment.store', $championship), ['subject' => 'licence:'.$emitted->ulid])
            ->assertSessionHasNoErrors();

        $enrollment = $championship->enrollments()->sole();

        $this->actingAs($user)
            ->get(route('my-enrollments.show', $enrollment))
            ->assertSeeInOrder([$parent->fullName(), 'PARENT-123', __('parent or guardian, from the licence request')]);

        $this->actingAs(User::factory()->organizer()->create())
            ->get(route('enrollments.show', $enrollment))
            ->assertSeeInOrder([$parent->fullName(), 'PARENT-123', __('parent or guardian, from the licence request')]);
    }

    public function test_an_underage_driver_with_a_declared_licence_still_names_a_competitor(): void
    {
        $championship = $this->championship();
        $user = User::factory()->create();
        $declared = Licence::factory()->for($user)->create(['holder' => $this->holder('Luca', 15)]);

        $this->actingAs($user)
            ->post(route('public.championships.enrollment.store', $championship), ['subject' => 'licence:'.$declared->ulid])
            ->assertSessionHasErrors(['competitor_licence' => __('The driver is underage: name the competitor.')]);
    }

    public function test_the_driver_and_the_organizer_set_the_competitor_until_confirmation(): void
    {
        $championship = $this->championship();
        $user = User::factory()->create();
        $enrollment = Enrollment::factory()->for($championship)->for($user)->create([
            'licence_id' => Licence::factory()->verified()->for($user)->create(['holder' => $this->holder('Luca', 15)]),
        ]);
        $parent = Licence::factory()->for($user)->create(['holder' => $this->holder('Mario', 45), 'includes_competitor' => true]);
        $other = Licence::factory()->for($user)->create(['holder' => $this->holder('Paola', 40), 'includes_competitor' => true]);

        $this->assertContains(__('The driver is underage and no competitor is named.'), $enrollment->missingForConfirmation());

        $this->actingAs($user)
            ->put(route('my-enrollments.competitor.update', $enrollment), ['competitor_licence' => $parent->ulid])
            ->assertRedirect(route('my-enrollments.show', $enrollment));

        $this->assertTrue($enrollment->fresh()->competitorLicence->is($parent));
        $this->assertNotContains(__('The driver is underage and no competitor is named.'), $enrollment->fresh()->missingForConfirmation());

        $this->actingAs(User::factory()->organizer()->create())
            ->put(route('enrollments.competitor.update', $enrollment), ['competitor_licence' => $other->ulid])
            ->assertRedirect(route('enrollments.show', $enrollment));

        $this->assertTrue($enrollment->fresh()->competitorLicence->is($other));

        $enrollment->update(['status' => EnrollmentStatus::Confirmed]);

        $this->actingAs($user)
            ->put(route('my-enrollments.competitor.update', $enrollment), ['competitor_licence' => $parent->ulid])
            ->assertForbidden();
    }

    public function test_an_enrolled_declared_licence_cannot_be_changed_or_removed(): void
    {
        $championship = $this->championship();
        $user = User::factory()->create();
        $licence = Licence::factory()->for($user)->create();
        $competitor = Licence::factory()->for($user)->create(['holder' => $this->holder('Mario', 45), 'includes_competitor' => true]);
        Enrollment::factory()->for($championship)->for($user)->create(['licence_id' => $licence->getKey(), 'competitor_licence_id' => $competitor->getKey()]);

        foreach ([$licence, $competitor] as $enrolled) {
            $this->actingAs($user)->get(route('my-licences.edit', $enrolled))->assertForbidden();
            $this->actingAs($user)->delete(route('my-licences.destroy', $enrolled))->assertForbidden();
        }
    }

    public function test_an_enrollment_cannot_be_withdrawn_while_its_payment_proof_is_reviewed(): void
    {
        $championship = $this->championship();
        $user = User::factory()->create();
        $enrollment = Enrollment::factory()->for($championship)->for($user)->create(['amount' => 9000, 'payment_status' => EnrollmentPaymentStatus::PaymentSubmitted]);

        $this->actingAs($user)
            ->post(route('my-enrollments.withdraw', $enrollment))
            ->assertForbidden();

        $organizer = User::factory()->organizer()->create();

        $this->actingAs($organizer)
            ->post(route('enrollments.withdraw', $enrollment))
            ->assertSessionHasErrors('enrollment');

        $this->actingAs($organizer)
            ->post(route('enrollments.reject', $enrollment), ['reason' => 'Not eligible.'])
            ->assertSessionHasErrors('enrollment');

        $this->assertSame(EnrollmentStatus::Submitted, $enrollment->fresh()->status);
    }

    public function test_the_race_number_changes_only_while_enrollment_is_open(): void
    {
        $championship = $this->championship(grantsNumber: true);
        $enrollment = Enrollment::factory()->for($championship)->create();

        $this->actingAs($enrollment->user)
            ->get(route('my-enrollments.race-number.edit', $enrollment))
            ->assertOk();

        $this->travel(2)->months();

        $this->actingAs($enrollment->user)
            ->get(route('my-enrollments.race-number.edit', $enrollment))
            ->assertForbidden();
    }

    public function test_once_the_race_number_is_confirmed_only_the_organizer_changes_it(): void
    {
        $championship = $this->championship(grantsNumber: true);
        $enrollment = Enrollment::factory()->for($championship)->create();
        $organizer = User::factory()->organizer()->create();

        $reservation = app(PickRaceNumber::class)($enrollment, 7, $enrollment->user);

        $this->actingAs($organizer)
            ->post(route('bib-reservations.confirm', $reservation))
            ->assertSessionHasNoErrors();

        $this->assertSame(BibReservationStatus::Confirmed, $reservation->fresh()->status);

        $this->actingAs($enrollment->user)
            ->get(route('my-enrollments.show', $enrollment))
            ->assertDontSee(route('my-enrollments.race-number.edit', $enrollment))
            ->assertSee(__('Confirmed by the organizer: ask them to change it.'));

        $this->actingAs($enrollment->user)
            ->get(route('my-enrollments.race-number.edit', $enrollment))
            ->assertForbidden();

        try {
            app(PickRaceNumber::class)($enrollment, 8, $enrollment->user);
            $this->fail('The driver changed a confirmed race number.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('bib', $exception->errors());
        }

        $this->actingAs($organizer)
            ->put(route('enrollments.race-number.update', $enrollment), ['bib' => 9])
            ->assertSessionHasNoErrors();

        $reservation->refresh();
        $this->assertSame(9, $reservation->bib);
        $this->assertSame(BibReservationStatus::Confirmed, $reservation->status);
    }

    private function championship(bool $grantsNumber = false): Championship
    {
        return Championship::factory()
            ->openForEnrollment(reservesRaceNumber: $grantsNumber, requiresCompetitor: true)
            ->create(['start_at' => today()->startOfYear()->addMonths(2)]);
    }

    private function holder(string $firstName, int $age): HolderData
    {
        $holder = LicenceFactory::holder($firstName, 'Rossi');
        $holder->birth_date = today()->subYears($age)->toDateString();
        $holder->fiscal_code = mb_strtoupper($firstName).'RSS'.$age;

        return $holder;
    }
}
