<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\BibReservation;
use App\Models\Category;
use App\Models\Championship;
use App\Models\DriverLicence;
use App\Models\Participant;
use App\Models\Race;
use App\Models\User;
use App\Notifications\ConfirmParticipantRegistration;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Plannr\Laravel\FastRefreshDatabase\Traits\FastRefreshDatabase;
use Tests\CreateCompetitor;
use Tests\CreateDriver;
use Tests\CreateMechanic;
use Tests\CreateVehicle;
use Tests\TestCase;

class SelfRegistrationTest extends TestCase
{
    use CreateCompetitor;
    use CreateDriver;
    use CreateMechanic;
    use CreateVehicle;
    use FastRefreshDatabase;

    public function test_registration_form_loads()
    {
        config(['races.registration.form' => 'complete']);

        $race = Race::factory()->create();

        $category = Category::factory()->recycle($race->championship)->create();

        $this->travelTo($race->registration_closes_at->subHour());

        $response = $this
            ->get(route('races.registration.create', $race));

        $this->travelBack();

        $response->assertOk();

        $response->assertSee("Register for {$race->name}");
        $response->assertSee('Race number and category');
        $response->assertSee('Driver');
        $response->assertSee('Competitor');
        $response->assertSee('Mechanic');
        $response->assertSee('Vehicle');
        $response->assertDontSee('Bonus');
        $response->assertSee('Consents');
        $response->assertSee('Rules');
        $response->assertSee('Participation price');
    }

    public function test_participant_limit_message_visible_on_registration_form()
    {
        $race = Race::factory()->withTotalParticipantLimit()->create();

        $this->travelTo($race->registration_closes_at->subHour());

        $response = $this
            ->get(route('races.registration.create', $race));

        $this->travelBack();

        $response->assertOk();

        $response->assertSee('Limited number competition');
        $response->assertSee('In this race we can only accept a maximum of 10 participants.');
    }

    public function test_minimal_form_used()
    {
        config(['races.registration.form' => 'minimal']);

        $race = Race::factory()->create();

        $this->travelTo($race->registration_closes_at->subHour());

        $response = $this
            ->get(route('races.registration.create', $race));

        $this->travelBack();

        $response->assertOk();

        $response->assertDontSee('Licence Type');
        $response->assertDontSee('Sex');
        $response->assertDontSee('Mechanic');
        $response->assertDontSee('Vehicle');
        $response->assertDontSee('Bonus');
        $response->assertSee('Consents');
        $response->assertSee('Rules');
        $response->assertSee('Participation price');
    }

    public function test_participant_limit_reached_message_visible_on_registration_form()
    {

        $race = Race::factory()
            ->withTotalParticipantLimit(1)
            ->has(Participant::factory(), 'participants')
            ->create();

        $this->travelTo($race->registration_closes_at->subHour());

        $response = $this
            ->get(route('races.registration.create', $race));

        $this->travelBack();

        $response->assertOk();

        $response->assertSee('We reached the maximum allowed participants to this race.');
    }

    public function test_participant_can_self_register()
    {
        Notification::fake();

        $race = Race::factory()->create();

        $category = Category::factory()->recycle($race->championship)->create();

        $this->travelTo($race->registration_closes_at->subHour());

        $response = $this
            ->from(route('races.registration.create', $race))
            ->post(route('races.registration.store', $race), [
                'bib' => 100,
                'category' => $category->ulid,
                ...$this->generateValidDriver(),
                ...$this->generateValidCompetitor(),
                ...$this->generateValidMechanic(),
                ...$this->generateValidVehicle(),
                'consent_privacy' => true,
                'use_bonus' => 'false',
            ]);

        $this->travelBack();

        $participant = Participant::first();

        $this->assertInstanceOf(Participant::class, $participant);
        $this->assertEquals(100, $participant->bib);
        $this->assertEquals($category->ulid, $participant->category);
        $this->assertTrue($participant->racingCategory->is($category));
        $this->assertEquals('John', $participant->first_name);
        $this->assertEquals('Racer', $participant->last_name);
        $this->assertEquals('en', $participant->locale);

        $response->assertRedirectToSignedRoute('registration.show', [
            'registration' => $participant,
            'p' => $participant->signatureContent(),
        ]);

        $response->assertSessionHasNoErrors();

        $response->assertSessionHas('flash.banner', 'Race registration recorded. Please confirm it using the link sent in the email.');

        Notification::assertCount(2);

        Notification::assertSentTo($participant, function (ConfirmParticipantRegistration $notification, $channels) {
            return $notification->target === 'driver';
        });

        Notification::assertSentTo($participant, function (ConfirmParticipantRegistration $notification, $channels) {
            return $notification->target === 'competitor';
        });
    }

