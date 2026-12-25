<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Championship;
use App\Models\Participant;
use App\Models\Race;
use App\Models\User;
use App\Support\ParticipationStatistics;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\TestWith;
use Plannr\Laravel\FastRefreshDatabase\Traits\FastRefreshDatabase;
use Tests\TestCase;

class ParticipationStatisticsTest extends TestCase
{
    use FastRefreshDatabase;

    public function test_only_confirmed_participants_of_races_already_held_are_counted(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00'));
        $championship = Championship::factory()->create();

        $held = $this->raceOn($championship, '2026-05-10');
        $this->confirmedParticipants($held, 2);
        $this->confirmedParticipants($held, 1, ['wildcard' => true]);
        Participant::factory()->create(['race_id' => $held->getKey(), 'championship_id' => $championship->getKey()]);

        $cancelled = $this->raceOn($championship, '2026-05-24', attributes: ['canceled_at' => CarbonImmutable::parse('2026-05-20')]);
        $this->confirmedParticipants($cancelled, 4);

        $future = $this->raceOn($championship, '2026-07-05');
        $this->confirmedParticipants($future, 5);

        $otherRace = $this->raceOn($championship, '2026-06-07');
        $this->confirmedParticipants($otherRace, 1);

        $statistics = ParticipationStatistics::forYear(2026);

        $this->assertSame(4, $statistics->participations());
        $this->assertSame(2, $statistics->racesCount());
        $this->assertSame(2.0, $statistics->averagePerRace());
    }

    public function test_races_of_the_same_track_and_day_form_a_race_day_across_championships(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00:00'));
        $kartsport = Championship::factory()->create(['title' => 'Kartsport']);
        $fourStroke = Championship::factory()->create(['title' => '4 Tempi']);

        $kartsportRace = $this->raceOn($kartsport, '2026-11-22');
        $fourStrokeRace = $this->raceOn($fourStroke, '2026-11-22');
        $this->confirmedParticipants($kartsportRace, 3, ['driver_licence' => hash('sha512', 'L-1')]);
        $this->confirmedParticipants($fourStrokeRace, 2, ['driver_licence' => hash('sha512', 'L-1')]);

        $this->confirmedParticipants($this->raceOn($kartsport, '2026-11-08'), 4);
        $this->confirmedParticipants($this->raceOn($fourStroke, '2026-11-22', 'Cremona'), 5);

        $statistics = ParticipationStatistics::forYear(2026);
        $raceDays = $statistics->raceDays()->keyBy(fn ($raceDay): string => $raceDay->date->toDateString().' '.$raceDay->track);

        $this->assertEqualsCanonicalizing(['2026-11-08 Franciacorta', '2026-11-22 Franciacorta', '2026-11-22 Cremona'], $raceDays->keys()->all());
        $this->assertSame(5, $raceDays['2026-11-22 Franciacorta']->participations());
        $this->assertEqualsCanonicalizing([$kartsportRace->getKey(), $fourStrokeRace->getKey()], $raceDays['2026-11-22 Franciacorta']->races->modelKeys());
        $this->assertSame(14 / 3, $statistics->averagePerRaceDay());
    }

    public function test_the_statistics_page_restores_the_selected_races_of_the_year(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00:00'));
        $championship = Championship::factory()->create(['title' => 'Kartsport']);

        $first = $this->raceOn($championship, '2026-03-08');
        $second = $this->raceOn($championship, '2026-04-05');
        $unselected = $this->raceOn($championship, '2026-05-09');
        $lastYear = $this->raceOn($championship, '2025-10-12');
        $this->confirmedParticipants($first, 3);
        $this->confirmedParticipants($second, 6);
        $this->confirmedParticipants($unselected, 7);
        $this->confirmedParticipants($lastYear, 11);

        $response = $this->actingAs(User::factory()->organizer()->create())
            ->get(route('statistics.index', ['year' => 2026, 'races' => [(string) $first->uuid, (string) $second->uuid, (string) $lastYear->uuid]]));

        $response->assertOk();
        $this->assertSame(16, $response->viewData('statistics')->participations());
        $this->assertSame([(string) $first->uuid, (string) $second->uuid], $response->viewData('selected'));
        $response->assertSee('value="'.$first->uuid.'"', false);
        $response->assertDontSee('value="'.$lastYear->uuid.'"', false);
    }

    #[TestWith(['admin', true])]
    #[TestWith(['organizer', true])]
    #[TestWith(['racemanager', false])]
    #[TestWith(['tireagent', false])]
    #[TestWith(['timekeeper', false])]
    #[TestWith(['driver', false])]
    public function test_only_admins_and_organizers_view_statistics(string $role, bool $allowed): void
    {
        $this->assertSame($allowed, Gate::forUser(User::factory()->create(['role' => $role]))->allows('statistics:view'));
    }

    public function test_the_statistics_page_refuses_users_without_permission(): void
    {
        $this->actingAs(User::factory()->racemanager()->create())
            ->get(route('statistics.index'))
            ->assertForbidden();
    }

    private function raceOn(Championship $championship, string $date, string $track = 'Franciacorta', array $attributes = []): Race
    {
        $start = CarbonImmutable::parse($date.' 08:00:00', config('races.timezone'));

        return Race::factory()->for($championship)->create([
            'event_start_at' => $start,
            'event_end_at' => $start->addHours(10),
            'track' => $track,
            ...$attributes,
        ]);
    }

    private function confirmedParticipants(Race $race, int $count, array $attributes = []): void
    {
        Participant::factory()->count($count)->confirmed()->create([
            'race_id' => $race->getKey(),
            'championship_id' => $race->championship_id,
            ...$attributes,
        ]);
    }
}
