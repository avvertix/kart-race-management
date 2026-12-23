<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\SaveRace;
use App\Models\Championship;
use App\Models\Race;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RaceImportController extends Controller
{
    /**
     * Show the form for creating a new resource.
     *
     * @return Response
     */
    public function create(Request $request, Championship $championship)
    {
        $this->authorize([Race::class]);

        return view('championship.race.import', [
            'championship' => $championship,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @return Response
     */
    public function store(Request $request, Championship $championship, SaveRace $saveRace)
    {
        $this->authorize([Race::class]);

        $validated = $this->validate($request, [
            'races' => 'required|string',
        ]);

        $lines = collect(Str::of($validated['races'])->split('/[\n\r]+/'))
            ->filter(fn (string $line): bool => filled($line))
            ->map(function (string $line) {
                $parsedLine = str_getcsv($line, ';');

                return [
                    'start' => $parsedLine[0] ?? null,
                    'end' => $parsedLine[1] ?? null,
                    'title' => $parsedLine[2] ?? null,
                    'track' => $parsedLine[3] ?? null,
                    'description' => $parsedLine[4] ?? null,
                ];
            });

        DB::transaction(function () use ($lines, $championship, $saveRace): void {
            $errors = $lines->map(function (array $input, int $index) use ($championship, $saveRace) {
                try {
                    $saveRace->create($championship, $input);

                    return null;
                } catch (ValidationException $exception) {
                    return __('Line :line contains invalid data', ['line' => $index + 1]).': '.implode(' ', $exception->validator->errors()->all());
                }
            })->filter();

            if ($errors->isNotEmpty()) {
                throw ValidationException::withMessages(['races' => $errors->values()->all()]);
            }
        });

        return to_route('championships.show', $championship)
            ->with('flash.banner', __('Races imported.'));
    }
}