    public function test_guest_cannot_register_without_accepting_the_privacy_policy(): void
    {
        config(['races.registration.form' => 'minimal']);

        Notification::fake();

        $race = Race::factory()->create();

        $category = Category::factory()->recycle($race->championship)->create();

        $this->travelTo($race->registration_closes_at->subHour());

        $this
            ->from(route('races.registration.create', $race))
            ->followingRedirects()
            ->post(route('races.registration.store', $race), [
                'bib' => 100,
                'category' => $category->ulid,
                ...$this->generateValidDriver(),
                ...$this->generateValidCompetitor(),
            ])
            ->assertOk()
            ->assertSee('The Privacy Policy must be accepted.');

        $this->assertDatabaseEmpty('participants');
    }

    public function test_signed_in_user_registers_without_the_privacy_checkbox(): void
    {
        config(['races.registration.form' => 'minimal']);

        Notification::fake();

        $user = User::factory()->create();

        $race = Race::factory()->create();

        $category = Category::factory()->recycle($race->championship)->create();

        $this->travelTo($race->registration_closes_at->subHour());

        $this
            ->actingAs($user)
            ->post(route('races.registration.store', $race), [
                'bib' => 100,
                'category' => $category->ulid,
                ...$this->generateValidDriver(),
                ...$this->generateValidCompetitor(),
            ])
            ->assertSessionHasNoErrors();

        $participant = Participant::sole();

        $this->assertEquals($user->getKey(), $participant->added_by);
        $this->assertFalse($participant->consents['privacy']);
    }

    public function test_driver_fiscal_code_required_for_italian_drivers()
    {
        Notification::fake();

        $race = Race::factory()->create();

        $category = Category::factory()->recycle($race->championship)->create();

        $this->travelTo($race->registration_closes_at->subHour());

        $response = $this
            ->from(route('races.registration.create', $race))
            ->post(route('races.registration.store', $race), [
                'bib' => 100,
                'category' => $category->ulid,
                ...$this->generateValidDriver(),
                ...$this->generateValidCompetitor(),
                ...$this->generateValidMechanic(),
                ...$this->generateValidVehicle(),
                ...['driver_fiscal_code' => ''],
                'consent_privacy' => true,
                'use_bonus' => 'false',
            ]);

        $this->travelBack();

        $response->assertSessionHasErrors('driver_fiscal_code');

    }

    public function test_driver_fiscal_code_required_when_nationality_is_italy()
    {
        Notification::fake();

        $race = Race::factory()->create();

        $category = Category::factory()->recycle($race->championship)->create();

        $this->travelTo($race->registration_closes_at->subHour());

        $response = $this
            ->from(route('races.registration.create', $race))
            ->post(route('races.registration.store', $race), [
                'bib' => 100,
                'category' => $category->ulid,
                ...$this->generateValidDriver(),
                ...$this->generateValidCompetitor(),
                ...$this->generateValidMechanic(),
                ...$this->generateValidVehicle(),
                ...[
                    'driver_fiscal_code' => 'A Value',
                    'driver_licence_type' => DriverLicence::FOREIGN->value,
                    'driver_nationality' => 'Italy',
                ],
                'consent_privacy' => true,
                'use_bonus' => 'false',
            ]);

        $this->travelBack();

        $response->assertSessionHasErrors('driver_fiscal_code');

    }

