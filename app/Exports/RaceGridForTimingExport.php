<?php

declare(strict_types=1);

namespace App\Exports;

use App\Models\Participant;
use App\Models\Race;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Same MyLaps Orbits format of the participants export, limited to the given drivers
 * and sorted as given (a starting grid: category, then starting position).
 */
class RaceGridForTimingExport extends RaceParticipantsForTimingExport
{
    /**
     * @param  array<int, int>  $bibs  Bibs in starting grid order
     * @param  Collection<array-key, string>|null  $mappings  Transponder codes to export in place of the assigned ones
     */
    public function __construct(
        Race $race,
        private array $bibs,
        ?Collection $mappings = null,
    ) {
        parent::__construct($race, $mappings);
    }

    /**
     * @return Builder<Participant>
     */
    public function query(): Builder
    {
        $query = $this->race
            ->participants()
            ->has('transponders')
            ->whereIn('bib', $this->bibs)
            ->getQuery();

        if ($this->bibs !== []) {
            $query->orderByRaw(
                'FIELD(bib, '.implode(', ', array_fill(0, count($this->bibs), '?')).')',
                $this->bibs,
            );
        }

        return $query;
    }
}
