<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ItalianRegion;
use App\Models\Championship;
use App\Models\Race;
use App\Models\RaceType;
use App\Models\RegistrationForm;
use App\Models\User;
use Carbon\Carbon;
use Plannr\Laravel\FastRefreshDatabase\Traits\FastRefreshDatabase;
use Tests\TestCase;

class RaceTest extends TestCase
{
    use FastRefreshDatabase;

    public function test_new_race_can_be_created()
    {
        $user = User::factory()->organizer()->create();

        $championship = Championship::factory()->create();

        $this->travelTo(Carbon::parse('2023-03-04'));

        $response = $this
            ->actingAs($user)
            ->from(route('championships.races.create', $championship))
            ->post(route('championships.races.store', $championship), [
                'start' => '2023-03-05',
                'end' => '2023-03-05',
                'track' => 'Franciacorta',
                'title' => 'First Race',
                'description' => 'a little description',
            ]);

        $this->travelBack();

        $response->assertRedirectToRoute('championships.show', ['championship' => $championship]);

        $response->assertSessionHasNoErrors();

        $response->assertSessionHas('flash.banner', 'First Race created.');

        $race = Race::first();

        $this->assertInstanceOf(Race::class, $race);
        $this->assertEquals('First Race', $race->title);
        $this->assertEquals('a little description', $race->description);
        $this->assertEquals('Franciacorta', $race->track);
        $this->assertTrue($race->championship->is($championship));
        $this->assertEquals(RaceType::LOCAL, $race->type);
        $this->assertEquals(Carbon::parse('2023-03-05 09:00:00', config('races.timezone'))->setTimezone(config('app.timezone'))->toDateTimeString(), $race->event_start_at->toDateTimeString());
        $this->assertEquals(Carbon::parse('2023-03-05 18:00:00', config('races.timezone'))->setTimezone(config('app.timezone'))->toDateTimeString(), $race->event_end_at->toDateTimeString());
        $this->assertEquals(Carbon::parse('2023-02-26 09:00:00', config('races.timezone'))->setTimezone(config('app.timezone'))->toDateTimeString(), $race->registration_opens_at->toDateTimeString());
        $this->assertEquals(Carbon::parse('2023-03-05 08:00:00', config('races.timezone'))->setTimezone(config('app.timezone'))->toDateTimeString(), $race->registration_closes_at->toDateTimeString());
    }

    public function test_new_race_can_be_created_with_custom_registration_period()
    {
        $user = User::factory()->organizer()->create();

        $championship = Championship::factory()->create();

        $this->travelTo(Carbon::parse('2023-03-04'));

        $response = $this
            ->actingAs($user)
            ->from(route('championships.races.create', $championship))
            ->post(route('championships.races.store', $championship), [
                'start' => '2023-03-05',
                'end' => '2023-03-05',
                'track' => 'Franciacorta',
                'title' => 'First Race',
                'description' => 'a little description',
                'registration_opens_at' => '2023-02-20 08:00:00',
                'registration_closes_at' => '2023-03-04 19:00:00',
            ]);

        $this->travelBack();

        $response->assertRedirectToRoute('championships.show', ['championship' => $championship]);

        $response->assertSessionHasNoErrors();

        $response->assertSessionHas('flash.banner', 'First Race created.');

        $race = Race::first();

        $this->assertInstanceOf(Race::class, $race);
        $this->assertEquals('First Race', $race->title);
        $this->assertEquals('a little description', $race->description);
        $this->assertEquals('Franciacorta', $race->track);
        $this->assertTrue($race->championship->is($championship));
        $this->assertEquals(RaceType::LOCAL, $race->type);
        $this->assertEquals(Carbon::parse('2023-03-05 09:00:00', config('races.timezone'))->setTimezone(config('app.timezone'))->toDateTimeString(), $race->event_start_at->toDateTimeString());
        $this->assertEquals(Carbon::parse('2023-03-05 18:00:00', config('races.timezone'))->setTimezone(config('app.timezone'))->toDateTimeString(), $race->event_end_at->toDateTimeString());
        $this->assertEquals(Carbon::parse('2023-02-20 08:00:00', config('races.timezone'))->setTimezone(config('app.timezone'))->toDateTimeString(), $race->registration_opens_at->toDateTimeString());
        $this->assertEquals(Carbon::parse('2023-03-04 19:00:00', config('races.timezone'))->setTimezone(config('app.timezone'))->toDateTimeString(), $race->registration_closes_at->toDateTimeString());
    }

