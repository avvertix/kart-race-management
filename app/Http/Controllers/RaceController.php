<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\ReleaseEntitlements;
use App\Actions\SaveRace;
use App\Models\Participant;
use App\Models\Race;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RaceController extends Controller
{
    /**
     * Create the controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->authorizeResource(Race::class, 'race');
    }

    /**
     * Display the specified resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function show(Race $race)
    {
        $statistics = $race->participants()
            ->selectRaw('count(*) as total')
            ->selectRaw('count(case when confirmed_at is not null then 1 end) as confirmed')
            ->selectRaw('count(case when registration_completed_at is not null then 1 end) as registration_completed')
            ->first();

        $statistics->transponders = $race->participants()->has('transponders')->count();

        $participantsPerCategory = $race->participants()
            ->selectRaw('category_id, count(*) as total, count(confirmed_at) as total_confirmed')
            ->groupBy('category_id')
            ->with('racingCategory')
            ->get();

        $participantsPerEngine = DB::query()
            ->fromRaw("participants, JSON_TABLE(vehicles, '$[*].engine_manufacturer' COLUMNS (engine_manufacturer TEXT PATH '$')) AS jt")
            ->selectRaw('jt.engine_manufacturer, COUNT(*) AS total')
            ->groupBy(['jt.engine_manufacturer'])
            ->whereNotNull('jt.engine_manufacturer')
            ->where('race_id', $race->getKey())
            ->orderBy('jt.engine_manufacturer')
            ->get();

        return view('race.show', [
            'race' => $race,
            'championship' => $race->championship,
            'statistics' => $statistics,
            'participantsPerCategory' => $participantsPerCategory,
            'participantsPerEngine' => $participantsPerEngine,
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function edit(Race $race)
    {
        return view('race.edit', [
            'championship' => $race->championship,
            'race' => $race,
        ]);
    }

    /**
     * Update the specified resource in storage.
     *
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, Race $race, SaveRace $saveRace)
    {
        $race = $saveRace->update($race, $request->all());

        return to_route('races.show', $race)
            ->with('flash.banner', __(':race saved.', [
                'race' => $race->title,
            ]));
    }

    /**
     * Remove the specified resource from storage.
     *
     * @return \Illuminate\Http\Response
     */
    public function destroy(Race $race, ReleaseEntitlements $releaseEntitlements)
    {
        DB::transaction(function () use ($race, $releaseEntitlements) {
            $race->canceled_at = now();
            $race->save();

            $race->participants()->whereHas('entitlements')->get()->each(function (Participant $participant) use ($releaseEntitlements) {
                $releaseEntitlements($participant);

                $participant->forceFill(['cost' => $participant->calculateParticipationCost()])->save();
            });
        });

        return to_route('races.show', $race)
            ->with('flash.banner', __(':race canceled.', [
                'race' => $race->title,
            ]));
    }
}