    public function test_driver_fiscal_code_ignored_for_foreign_drivers()
    {
        Notification::fake();

        $race = Race::factory()->create();

        $category = Category::factory()->recycle($race->championship)->create();

        $this->travelTo($race->registration_closes_at->subHour());

        $response = $this
            ->from(route('races.registration.create', $race))
            ->post(route('races.registration.store', $race), [
                'bib' => 100,
                'category' => $category->ulid,
                ...$this->generateValidDriver(),
                ...$this->generateValidCompetitor(),
                ...$this->generateValidMechanic(),
                ...$this->generateValidVehicle(),
                ...[
                    'driver_fiscal_code' => '',
                    'driver_licence_type' => DriverLicence::FOREIGN->value,
                    'driver_nationality' => 'Other',
                ],
                'consent_privacy' => true,
                'use_bonus' => 'false',
            ]);

        $this->travelBack();

        $response->assertSessionHasNoErrors();

        $participant = Participant::first();

        $this->assertInstanceOf(Participant::class, $participant);
        $this->assertEquals(100, $participant->bib);
        $this->assertEquals($category->ulid, $participant->category);
        $this->assertTrue($participant->racingCategory->is($category));
        $this->assertEquals('John', $participant->first_name);
        $this->assertEquals('Racer', $participant->last_name);
        $this->assertEquals('en', $participant->locale);

        $response->assertRedirectToSignedRoute('registration.show', [
            'registration' => $participant,
            'p' => $participant->signatureContent(),
        ]);

        $response->assertSessionHas('flash.banner', 'Race registration recorded. Please confirm it using the link sent in the email.');

        Notification::assertCount(2);

        Notification::assertSentTo($participant, function (ConfirmParticipantRegistration $notification, $channels) {
            return $notification->target === 'driver';
        });

        Notification::assertSentTo($participant, function (ConfirmParticipantRegistration $notification, $channels) {
            return $notification->target === 'competitor';
        });
    }

    public function test_participant_bib_cannot_be_changed_during_championship()
    {
        Notification::fake();

        $championship = Championship::factory()
            ->has(Race::factory()->count(2))
            ->create();

        $category = Category::factory()->recycle($championship)->create();

        $firstRace = $championship->races->first();
        $race = $championship->races->last();

        $participationToFirstRace = Participant::factory()
            ->for($firstRace)
            ->for($championship)
            ->category($category)
            ->driver([
                'first_name' => 'John',
                'last_name' => 'Racer',
                'licence_number' => 'D0001',
                'bib' => 80,
            ])
            ->create();

        $this->travelTo($race->registration_closes_at->subHour());

        $response = $this
            ->from(route('races.registration.create', $race))
            ->post(route('races.registration.store', $race), [
                'bib' => 100,
                'category' => $category->ulid,
                ...$this->generateValidDriver(),
                ...$this->generateValidCompetitor(),
                ...$this->generateValidMechanic(),
                ...$this->generateValidVehicle(),
                'consent_privacy' => true,
                'use_bonus' => 'false',
            ]);

        $this->travelBack();

        $response->assertRedirectToRoute('races.registration.create', $race);

        $response->assertSessionHasErrors([
            'bib' => 'The entered bib does not reflect what has been used so far in the championship by the same driver.',
        ]);

        $this->assertEquals(0, $race->participants()->count());

        Notification::assertNothingSent();
    }

    public function test_participant_bib_can_be_changed_during_championship_when_allowed()
    {
        Notification::fake();

        $championship = Championship::factory()
            ->has(Race::factory()->count(2))
            ->create(['registration_settings' => ['allow_different_bibs' => true]]);

        $category = Category::factory()->recycle($championship)->create();

        $firstRace = $championship->races->first();
        $race = $championship->races->last();

        $participationToFirstRace = Participant::factory()
            ->for($firstRace)
            ->for($championship)
            ->category($category)
            ->driver([
                'first_name' => 'John',
                'last_name' => 'Racer',
                'licence_number' => 'D0001',
                'bib' => 80,
            ])
            ->create();

        $this->travelTo($race->registration_closes_at->subHour());

        $response = $this
            ->from(route('races.registration.create', $race))
            ->post(route('races.registration.store', $race), [
                'bib' => 100,
                'category' => $category->ulid,
                ...$this->generateValidDriver(),
                ...$this->generateValidCompetitor(),
                ...$this->generateValidMechanic(),
                ...$this->generateValidVehicle(),
                'consent_privacy' => true,
                'use_bonus' => 'false',
            ]);

        $this->travelBack();

        $response->assertSessionDoesntHaveErrors('bib');

        $this->assertEquals(1, $race->participants()->count());
    }

