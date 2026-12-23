<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Enums\ItalianRegion;
use App\Models\Enrollment;
use App\Models\Participant;
use App\Models\Race;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

class ParticipantListing extends Component
{
    public $selectedParticipant;

    /**
     * @var Collection
     */
    public $participants;

    /**
     * @var Race
     */
    public $race;

    public $search;

    public $sort;

    public $filter_category;

    public $filter_status;

    protected $queryString = [
        'search' => ['except' => '', 'as' => 's'],
        'selectedParticipant' => ['except' => '', 'as' => 'pid'],
        'sort' => ['except' => '', 'as' => 'order'],
        'filter_category' => ['except' => '', 'as' => 'category'],
        'filter_status' => ['except' => '', 'as' => 'status'],
    ];

    public function mount($race)
    {
        $this->race = $race;
        $this->search = null;
        $this->sort = 'bib';
        $this->filter_status = '';
    }

    public function select($item)
    {
        $this->selectedParticipant = $item;
    }

    public function clearFilters()
    {
        $this->search = '';
        $this->filter_category = '';
        $this->filter_status = '';
    }

    public function confirm($item)
    {
        $p = Participant::findOrFail($item);
        $this->authorize('update', $p);
        $p->update(['confirmed_at' => now()]);
    }

    public function markAsComplete($item)
    {
        $p = Participant::findOrFail($item);
        $this->authorize('update', $p);
        $p->update(['registration_completed_at' => now()]);
    }

    public function markAsOutOfZone($item, $outOfZone = true)
    {
        $p = Participant::findOrFail($item);
        $this->authorize('update', $p);
        $p->markOutOfZone($outOfZone);
    }

    public function setRegion($item, $regionValue)
    {
        $p = Participant::findOrFail($item);
        $this->authorize('update', $p);

        $region = filled($regionValue) ? ItalianRegion::tryFrom($regionValue) : null;

        $p->region = $region;

        if ($region !== null && $this->race->hasZoneConfigured()) {
            $properties = $p->properties;
            $properties['out_of_zone'] = ! in_array($region->value, $this->race->zone_regions->toArray(), true);
            $p->properties = $properties;
        }

        $p->save();
    }

    public function removeWildcardMark($item)
    {
        $p = Participant::findOrFail($item);
        $this->authorize('update', $p);

        $p->wildcard = false;
        $p->save();
    }

    public function resendSignatureNotification($item)
    {
        $participant = Participant::findOrFail($item);

        $this->authorize('update', $participant);

        if ($participant->hasSignedTheRequest()) {
            return;
        }

        $participant->sendConfirmParticipantNotification();
    }

    #[Computed()]
    public function categories()
    {
        return $this->race->championship->categories()
            ->enabled()
            ->orderBy('name')
            ->get();
    }

    public function render()
    {
        $query = $this->race->participants()
            ->withCount('tires')
            ->withCount('signatures')
            ->withCount('transponders')
            ->with(['payments', 'federationAuthorizations', 'reservations' => function ($query): void {
                $query->notExpired()->withoutLicence()->inChamphionship($this->race->championship_id);
            }])
            ->when($this->search, function ($query, $search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('bib', e($search))
                        ->orWhere('first_name', 'LIKE', e($search).'%')
                        ->orWhere('last_name', 'LIKE', e($search).'%')
                        ->orWhere('driver_licence', hash('sha512', $search))
                        ->orWhere('competitor_licence', hash('sha512', $search));
                });
            })
            ->when($this->filter_category, function ($query, $category_id): void {
                $query->whereHas('racingCategory', function ($query) use ($category_id): void {
                    $query->where('id', $category_id);
                });
            })
            ->when($this->filter_status !== '', function ($query): void {
                match ($this->filter_status) {
                    'confirmed' => $query->whereNotNull('confirmed_at'),
                    'unconfirmed' => $query->whereNull('confirmed_at'),
                    'with-transponder' => $query->has('transponders'),
                    'without-transponder' => $query->doesntHave('transponders'),
                    default => null,
                };
            });

        // Apply sorting
        $sortField = match ($this->sort) {
            'registration-date' => 'created_at',
            'confirmed-date' => 'confirmed_at',
            'completed-date' => 'registration_completed_at',
            default => 'bib',
        };

        $this->participants = $query
            ->orderBy($sortField, 'asc')
            ->get();

        return view('livewire.participant-listing', [
            'canOpenEnrollments' => Enrollment::isReviewableBy(auth()->user()),
            'enrollments' => Enrollment::activeByLicenceHash($this->race->championship_id, $this->participants->pluck('driver_licence')->filter()->unique()->values()->all()),
        ]);
    }
}
