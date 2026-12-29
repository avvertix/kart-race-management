<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\ParticipantResult;
use App\Models\Race;
use App\Models\RunType;
use Illuminate\Support\Collection;

/**
 * Heats assignment and pre-final grid of a race.
 *
 * @phpstan-import-type QualifyingRanking from CalculateQualifyingRanking
 * @phpstan-import-type HeatAssignment from CalculateHeatAssignment
 * @phpstan-import-type PrefinaleGrid from CalculatePrefinaleGrid
 */
class BuildRaceHeatGrids
{
    public const DEFAULT_HEATS = 2;

    public const MAX_HEATS = 12;

    /**
     * Drivers the track can hold: the size of the pre-final grid.
     */
    public const TRACK_CAPACITY = 36;

    public function __construct(
        private CalculateQualifyingRanking $rankQualifying,
        private CalculateHeatAssignment $assignHeats,
        private CalculatePrefinaleGrid $calculatePrefinaleGrid,
    ) {}

    /**
     * Heats assignment from the whole qualifying field. All the classes that qualified are
     * ranked together and split in the same heats, as they race together.
     *
     * @return array{heats: int, categories: Collection<int, string>, ranking: QualifyingRanking, assignment: HeatAssignment}|null Null until qualifying results are uploaded
     */
    public function __invoke(Race $race, ?int $requestedHeats = null): ?array
    {
        $qualifying = $this->participantResultsOf($race, [RunType::QUALIFY_SERIES, RunType::QUALIFY]);

        if ($qualifying->isEmpty()) {
            return null;
        }

        $uploadedHeats = $this->participantResultsOf($race, [RunType::HEAT])->pluck('run_result_id')->unique()->count();

        $heats = $requestedHeats ?? ($uploadedHeats > 0 ? $uploadedHeats : self::DEFAULT_HEATS);
        $heats = max(1, min(self::MAX_HEATS, $heats));

        $ranking = ($this->rankQualifying)($qualifying);

        return [
            'heats' => $heats,
            'categories' => $qualifying->pluck('category')->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values(),
            'ranking' => $ranking,
            'assignment' => ($this->assignHeats)($ranking, $heats),
        ];
    }

    /**
     * Pre-final starting grid from the uploaded heats. The categories race together in the
     * heats, so the grid is one for the whole race, capped to the capacity of the track.
     *
     * @return PrefinaleGrid|null Null until heats results are uploaded
     */
    public function prefinale(Race $race): ?array
    {
        $heats = $this->participantResultsOf($race, [RunType::HEAT])->groupBy('run_result_id')->values();

        if ($heats->isEmpty()) {
            return null;
        }

        // Last tie-break between heat winners: qualifying position
        $ranking = $this($race)['ranking'] ?? null;

        $qualifyingPositions = $ranking === null
            ? collect()
            : $ranking['ranked']
                ->concat($ranking['untimed'])
                ->values()
                ->mapWithKeys(fn (ParticipantResult $result, int $position): array => [$result->bib => $position + 1]);

        return ($this->calculatePrefinaleGrid)($heats, $qualifyingPositions, self::TRACK_CAPACITY);
    }

    /**
     * Uploaded results only: the ones calculated from them are not a source.
     *
     * @param  array<int, RunType>  $runTypes
     * @return Collection<int, ParticipantResult>
     */
    protected function participantResultsOf(Race $race, array $runTypes): Collection
    {
        return ParticipantResult::query()
            ->whereHas('runResult', fn ($query) => $query
                ->where('race_id', $race->getKey())
                ->where('is_generated', false)
                ->whereIn('run_type', array_map(fn (RunType $runType): int => $runType->value, $runTypes)))
            ->orderBy('id')
            ->get();
    }
}