    public function test_new_race_with_participant_limit_can_be_created()
    {
        $user = User::factory()->organizer()->create();

        $championship = Championship::factory()->create();

        $this->travelTo(Carbon::parse('2023-03-04'));

        $response = $this
            ->actingAs($user)
            ->from(route('championships.races.create', $championship))
            ->post(route('championships.races.store', $championship), [
                'start' => '2023-03-05',
                'end' => '2023-03-05',
                'track' => 'Franciacorta',
                'title' => 'First Race',
                'description' => 'a little description',
                'participants_total_limit' => 10,
            ]);

        $this->travelBack();

        $response->assertSessionHasNoErrors();

        $race = Race::first();

        $this->assertInstanceOf(Race::class, $race);
        $this->assertTrue($race->hasTotalParticipantLimit());
        $this->assertEquals(10, $race->getTotalParticipantLimit());
    }

    public function test_new_race_with_specific_type_can_be_created()
    {
        $user = User::factory()->organizer()->create();

        $championship = Championship::factory()->create();

        $this->travelTo(Carbon::parse('2023-03-04'));

        $response = $this
            ->actingAs($user)
            ->from(route('championships.races.create', $championship))
            ->post(route('championships.races.store', $championship), [
                'start' => '2023-03-05',
                'end' => '2023-03-05',
                'track' => 'Franciacorta',
                'title' => 'First Race',
                'description' => 'a little description',
                'race_type' => RaceType::NATIONAL->value,
            ]);

        $this->travelBack();

        $response->assertSessionHasNoErrors();

        $race = Race::first();

        $this->assertInstanceOf(Race::class, $race);
        $this->assertEquals(RaceType::NATIONAL, $race->type);
    }

    public function test_race_can_be_updated()
    {
        $user = User::factory()->organizer()->create();

        $existingRace = Race::factory()->create();

        $this->travelTo(Carbon::parse('2023-03-04'));

        $response = $this
            ->actingAs($user)
            ->from(route('races.edit', $existingRace))
            ->put(route('races.update', $existingRace), [
                'start' => '2023-03-05',
                'end' => '2023-03-05',
                'track' => 'Franciacorta',
                'title' => 'First Updated Race',
                'description' => 'a little description',
                'participants_total_limit' => 10,
                'race_type' => RaceType::INTERNATIONAL->value,
            ]);

        $this->travelBack();

        $response->assertRedirectToRoute('races.show', $existingRace);

        $response->assertSessionHasNoErrors();

        $response->assertSessionHas('flash.banner', 'First Updated Race saved.');

        $race = Race::first();

        $this->assertInstanceOf(Race::class, $race);
        $this->assertEquals('First Updated Race', $race->title);
        $this->assertEquals('a little description', $race->description);
        $this->assertEquals('Franciacorta', $race->track);
        $this->assertTrue($race->championship->is($existingRace->championship));
        $this->assertEquals(Carbon::parse('2023-03-05 09:00:00', config('races.timezone'))->setTimezone(config('app.timezone'))->toDateTimeString(), $race->event_start_at->toDateTimeString());
        $this->assertEquals(Carbon::parse('2023-03-05 18:00:00', config('races.timezone'))->setTimezone(config('app.timezone'))->toDateTimeString(), $race->event_end_at->toDateTimeString());
        $this->assertEquals(Carbon::parse('2023-02-26 09:00:00', config('races.timezone'))->setTimezone(config('app.timezone'))->toDateTimeString(), $race->registration_opens_at->toDateTimeString());
        $this->assertEquals(Carbon::parse('2023-03-05 08:00:00', config('races.timezone'))->setTimezone(config('app.timezone'))->toDateTimeString(), $race->registration_closes_at->toDateTimeString());
        $this->assertTrue($race->hasTotalParticipantLimit());
        $this->assertEquals(10, $race->getTotalParticipantLimit());
        $this->assertEquals(RaceType::INTERNATIONAL, $race->type);
    }

    public function test_race_point_multiplier_can_be_updated()
    {
        $user = User::factory()->organizer()->create();

        $existingRace = Race::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from(route('races.edit', $existingRace))
            ->put(route('races.scoring.update', $existingRace), [
                'point_multiplier' => 1.5,
            ]);

        $response->assertRedirectToRoute('races.edit', $existingRace);

        $response->assertSessionHasNoErrors();

        $race = Race::first();

        $this->assertInstanceOf(Race::class, $race);
        $this->assertEquals(1.5, $race->point_multiplier);
    }

