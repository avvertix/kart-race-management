<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\BuildRaceHeatGrids;
use App\Exports\RaceGridForTimingExport;
use App\Models\Race;
use App\Models\Transponder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportRaceHeatGridController extends Controller
{
    /**
     * Export the drivers of one heat, of every class, in their starting order.
     */
    public function __invoke(Request $request, Race $race, int $heat, BuildRaceHeatGrids $buildGrids): StreamedResponse
    {
        $this->authorize('create', Transponder::class);

        $grid = $buildGrids($race, $request->integer('heats') ?: null);

        abort_unless($grid !== null && $grid['assignment']->has($heat), 404);

        $bibs = $grid['assignment'][$heat]
            ->map(fn (array $entry): int => $entry['result']->bib)
            ->values()
            ->all();

        $filename = Str::slug("mylaps-heat-{$heat}-".config('races.organizer.name').'-'.$race->event_start_at->toDateString().'-'.$race->title);

        $path = (new RaceGridForTimingExport($race, $bibs))->store("{$filename}.csv", 'local');

        $content = Storage::disk('local')->get($path);

        Storage::disk('local')->delete($path);

        return response()->streamDownload(function () use ($content): void {
            echo Str::replace('"', '', $content);
        }, $path);
    }
}
