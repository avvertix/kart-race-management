<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\LicenceSettingsData;
use App\Enums\LicenceProvider;
use App\Features\LicencesAndEnrollments;
use App\Models\Championship;
use App\Support\LicenceCatalogue;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Pennant\Feature;

class ChampionshipController extends Controller
{
    /**
     * Create the controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->authorizeResource(Championship::class, 'championship');
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $championships = Championship::query()->orderByDesc('start_at')->paginate();

        return view('championship.index', [
            'championships' => $championships,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        return view('championship.create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $validated = $this->validate($request, [
            'start' => 'required|date|after:yesterday',
            'end' => 'nullable|date|after:start',
            'title' => 'nullable|string|max:250|unique:'.Championship::class.',title',
            'description' => 'nullable|string|max:1000',
            'licence_provider' => ['nullable', 'string', Rule::enum(LicenceProvider::class)->only(LicenceCatalogue::selectableProviders())],
        ]);

        $start_date = Carbon::parse($validated['start']);
        $end_date = $validated['end'] ? Carbon::parse($validated['end']) : null;

        $usesPromoCodes = Feature::active(LicencesAndEnrollments::class);

        $championship = new Championship([
            'title' => $validated['title'] ?? __(':year Championship', ['year' => $start_date->year]),
            'description' => $validated['description'],
            'start_at' => $start_date,
            'end_at' => $end_date,
            // New championships discount race fees with promo codes instead of the legacy bonuses, see docs/adr/0003-entitlements-separate-from-bonuses.md
            'bonus_enabled' => $usesPromoCodes ? false : null,
            'entitlements_enabled' => $usesPromoCodes,
        ]);

        $championship->licences = new LicenceSettingsData(provider: $request->enum('licence_provider', LicenceProvider::class));
        $championship->save();

        return to_route('championships.index')
            ->with('flash.banner', __(':championship created.', [
                'championship' => $championship->title,
            ]));
    }

    /**
     * Display the specified resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function show(Championship $championship)
    {

        return view('championship.show', [
            'championship' => $championship,
            'races' => $championship->races,
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function edit(Championship $championship)
    {
        return view('championship.edit', ['championship' => $championship]);
    }

    /**
     * Update the specified resource in storage.
     *
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, Championship $championship)
    {
        // update is permitted unless races are defined
        // if races are there no changes can be made

        if ($championship->races()->exists()) {
            throw ValidationException::withMessages(['races' => __('Championship contains races. Update is allowed only when no races are present.')]);
        }

        $validated = $this->validate($request, [
            'start' => 'required|date|after:yesterday',
            'end' => 'nullable|date|after:start',
            'title' => ['nullable', 'string', 'max:250', Rule::unique((new Championship())->getTable(), 'title')->ignore($championship)],
            'description' => 'nullable|string|max:1000',
        ]);

        $start_date = Carbon::parse($validated['start']);
        $end_date = $validated['end'] ? Carbon::parse($validated['end']) : null;

        $championship->update([
            'title' => $validated['title'],
            'description' => $validated['description'],
            'start_at' => $start_date,
            'end_at' => $end_date,
        ]);

        return to_route('championships.show', $championship)
            ->with('flash.banner', __(':championship updated.', [
                'championship' => $validated['title'],
            ]));
    }

    /**
     * Remove the specified resource from storage.
     *
     * @return \Illuminate\Http\Response
     */
    public function destroy(Championship $championship)
    {
        //
    }
}