    public function test_forced_bib_licence_can_register_with_different_bib_than_previous_race()
    {
        Notification::fake();

        $championship = Championship::factory()
            ->has(Race::factory()->count(2))
            ->create(['registration_settings' => [
                'shared_bib_licences' => ['497339', '498963'],
                'shared_bib' => 15,
            ]]);

        $category = Category::factory()->recycle($championship)->create();

        $firstRace = $championship->races->first();
        $race = $championship->races->last();

        // This driver already raced with a different bib earlier in the championship.
        Participant::factory()
            ->for($firstRace)
            ->for($championship)
            ->category($category)
            ->driver([
                'first_name' => 'John',
                'last_name' => 'Racer',
                'licence_number' => '497339',
                'bib' => 80,
            ])
            ->create();

        $this->travelTo($race->registration_closes_at->subHour());

        $response = $this
            ->from(route('races.registration.create', $race))
            ->post(route('races.registration.store', $race), [
                'bib' => 999,
                'category' => $category->ulid,
                ...$this->generateValidDriver(),
                'driver_licence_number' => '497339',
                ...$this->generateValidCompetitor(),
                ...$this->generateValidMechanic(),
                ...$this->generateValidVehicle(),
                'consent_privacy' => true,
                'use_bonus' => 'false',
            ]);

        $this->travelBack();

        $response->assertSessionDoesntHaveErrors('bib');

        $participant = $race->participants()->first();

        $this->assertNotNull($participant);
        $this->assertEquals(15, $participant->bib);
    }

    public function test_two_forced_bib_licences_can_both_hold_the_bib_in_different_races_of_the_same_championship()
    {
        Notification::fake();

        $championship = Championship::factory()
            ->has(Race::factory()->count(2))
            ->create(['registration_settings' => [
                'shared_bib_licences' => ['497339', '498963'],
                'shared_bib' => 15,
            ]]);

        $category = Category::factory()->recycle($championship)->create();

        $firstRace = $championship->races->first();
        $secondRace = $championship->races->last();

        $this->travelTo($firstRace->registration_closes_at->subHour());

        // First forced-bib licence claims bib 15 in the championship.
        $this
            ->post(route('races.registration.store', $firstRace), [
                'bib' => 1,
                'category' => $category->ulid,
                ...$this->generateValidDriver(),
                'driver_licence_number' => '497339',
                ...$this->generateValidCompetitor(),
                ...$this->generateValidMechanic(),
                ...$this->generateValidVehicle(),
                'consent_privacy' => true,
                'use_bonus' => 'false',
            ]);

        $this->travelBack();

        $this->assertEquals(15, $firstRace->participants()->first()->bib);

        $this->travelTo($secondRace->registration_closes_at->subHour());

        // Second forced-bib licence, a different driver, registers in another race of the same
        // championship. This must succeed even though a different driver already holds bib 15
        // elsewhere in the championship, since these two licences are intentionally exempt from
        // the cross-driver, championship-wide bib uniqueness rule.
        $response = $this
            ->from(route('races.registration.create', $secondRace))
            ->post(route('races.registration.store', $secondRace), [
                'bib' => 2,
                'category' => $category->ulid,
                ...$this->generateValidDriver(),
                'driver_licence_number' => '498963',
                'driver_email' => 'jane@racer.local',
                ...$this->generateValidCompetitor(),
                ...$this->generateValidMechanic(),
                ...$this->generateValidVehicle(),
                'consent_privacy' => true,
                'use_bonus' => 'false',
            ]);

        $this->travelBack();

        $response->assertSessionDoesntHaveErrors('bib');

        $this->assertEquals(15, $secondRace->participants()->first()->bib);
    }

    public function test_two_forced_bib_licences_can_both_hold_the_bib_in_the_same_race()
    {
        Notification::fake();

        $championship = Championship::factory()->create(['registration_settings' => [
            'shared_bib_licences' => ['497339', '498963'],
            'shared_bib' => 15,
        ]]);

        $race = Race::factory()->for($championship)->create();

        $category = Category::factory()->recycle($race->championship)->create();

        $this->travelTo($race->registration_closes_at->subHour());

        // First forced-bib licence claims bib 15 in this race.
        $this
            ->post(route('races.registration.store', $race), [
                'bib' => 1,
                'category' => $category->ulid,
                ...$this->generateValidDriver(),
                'driver_licence_number' => '497339',
                ...$this->generateValidCompetitor(),
                ...$this->generateValidMechanic(),
                ...$this->generateValidVehicle(),
                'consent_privacy' => true,
                'use_bonus' => 'false',
            ]);

        $this->assertEquals(15, $race->participants()->first()->bib);

        $response = $this
            ->from(route('races.registration.create', $race))
            ->post(route('races.registration.store', $race), [
                'bib' => 2,
                'category' => $category->ulid,
                ...$this->generateValidDriver(),
                'driver_licence_number' => '498963',
                'driver_email' => 'jane@racer.local',
                ...$this->generateValidCompetitor(),
                ...$this->generateValidMechanic(),
                ...$this->generateValidVehicle(),
                'consent_privacy' => true,
                'use_bonus' => 'false',
            ]);

        $this->travelBack();

        $response->assertSessionDoesntHaveErrors('bib');

        $this->assertEquals([15, 15], $race->participants()->pluck('bib')->all());
    }

