<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Race;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The Races of different championships held at the same track on the same day, see GLOSSARY.md.
 */
final readonly class RaceDay
{
    /**
     * @param  Collection<int, Race>  $races  Races loaded by ParticipationStatistics, with their `participations` count
     */
    public function __construct(
        public CarbonImmutable $date,
        public string $track,
        public Collection $races,
    ) {}

    /**
     * The confirmed Participants of all its Races: a Driver racing in two of them counts twice.
     */
    public function participations(): int
    {
        return (int) $this->races->sum('participations');
    }
}