    public function test_race_point_multiplier_can_be_cleared()
    {
        $user = User::factory()->organizer()->create();

        $existingRace = Race::factory()->create([
            'point_multiplier' => 2.0,
        ]);

        $response = $this
            ->actingAs($user)
            ->from(route('races.edit', $existingRace))
            ->put(route('races.scoring.update', $existingRace), [
                'point_multiplier' => null,
            ]);

        $response->assertSessionHasNoErrors();

        $race = Race::first();

        $this->assertNull($race->point_multiplier);
    }

    public function test_race_can_be_updated_with_custom_registration_openings()
    {
        $user = User::factory()->organizer()->create();

        $existingRace = Race::factory()->create();

        $this->travelTo(Carbon::parse('2023-03-04'));

        $response = $this
            ->actingAs($user)
            ->from(route('races.edit', $existingRace))
            ->put(route('races.update', $existingRace), [
                'start' => '2023-03-05',
                'end' => '2023-03-05',
                'track' => 'Franciacorta',
                'title' => 'First Updated Race',
                'description' => 'a little description',
                'participants_total_limit' => 10,
                'race_type' => RaceType::INTERNATIONAL->value,
                'registration_opens_at' => '2023-02-20 08:00:00',
                'registration_closes_at' => '2023-03-04 19:00:00',
            ]);

        $this->travelBack();

        $response->assertRedirectToRoute('races.show', $existingRace);

        $response->assertSessionHasNoErrors();

        $response->assertSessionHas('flash.banner', 'First Updated Race saved.');

        $race = Race::first();

        $this->assertInstanceOf(Race::class, $race);
        $this->assertEquals('First Updated Race', $race->title);
        $this->assertEquals('a little description', $race->description);
        $this->assertEquals('Franciacorta', $race->track);
        $this->assertTrue($race->championship->is($existingRace->championship));
        $this->assertEquals(Carbon::parse('2023-03-05 09:00:00', config('races.timezone'))->setTimezone(config('app.timezone'))->toDateTimeString(), $race->event_start_at->toDateTimeString());
        $this->assertEquals(Carbon::parse('2023-03-05 18:00:00', config('races.timezone'))->setTimezone(config('app.timezone'))->toDateTimeString(), $race->event_end_at->toDateTimeString());
        $this->assertEquals(Carbon::parse('2023-02-20 08:00:00', config('races.timezone'))->setTimezone(config('app.timezone'))->toDateTimeString(), $race->registration_opens_at->toDateTimeString());
        $this->assertEquals(Carbon::parse('2023-03-04 19:00:00', config('races.timezone'))->setTimezone(config('app.timezone'))->toDateTimeString(), $race->registration_closes_at->toDateTimeString());
        $this->assertTrue($race->hasTotalParticipantLimit());
        $this->assertEquals(10, $race->getTotalParticipantLimit());
        $this->assertEquals(RaceType::INTERNATIONAL, $race->type);
    }

    public function test_race_rain_flag_can_be_set(): void
    {
        $user = User::factory()->organizer()->create();

        $existingRace = Race::factory()->create();

        $this->assertNull($existingRace->rain);

        $response = $this
            ->actingAs($user)
            ->from(route('races.edit', $existingRace))
            ->put(route('races.scoring.update', $existingRace), [
                'rain' => '1',
            ]);

        $response->assertRedirectToRoute('races.edit', $existingRace);

        $response->assertSessionHasNoErrors();

        $race = $existingRace->fresh();

        $this->assertTrue($race->rain);
    }

    public function test_race_rain_flag_can_be_unset(): void
    {
        $user = User::factory()->organizer()->create();

        $existingRace = Race::factory()->create([
            'rain' => true,
        ]);

        $response = $this
            ->actingAs($user)
            ->from(route('races.edit', $existingRace))
            ->put(route('races.scoring.update', $existingRace), [
                'point_multiplier' => null,
            ]);

        $response->assertSessionHasNoErrors();

        $race = $existingRace->fresh();

        $this->assertFalse($race->rain);
    }