    public function test_forced_bib_licence_can_register_when_shared_bib_is_reserved_to_other_forced_bib_licence()
    {
        Notification::fake();

        $championship = Championship::factory()->create(['registration_settings' => [
            'shared_bib_licences' => ['497339', '498963'],
            'shared_bib' => 15,
        ]]);

        $race = Race::factory()->for($championship)->create();

        $category = Category::factory()->recycle($championship)->create();

        BibReservation::factory()
            ->recycle($championship)
            ->withLicence()
            ->create([
                'bib' => 15,
                'driver' => 'John Racer',
                'driver_licence' => '497339',
                'driver_licence_hash' => hash('sha512', '497339'),
            ]);

        $this->travelTo($race->registration_closes_at->subHour());

        $response = $this
            ->from(route('races.registration.create', $race))
            ->post(route('races.registration.store', $race), [
                'bib' => 2,
                'category' => $category->ulid,
                ...$this->generateValidDriver(),
                'driver_licence_number' => '498963',
                ...$this->generateValidCompetitor(),
                ...$this->generateValidMechanic(),
                ...$this->generateValidVehicle(),
                'consent_privacy' => true,
                'use_bonus' => 'false',
            ]);

        $this->travelBack();

        $response->assertSessionDoesntHaveErrors('bib');

        $this->assertEquals(15, $race->participants()->first()->bib);
    }

    public function test_last_participant_can_self_register()
    {
        Notification::fake();

        $race = Race::factory()
            ->withTotalParticipantLimit(2)
            ->has(Participant::factory()->category(), 'participants')
            ->create();

        $category = Category::factory()->recycle($race->championship)->create();

        $this->travelTo($race->registration_closes_at->subHour());

        $response = $this
            ->from(route('races.registration.create', $race))
            ->post(route('races.registration.store', $race), [
                'bib' => 140,
                'category' => $category->ulid,
                ...$this->generateValidDriver(),
                ...$this->generateValidCompetitor(),
                ...$this->generateValidMechanic(),
                ...$this->generateValidVehicle(),
                'consent_privacy' => true,
                'use_bonus' => 'false',
            ]);

        $response->assertSessionDoesntHaveErrors();

        $this->travelBack();

        $participant = $race->participants()->where('bib', 140)->first();

        $this->assertInstanceOf(Participant::class, $participant);
        $this->assertEquals(140, $participant->bib);
        $this->assertTrue($participant->racingCategory->is($category));
        $this->assertEquals('John', $participant->first_name);
        $this->assertEquals('Racer', $participant->last_name);
        $this->assertEquals('en', $participant->locale);

        $response->assertRedirectToSignedRoute('registration.show', [
            'registration' => $participant,
            'p' => $participant->signatureContent(),
        ]);

        $response->assertSessionHasNoErrors();

        $response->assertSessionHas('flash.banner', 'Race registration recorded. Please confirm it using the link sent in the email.');

        Notification::assertCount(2);

        Notification::assertSentTo($participant, function (ConfirmParticipantRegistration $notification, $channels) {
            return $notification->target === 'driver';
        });

        Notification::assertSentTo($participant, function (ConfirmParticipantRegistration $notification, $channels) {
            return $notification->target === 'competitor';
        });
    }

