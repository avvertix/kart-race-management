<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Models\Participant;
use App\Models\Race;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Component;

class ParticipantSelector extends Component
{
    private const PREVIOUS_CHAMPIONSHIPS_LIMIT = 50;

    /**
     * @var \Illuminate\Support\Collection
     */
    public $participants;

    /**
     * @var Race
     */
    public $race;

    public $search;

    public function mount($race)
    {
        $this->race = $race;
        $this->search = null;
    }

    public function render()
    {
        $this->participants = ! $this->search ? null : Participant::whereChampionshipId($this->race->championship_id)
            ->where('race_id', '!=', $this->race->getKey())
            ->search($this->search)
            ->orderBy('bib', 'asc')
            ->get();

        $showingPreviousChampionships = false;

        if ($this->participants?->isEmpty()) {
            $this->participants = $this->searchPreviousChampionships();
            $showingPreviousChampionships = $this->participants->isNotEmpty();
        }

        return view('livewire.participant-selector', [
            'showingPreviousChampionships' => $showingPreviousChampionships,
        ]);
    }

    /**
     * The latest matching participation of each driver in the previous championships, without the drivers already
     * registered to the race.
     *
     * @return Collection<int, Participant>
     */
    private function searchPreviousChampionships(): Collection
    {
        $latestParticipations = Participant::query()
            ->whereIn('championship_id', $this->race->championship->previousChampionships()->select('id'))
            ->whereNotIn('driver_licence', Participant::query()->where('race_id', $this->race->getKey())->select('driver_licence'))
            ->search($this->search)
            ->groupBy('driver_licence')
            ->selectRaw('MAX(id)');

        return Participant::query()
            ->with('championship')
            ->whereIn('id', $latestParticipations)
            ->latest('id')
            ->limit(self::PREVIOUS_CHAMPIONSHIPS_LIMIT)
            ->get();
    }
}
