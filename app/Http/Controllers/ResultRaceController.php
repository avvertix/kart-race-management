<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\AssignPointsToRunResult;
use App\Actions\CalculateAwardRanking;
use App\Actions\ProcessMyLapsResult;
use App\Jobs\AssignPointsToRaceResults;
use App\Jobs\LinkParticipantResults;
use App\Models\AwardType;
use App\Models\ChampionshipAward;
use App\Models\ChampionshipPointScheme;
use App\Models\Participant;
use App\Models\ParticipantResult;
use App\Models\Race;
use App\Models\RunResult;
use App\Models\RunType;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

class ResultRaceController extends Controller
{
    /**
     * Display a listing of the run results for a race.
     */
    public function index(Race $race)
    {
        $this->authorize('view', $race);
        $this->authorize('viewAny', RunResult::class);

        $race->load('championship');

        $runResults = $race->results()
            ->withCount([
                'participantResults',
                'participantResults as unlinked_participants_count' => function ($query): void {
                    $query->whereNull('participant_id');
                },
            ])
            ->orderBy('run_type')
            ->orderBy('title')
            ->get()
            ->groupBy('run_type');

        $calculateRanking = app(CalculateAwardRanking::class);

        $dayAwards = $race->championship->awards()
            ->where('type', AwardType::Day)
            ->whereRelation('races', 'races.id', $race->getKey())
            ->with('categories')
            ->orderBy('name')
            ->get()
            ->map(fn (ChampionshipAward $award): array => [
                'award' => $award,
                'ranking' => $calculateRanking($award, publishedOnly: false),
            ]);

        return view('race-result.index', [
            'race' => $race,
            'championship' => $race->championship,
            'runResults' => $runResults,
            'dayAwards' => $dayAwards,
        ]);
    }

    /**
     * Show the form for uploading result files.
     */
    public function create(Race $race)
    {
        $this->authorize('view', $race);
        $this->authorize('create', RunResult::class);

        $race->load('championship');

        return view('race-result.create', [
            'race' => $race,
            'championship' => $race->getRelationValue('championship'),
        ]);
    }

    /**
     * Store uploaded XML result files.
     */
    public function store(Request $request, Race $race)
    {
        $this->authorize('create', RunResult::class);

        $this->validate($request, [
            'files' => ['required', 'array'],
            'files.*' => [
                'required',
                File::defaults()->extensions(['xml']),
            ],
        ]);

        $processor = new ProcessMyLapsResult;

        foreach ($request->file('files') as $file) {
            $path = $file->store($race->uuid, 'race-results');

            $runResultData = $processor($file->getRealPath(), $file->getClientOriginalName());

            $runResult = $race->results()->create([
                'run_type' => $runResultData->session->value,
                'title' => $runResultData->title,
                'file_name' => $path,
            ]);

            foreach ($runResultData->results as $result) {
                $runResult->participantResults()->create($result->toArray());
            }

            LinkParticipantResults::dispatch($runResult);
        }

        return redirect()->route('races.results.index', $race)
            ->with('flash.banner', __('Results uploaded successfully.'));
    }

    /**
     * Display the specified run result.
     */
    public function show(Request $request, RunResult $result)
    {
        $result->load(['race.championship', 'participantResults', 'participantResults.participant']);

        $this->authorize('view', $result);

        $data = [
            'race' => $result->race,
            'championship' => $result->race->championship,
            'runResult' => $result,
            'participantResults' => $result->participantResults,
        ];

        if ($request->input('format') === 'pdf') {
            return Pdf::loadView('public-race-result.show-pdf', $data)
                ->setPaper('a4', 'portrait')
                ->addInfo([
                    'Title' => $result->title,
                    'Author' => config('app.name'),
                    'Creator' => config('app.name'),
                    'PDFProducer' => config('app.name'),
                ])
                ->stream($result->title.'.pdf');
        }

        return view('race-result.show', $data);
    }

    /**
     * Show the form for editing the specified run result.
     */
    public function edit(RunResult $result)
    {
        $result->load(['race.championship', 'participantResults']);

        $this->authorize('update', $result);

        return view('race-result.edit', [
            'race' => $result->race,
            'championship' => $result->race->championship,
            'runResult' => $result,
            'participantResults' => $result->participantResults,
            'runTypes' => RunType::cases(),
        ]);
    }

