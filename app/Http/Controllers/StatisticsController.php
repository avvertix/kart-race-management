<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\ParticipationStatistics;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class StatisticsController extends Controller
{
    /**
     * Participations per Race Day and championship in a year. The page adds up a hand-picked selection of its Races in
     * the browser; `races[]` restores a selection, keeping only Races of the year.
     */
    public function index(Request $request): View
    {
        Gate::authorize('statistics:view');

        $validated = $this->validate($request, [
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'races' => ['nullable', 'array'],
            'races.*' => ['string'],
        ]);

        $year = (int) ($validated['year'] ?? now()->setTimezone(config('races.timezone', 'UTC'))->year);

        $statistics = ParticipationStatistics::forYear($year);

        return view('statistics.index', [
            'year' => $year,
            'years' => collect(ParticipationStatistics::years())->push($year)->unique()->sortDesc()->values(),
            'statistics' => $statistics,
            'selected' => $statistics->only($validated['races'] ?? [])->races->map(fn ($race): string => (string) $race->uuid)->values()->all(),
        ]);
    }
}