    public function test_race_title_is_unique_only_within_its_championship(): void
    {
        $user = User::factory()->organizer()->create();
        $championship = Championship::factory()->create();
        Race::factory()->create(['title' => 'Round 1']);
        $sameChampionship = Race::factory()->recycle($championship)->create(['title' => 'Round 2']);

        $this->travelTo(Carbon::parse('2023-03-04'));

        $race = [
            'start' => '2023-03-05',
            'end' => '2023-03-05',
            'track' => 'Franciacorta',
            'description' => null,
        ];

        $this->actingAs($user)
            ->post(route('championships.races.store', $championship), [...$race, 'title' => 'Round 1'])
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->from(route('championships.races.create', $championship))
            ->post(route('championships.races.store', $championship), [...$race, 'title' => 'Round 2'])
            ->assertSessionHasErrors('title');

        $this->actingAs($user)
            ->from(route('races.edit', $sameChampionship))
            ->put(route('races.update', $sameChampionship), [...$race, 'title' => 'Round 1'])
            ->assertSessionHasErrors('title');

        $this->actingAs($user)
            ->put(route('races.update', $sameChampionship), [...$race, 'title' => 'Round 2'])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, $championship->races()->count());
        $this->assertSame(2, Race::query()->where('title', 'Round 1')->count());
    }

    public function test_new_race_keeps_every_setting_of_the_form(): void
    {
        $user = User::factory()->organizer()->create();
        $championship = Championship::factory()->create(['entitlements_enabled' => true]);

        $this->travelTo(Carbon::parse('2023-03-04'));

        $this->actingAs($user)
            ->post(route('championships.races.store', $championship), [
                'start' => '2023-03-05',
                'track' => 'Franciacorta',
                'title' => 'National Round',
                'race_type' => RaceType::NATIONAL->value,
                'zone_regions' => [ItalianRegion::LOMBARDIA->value, ItalianRegion::PIEMONTE->value],
                'registration_form' => RegistrationForm::cases()[0]->value,
                'entitlements_enabled' => 'false',
            ])
            ->assertSessionHasNoErrors();

        $race = $championship->races()->sole();

        $this->assertEquals([ItalianRegion::LOMBARDIA->value, ItalianRegion::PIEMONTE->value], $race->zone_regions->all());
        $this->assertSame(RegistrationForm::cases()[0], $race->registration_form);
        $this->assertFalse($race->entitlements_enabled);
    }

    public function test_new_race_without_these_settings_follows_the_championship(): void
    {
        $user = User::factory()->organizer()->create();
        $championship = Championship::factory()->create();

        $this->travelTo(Carbon::parse('2023-03-04'));

        $this->actingAs($user)
            ->post(route('championships.races.store', $championship), [
                'start' => '2023-03-05',
                'track' => 'Franciacorta',
                'title' => 'Round',
            ])
            ->assertSessionHasNoErrors();

        $race = $championship->races()->sole();

        $this->assertNull($race->zone_regions);
        $this->assertNull($race->registration_form);
        $this->assertNull($race->bonus_enabled);
        $this->assertNull($race->entitlements_enabled);
    }

    public function test_new_race_refuses_invalid_settings(): void
    {
        $user = User::factory()->organizer()->create();
        $championship = Championship::factory()->create();

        $this->travelTo(Carbon::parse('2023-03-04'));

        $this->actingAs($user)
            ->from(route('championships.races.create', $championship))
            ->post(route('championships.races.store', $championship), [
                'start' => '2023-03-05',
                'track' => 'Franciacorta',
                'title' => 'Round',
                'zone_regions' => ['atlantis'],
                'registration_form' => 'unknown',
                'bonus_enabled' => 'maybe',
                'entitlements_enabled' => 'true',
            ])
            ->assertSessionHasErrors(['zone_regions.0', 'registration_form', 'bonus_enabled', 'entitlements_enabled']);

        $this->assertSame(0, $championship->races()->count());
    }

    public function test_new_race_can_start_today_but_not_earlier(): void
    {
        $user = User::factory()->organizer()->create();
        $championship = Championship::factory()->create();

        $this->travelTo(Carbon::parse('2023-03-05 10:00:00', config('races.timezone')));

        $this->actingAs($user)
            ->from(route('championships.races.create', $championship))
            ->post(route('championships.races.store', $championship), ['start' => '2023-03-04', 'track' => 'Franciacorta', 'title' => 'Yesterday'])
            ->assertSessionHasErrors('start');

        $this->actingAs($user)
            ->post(route('championships.races.store', $championship), ['start' => '2023-03-05', 'track' => 'Franciacorta', 'title' => 'Today'])
            ->assertSessionHasNoErrors();

        $this->assertSame(['Today'], $championship->races()->pluck('title')->all());
    }

    public function test_a_race_that_already_started_keeps_its_dates_when_edited(): void
    {
        $user = User::factory()->organizer()->create();

        $race = Race::factory()->create([
            'event_start_at' => Carbon::parse('2023-03-04 09:00:00', config('races.timezone')),
            'event_end_at' => Carbon::parse('2023-03-05 18:00:00', config('races.timezone')),
        ]);

        $this->travelTo(Carbon::parse('2023-03-05 10:00:00', config('races.timezone')));

        $this->actingAs($user)
            ->put(route('races.update', $race), ['start' => '2023-03-04', 'end' => '2023-03-05', 'track' => 'Franciacorta', 'title' => 'Renamed'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Renamed', $race->fresh()->title);

        $this->actingAs($user)
            ->from(route('races.edit', $race))
            ->put(route('races.update', $race), ['start' => '2023-03-03', 'end' => '2023-03-05', 'track' => 'Franciacorta', 'title' => 'Renamed'])
            ->assertSessionHasErrors('start');
    }

    public function test_a_race_can_only_turn_the_bonus_off(): void
    {
        $user = User::factory()->organizer()->create();
        $championship = Championship::factory()->create();

        $this->travelTo(Carbon::parse('2023-03-04'));

        $this->actingAs($user)
            ->from(route('championships.races.create', $championship))
            ->post(route('championships.races.store', $championship), ['start' => '2023-03-05', 'track' => 'Franciacorta', 'title' => 'Round', 'bonus_enabled' => 'true'])
            ->assertSessionHasErrors('bonus_enabled');

        $this->assertSame(0, $championship->races()->count());
    }

    public function test_the_bonus_is_asked_only_when_the_championship_uses_bonuses(): void
    {
        $user = User::factory()->organizer()->create();

        $this->actingAs($user)
            ->get(route('championships.races.create', Championship::factory()->create()))
            ->assertOk()
            ->assertSee(__('Whether bonuses reduce the race fee of this race.'));

        $this->actingAs($user)
            ->get(route('championships.races.create', Championship::factory()->create(['bonus_enabled' => false])))
            ->assertOk()
            ->assertDontSee(__('Whether bonuses reduce the race fee of this race.'));

        $this->actingAs($user)
            ->get(route('championships.races.create', Championship::factory()->create(['entitlements_enabled' => true])))
            ->assertOk()
            ->assertDontSee(__('Whether bonuses reduce the race fee of this race.'));
    }

    public function test_a_race_can_turn_the_bonus_off(): void
    {
        $user = User::factory()->organizer()->create();
        $championship = Championship::factory()->create();

        $this->travelTo(Carbon::parse('2023-03-04'));

        $this->actingAs($user)
            ->post(route('championships.races.store', $championship), ['start' => '2023-03-05', 'track' => 'Franciacorta', 'title' => 'Round', 'bonus_enabled' => 'false'])
            ->assertSessionHasNoErrors();

        $this->assertFalse($championship->races()->sole()->bonus_enabled);
    }

    public function test_a_race_cannot_opt_out_of_a_discount_the_championship_does_not_use(): void
    {
        $user = User::factory()->organizer()->create();
        $withPromoCodes = Championship::factory()->create(['entitlements_enabled' => true]);
        $withoutBonuses = Championship::factory()->create(['bonus_enabled' => false]);

        $this->travelTo(Carbon::parse('2023-03-04'));

        $race = ['start' => '2023-03-05', 'track' => 'Franciacorta', 'title' => 'Round', 'bonus_enabled' => 'false', 'entitlements_enabled' => 'false'];

        $this->actingAs($user)
            ->from(route('championships.races.create', $withPromoCodes))
            ->post(route('championships.races.store', $withPromoCodes), $race)
            ->assertSessionHasErrors('bonus_enabled')
            ->assertSessionDoesntHaveErrors('entitlements_enabled');

        $this->actingAs($user)
            ->from(route('championships.races.create', $withoutBonuses))
            ->post(route('championships.races.store', $withoutBonuses), $race)
            ->assertSessionHasErrors(['bonus_enabled', 'entitlements_enabled']);

        $this->assertSame(0, Race::count());
    }
}