    public function test_participant_cannot_register_if_limit_is_reached()
    {
        Notification::fake();

        $race = Race::factory()
            ->withTotalParticipantLimit(1)
            ->has(Participant::factory()->category(), 'participants')
            ->create();

        $category = Category::factory()->recycle($race->championship)->create();

        $this->travelTo($race->registration_closes_at->subHour());

        $response = $this
            ->from(route('races.registration.create', $race))
            ->post(route('races.registration.store', $race), [
                'bib' => 100,
                'category' => $category->ulid,
                ...$this->generateValidDriver(),
                ...$this->generateValidCompetitor(),
                ...$this->generateValidMechanic(),
                ...$this->generateValidVehicle(),
                'consent_privacy' => true,
                'use_bonus' => 'false',
            ]);

        $this->travelBack();

        $response->assertRedirectToRoute('races.registration.create', $race);

        $response->assertSessionHasErrors([
            'participants_limit' => 'We reached the maximum allowed participants to this race.',
        ]);

        $this->assertEquals(1, $race->participants()->count());

        Notification::assertNothingSent();
    }

    public function test_participant_preferred_language_saved()
    {
        Notification::fake();

        $race = Race::factory()->create();

        $category = Category::factory()->recycle($race->championship)->create();

        $this->travelTo($race->registration_closes_at->subHour());

        $response = $this
            ->withHeader('Accept-Language', 'it;q=90, en;q=10')
            ->from(route('races.registration.create', $race))
            ->post(route('races.registration.store', $race), [
                'bib' => 100,
                'category' => $category->ulid,
                ...$this->generateValidDriver(),
                ...$this->generateValidCompetitor(),
                ...$this->generateValidMechanic(),
                ...$this->generateValidVehicle(),
                'consent_privacy' => true,
                'use_bonus' => 'false',
            ]);

        $this->travelBack();

        $participant = Participant::first();

        $this->assertInstanceOf(Participant::class, $participant);
        $this->assertEquals(100, $participant->bib);
        $this->assertEquals($category->ulid, $participant->category);
        $this->assertTrue($participant->racingCategory->is($category));
        $this->assertEquals('John', $participant->first_name);
        $this->assertEquals('Racer', $participant->last_name);
        $this->assertEquals('it', $participant->locale);

        $response->assertRedirectToSignedRoute('registration.show', [
            'registration' => $participant,
            'p' => $participant->signatureContent(),
        ]);

        $response->assertSessionHasNoErrors();

        $response->assertSessionHas('flash.banner', __('Race registration recorded. Please confirm it using the link sent in the email.', [], 'it'));

        Notification::assertCount(2);

        Notification::assertSentTo($participant, function (ConfirmParticipantRegistration $notification, $channels) {
            return $notification->target === 'driver';
        });

        Notification::assertSentTo($participant, function (ConfirmParticipantRegistration $notification, $channels) {
            return $notification->target === 'competitor';
        });
    }

    public function test_participant_can_access_registration_receipt()
    {
        $race = Race::factory()->create();

        $participant = Participant::factory()->for($race)->recycle($race->championship)->category()->create();

        $response = $this
            ->get(URL::signedRoute('registration.show', ['registration' => $participant, 'p' => $participant->signatureContent()]));

        $response->assertOk();

        $response->assertViewHas('participant', $participant);
        $response->assertViewHas('race', $participant->race);
        $response->assertViewHas('championship', $participant->championship);

        $response->assertSeeTextInOrder([
            $participant->bib,
            $participant->first_name,
            $participant->last_name,
        ]);
    }

    public function test_participant_can_access_registration_receipt_when_logged_in()
    {
        $race = Race::factory()->create();

        $user = User::factory()->create();

        $participant = Participant::factory()->for($race)
            ->recycle($race->championship)
            ->category()
            ->create(['claimed_by' => $user->id]);

        $response = $this
            ->actingAs($user)
            ->get(route('registration.show', ['registration' => $participant]));

        $response->assertOk();

        $response->assertViewHas('participant', $participant);
        $response->assertViewHas('race', $participant->race);
        $response->assertViewHas('championship', $participant->championship);

        $response->assertSeeTextInOrder([
            $participant->bib,
            $participant->first_name,
            $participant->last_name,
        ]);
    }

    public function test_participant_can_access_registration_created_using_registered_user()
    {
        $race = Race::factory()->create();

        $user = User::factory()->create();

        $participant = Participant::factory()->for($race)
            ->recycle($race->championship)
            ->category()
            ->create(['added_by' => $user->id]);

        $response = $this
            ->actingAs($user)
            ->get(route('registration.show', ['registration' => $participant]));

        $response->assertOk();

        $response->assertViewHas('participant', $participant);
        $response->assertViewHas('race', $participant->race);
        $response->assertViewHas('championship', $participant->championship);

        $response->assertSeeTextInOrder([
            $participant->bib,
            $participant->first_name,
            $participant->last_name,
        ]);
    }

