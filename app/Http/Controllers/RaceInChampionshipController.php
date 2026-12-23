<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\SaveRace;
use App\Models\Championship;
use App\Models\Race;
use Illuminate\Http\Request;

class RaceInChampionshipController extends Controller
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
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create(Championship $championship)
    {
        return view('championship.race.create', [
            'championship' => $championship,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @return \Illuminate\Http\Response
     */
    public function store(Championship $championship, Request $request, SaveRace $saveRace)
    {
        $race = $saveRace->create($championship, $request->all());

        return to_route('championships.show', $championship)
            ->with('flash.banner', __(':race created.', [
                'race' => $race->title,
            ]));
    }
}
