<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire;

use App\Livewire\ParticipantSelector;
use App\Models\Championship;
use App\Models\Participant;
use App\Models\Race;
use App\Models\User;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Plannr\Laravel\FastRefreshDatabase\Traits\FastRefreshDatabase;
use Tests\TestCase;

class ParticipantSelectorTest extends TestCase
{
    use FastRefreshDatabase;

    private const PREVIOUS_CHAMPIONSHIPS_NOTICE = 'No match in this championship. Results from previous championships:';

    /**
     * @return array<string, array{?string, bool}>
     */
    public static function previousChampionshipEnds(): array
    {
        return [
            'closed exactly six months before' => ['2025-07-01', true],
            'closed more than six months before' => ['2025-06-30', false],
            'overlapping with the current one' => ['2026-01-31', true],
            'without an end date' => [null, false],
        ];
    }

    public function test_shows_only_current_championship_when_it_has_matches(): void
    {
        $race = $this->createRace();
        $current = $this->createDriver($race->championship, 'D0001');
        $this->createDriver($this->createChampionship('2025-01-01', '2025-11-30'), 'D0002');

        $this->search($race, 'Rossi')
            ->assertSet('participants', fn ($participants) => $participants->modelKeys() === [$current->getKey()])
            ->assertDontSee(self::PREVIOUS_CHAMPIONSHIPS_NOTICE);
    }

    public function test_falls_back_to_latest_participation_of_each_driver_in_previous_championships(): void
    {
        $race = $this->createRace();
        $this->createDriver($this->createChampionship('2025-02-01', '2025-10-31'), 'D0001');
        $previous = $this->createChampionship('2025-01-01', '2025-11-30');
        $latest = $this->createDriver($previous, 'D0001');
        $otherDriver = $this->createDriver($previous, 'D0002');

        $this->search($race, 'Rossi')
            ->assertSet('participants', fn ($participants) => $participants->modelKeys() === [$otherDriver->getKey(), $latest->getKey()])
            ->assertSee(self::PREVIOUS_CHAMPIONSHIPS_NOTICE)
            ->assertSee($previous->title)
            ->assertSee(route('races.participants.create', ['race' => $race->uuid, 'from' => (string) $latest->uuid]));
    }

    public function test_does_not_show_participants_of_concurrent_or_later_championships(): void
    {
        $race = $this->createRace();
        $this->createDriver($this->createChampionship('2026-01-01', '2026-11-30'), 'D0001');
        $this->createDriver($this->createChampionship('2027-01-01', '2027-11-30'), 'D0002');

        $this->search($race, 'Rossi')
            ->assertSet('participants', fn ($participants) => $participants->isEmpty())
            ->assertSee('No participant matching your search')
            ->assertDontSee(self::PREVIOUS_CHAMPIONSHIPS_NOTICE);
    }

    #[DataProvider('previousChampionshipEnds')]
    public function test_searches_only_recently_closed_previous_championships(?string $endAt, bool $isSearched): void
    {
        $race = $this->createRace();
        $this->createDriver($this->createChampionship('2025-01-01', $endAt), 'D0001');

        $this->search($race, 'Rossi')
            ->assertSet('participants', fn ($participants) => $participants->isNotEmpty() === $isSearched);
    }

    public function test_does_not_suggest_previous_participation_of_driver_already_in_the_race(): void
    {
        $race = $this->createRace();
        $this->createDriver($race->championship, 'D0001', $race);
        $this->createDriver($this->createChampionship('2025-01-01', '2025-11-30'), 'D0001');

        $this->search($race, 'Rossi')
            ->assertSet('participants', fn ($participants) => $participants->isEmpty());
    }

    private function search(Race $race, string $terms): Testable
    {
        return Livewire::actingAs(User::factory()->racemanager()->create())
            ->test(ParticipantSelector::class, ['race' => $race])
            ->set('search', $terms);
    }

    private function createChampionship(string $startAt, ?string $endAt): Championship
    {
        return Championship::factory()->create(['start_at' => $startAt, 'end_at' => $endAt]);
    }

    private function createRace(): Race
    {
        return Race::factory()->for($this->createChampionship('2026-01-01', '2026-11-30'))->create();
    }

    private function createDriver(Championship $championship, string $licence, ?Race $race = null): Participant
    {
        return Participant::factory()
            ->driver(['first_name' => 'Mario', 'last_name' => 'Rossi', 'licence_number' => $licence])
            ->for($championship)
            ->for($race ?? Race::factory()->for($championship)->create())
            ->create();
    }
}