    public function test_participant_cannot_access_registration_receipt_when_logged_in_and_registration_is_not_claimed()
    {
        $race = Race::factory()->create();

        $user = User::factory()->create();

        $participant = Participant::factory()->for($race)->recycle($race->championship)->category()->create();

        $response = $this
            ->actingAs($user)
            ->get(route('registration.show', ['registration' => $participant]));

        $response->assertForbidden();
    }

    public function test_participant_cannot_access_registration_created_by_others()
    {
        $race = Race::factory()->create();

        $user1 = User::factory()->create();

        $user2 = User::factory()->create();

        $participant = Participant::factory()->for($race)
            ->recycle($race->championship)
            ->category()
            ->create(['added_by' => $user2->id]);

        $response = $this
            ->actingAs($user1)
            ->get(route('registration.show', ['registration' => $participant]));

        $response->assertForbidden();
    }

    public function test_bank_details_loaded_from_environment()
    {
        config([
            'races.organizer.bank' => 'Config Bank',
            'races.organizer.bank_account' => 'C12',
            'races.organizer.bank_holder' => 'Config Holder',
        ]);

        $race = Race::factory()->create(['event_start_at' => now()->addDays(10)]);

        $participant = Participant::factory()->for($race)->recycle($race->championship)->category()->create();

        $response = $this
            ->get(URL::signedRoute('registration.show', ['registration' => $participant, 'p' => $participant->signatureContent()]));

        $response->assertOk();

        $response->assertViewHas('championship', $race->championship);

        $response->assertSeeText('Bank transfer (until');

        $response->assertSeeTextInOrder([
            'Config Holder',
            'Config Bank',
            'C12',
        ]);
    }

    public function test_bank_transfer_not_possible_before_three_days()
    {
        config([
            'races.organizer.bank' => 'Config Bank',
            'races.organizer.bank_account' => 'C12',
            'races.organizer.bank_holder' => 'Config Holder',
        ]);

        $race = Race::factory()->create(['event_start_at' => now()->addDays(2)]);

        $participant = Participant::factory()->for($race)->recycle($race->championship)->category()->create();

        $response = $this
            ->get(URL::signedRoute('registration.show', ['registration' => $participant, 'p' => $participant->signatureContent()]));

        $response->assertOk();

        $response->assertViewHas('championship', $race->championship);

        $response->assertSeeText('Payment is only accepted by credit card or cash at the race track');

        $response->assertDontSeeText('Config Holder');
    }

    public function test_championship_bank_details_present_on_registration_receipt()
    {
        $championship = Championship::factory()
            ->withBankAccount()
            ->create();

        $race = Race::factory()->recycle($championship)->create(['event_start_at' => now()->addDays(10)]);

        $participant = Participant::factory()->for($race)->recycle($championship)->category()->create();

        $response = $this
            ->get(URL::signedRoute('registration.show', ['registration' => $participant, 'p' => $participant->signatureContent()]));

        $response->assertOk();

        $response->assertViewHas('championship', $championship);

        $response->assertSeeText('Bank transfer (until');

        $response->assertSeeText($participant->id.' '.$participant->full_name.' iscrizione gara');

        $response->assertSeeTextInOrder([
            'Test Holder',
            'Test Bank',
            '123456789',
        ]);
    }

    public function test_participant_cannot_access_registration_receipt_with_invalid_signature()
    {

        $race = Race::factory()->create();

        $participant = Participant::factory()->for($race)->create();

        $response = $this
            ->get(route('registration.show', $participant));

        $response->assertForbidden();

        $response->assertViewIs('errors.participant-link-invalid');
    }

    public function test_registration_form_not_prepopulated_for_guest()
    {
        config(['races.registration.form' => 'complete']);

        $race = Race::factory()->create();

        $this->travelTo($race->registration_closes_at->subHour());

        $response = $this->get(route('races.registration.create', $race));

        $this->travelBack();

        $response->assertOk();

        $response->assertViewHas('participant', null);
    }
}
