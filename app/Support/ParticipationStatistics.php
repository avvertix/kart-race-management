<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Race;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * How many Drivers took part in a set of Races. A Participation is a confirmed Participant, Wildcards included; only
 * Races that have started and are not cancelled are counted.
 */
final readonly class ParticipationStatistics
{
    /**
     * @param  Collection<int, Race>  $races  Each with its `participations` count
     */
    private function __construct(
        public Collection $races,
    ) {}

    /**
     * The Races of every championship that started in the given year, in the races timezone.
     */
    public static function forYear(int $year): self
    {
        $start = CarbonImmutable::create($year, 1, 1, 0, 0, 0, config('races.timezone', 'UTC'));

        return new self(self::countedRaces()
            ->where('event_start_at', '>=', $start)
            ->where('event_start_at', '<', $start->addYear())
            ->with('championship')
            ->get());
    }

    /**
     * The years with at least one Race, most recent first.
     *
     * @return list<int>
     */
    public static function years(): array
    {
        return array_values(Race::query()
            ->whereNull('canceled_at')
            ->pluck('event_start_at')
            ->map(fn (CarbonImmutable $start): int => $start->setTimezone(config('races.timezone', 'UTC'))->year)
            ->unique()
            ->sortDesc()
            ->all());
    }

    /**
     * Only the given Races, by uuid; the others are left out.
     *
     * @param  array<int, string>  $uuids
     */
    public function only(array $uuids): self
    {
        return new self($this->races->whereIn('uuid', $uuids)->values());
    }

    public function participations(): int
    {
        return (int) $this->races->sum('participations');
    }

    public function racesCount(): int
    {
        return $this->races->count();
    }

    public function averagePerRace(): float
    {
        return $this->races->isEmpty() ? 0.0 : $this->participations() / $this->racesCount();
    }

    /**
     * The Races grouped by track and the day they start, in the races timezone.
     *
     * @return Collection<int, RaceDay>
     */
    public function raceDays(): Collection
    {
        $timezone = config('races.timezone', 'UTC');

        return $this->races
            ->groupBy(fn (Race $race): string => $race->event_start_at->setTimezone($timezone)->toDateString().'|'.$race->track)
            ->map(fn (Collection $races): RaceDay => new RaceDay(
                date: $races->first()->event_start_at->setTimezone($timezone)->startOfDay(),
                track: (string) $races->first()->track,
                races: $races->values(),
            ))
            ->values();
    }

    public function averagePerRaceDay(): float
    {
        $raceDays = $this->raceDays()->count();

        return $raceDays === 0 ? 0.0 : $this->participations() / $raceDays;
    }

    /**
     * The statistics of each championship among the Races, keyed by championship id.
     *
     * @return Collection<int, self>
     */
    public function perChampionship(): Collection
    {
        return $this->races
            ->groupBy('championship_id')
            ->map(fn (Collection $races): self => new self($races->values()));
    }

    /**
     * @return Builder<Race>
     */
    private static function countedRaces(): Builder
    {
        return Race::query()
            ->whereNull('canceled_at')
            ->where('event_start_at', '<=', now())
            ->withCount(['participants as participations' => fn ($query) => $query->confirmed()->registered()])
            ->orderBy('event_start_at');
    }
}