    /**
     * Update the specified run result.
     */
    public function update(Request $request, RunResult $result)
    {
        $result->load('race');

        $this->authorize('update', $result);

        $validated = $this->validate($request, [
            'title' => ['required', 'string', 'max:250'],
            'run_type' => ['required', Rule::enum(RunType::class)],
            'red_flag' => ['nullable', 'boolean'],
            'participant_results' => ['array'],
            'participant_results.*.id' => [
                'required',
                'integer',
                Rule::exists('participant_results', 'id')->where('run_result_id', $result->getKey()),
            ],
            'participant_results.*.bib' => ['required', 'integer'],
            'participant_results.*.name' => ['required', 'string', 'max:250'],
            'participant_results.*.category' => ['required', 'string', 'max:250'],
            'participant_results.*.participant_id' => ['nullable', 'integer', 'exists:participants,id'],
        ]);

        $runType = RunType::from((int) $validated['run_type']);

        $result->update([
            'title' => $validated['title'],
            'run_type' => $runType,
            'promoted_to' => $runType->isHeat() ? $result->promoted_to : null,
            'red_flag' => $request->boolean('red_flag'),
        ]);

        $participantIds = collect($validated['participant_results'] ?? [])
            ->pluck('participant_id')
            ->filter()
            ->unique()
            ->values();

        $participants = Participant::whereIn('id', $participantIds)
            ->get()
            ->keyBy('id');

        foreach ($validated['participant_results'] ?? [] as $participantResultData) {
            $participantResult = ParticipantResult::where('run_result_id', $result->getKey())
                ->findOrFail($participantResultData['id']);

            $categoryId = $participantResultData['participant_id'] !== null
                ? $participants->get($participantResultData['participant_id'])?->category_id
                : null;

            $participantResult->update([
                'bib' => $participantResultData['bib'],
                'name' => $participantResultData['name'],
                'category' => $participantResultData['category'],
                'participant_id' => $participantResultData['participant_id'],
                'category_id' => $categoryId,
            ]);
        }

        return redirect()->route('results.show', $result)
            ->with('flash.banner', __('Result updated.'));
    }

    /**
     * Assign points to a single run result using a point scheme.
     */
    public function assignPoints(Request $request, RunResult $result, AssignPointsToRunResult $assignPoints)
    {
        $result->load('race');

        $this->authorize('update', $result);

        $validated = $this->validate($request, [
            'point_scheme_id' => ['required', 'exists:championship_point_schemes,id'],
        ]);

        $pointScheme = ChampionshipPointScheme::findOrFail($validated['point_scheme_id']);

        $assignPoints($result, $pointScheme);

        return redirect()->back()->with('flash.banner', __('Points assigned.'));
    }

    /**
     * Assign points to all run results of a race using a point scheme.
     */
    public function assignPointsToAll(Request $request, Race $race)
    {
        $this->authorize('updateAny', RunResult::class);

        $validated = $this->validate($request, [
            'point_scheme_id' => ['required', 'exists:championship_point_schemes,id'],
        ]);

        $pointScheme = ChampionshipPointScheme::findOrFail($validated['point_scheme_id']);

        AssignPointsToRaceResults::dispatch($race, $pointScheme);

        return redirect()->back()->with('flash.banner', __('Points assignment queued for all results.'));
    }

    /**
     * Publish all run results for a race.
     */
    public function publishAll(Race $race)
    {
        $this->authorize('updateAny', RunResult::class);

        $race->results()
            ->whereNull('published_at')
            ->publishable()
            ->update(['published_at' => now()]);

        return redirect()->back()->with('flash.banner', __('All results published.'));
    }

    /**
     * Dispatch the LinkParticipantResults job for all run results in a race.
     */
    public function linkAllParticipants(Race $race)
    {
        $this->authorize('updateAny', RunResult::class);

        $race->results()->each(fn (RunResult $result) => LinkParticipantResults::dispatch($result));

        return redirect()->back()->with('flash.banner', __('Participant linking queued for all results.'));
    }

    /**
     * Dispatch the LinkParticipantResults job for a run result.
     */
    public function linkParticipants(RunResult $result)
    {
        $result->load('race');

        $this->authorize('update', $result);

        LinkParticipantResults::dispatch($result);

        return redirect()->back()->with('flash.banner', __('Participant linking queued.'));
    }

    /**
     * Toggle the publish status of a run result.
     */
    public function togglePublish(RunResult $result)
    {
        $result->load('race');

        $this->authorize('update', $result);

        abort_unless($result->canBePublished(), 422, __('Series and heats are not published, publish their combined results or promote the heats.'));

        $result->update([
            'published_at' => $result->isPublished() ? null : now(),
        ]);

        $message = $result->isPublished()
            ? __('Result published.')
            : __('Result unpublished.');

        return redirect()->back()->with('flash.banner', $message);
    }

    /**
     * Remove the specified run result.
     */
    public function destroy(RunResult $result)
    {
        $result->load('race');

        $this->authorize('delete', $result);

        if (filled($result->file_name)) {
            Storage::disk('race-results')->delete($result->file_name);
        }

        $result->participantResults()->delete();
        $result->delete();

        return redirect()->route('races.results.index', $result->race)
            ->with('flash.banner', __('Result deleted.'));
    }
}
