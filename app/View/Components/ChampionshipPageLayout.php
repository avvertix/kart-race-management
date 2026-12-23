<?php

declare(strict_types=1);

namespace App\View\Components;

use App\Features\LicencesAndEnrollments;
use App\Models\Championship;
use App\Models\Enrollment;
use App\Models\PromoCode;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\Component;
use Laravel\Pennant\Feature;

class ChampionshipPageLayout extends Component
{
    public function __construct(
        public Championship $championship,
    ) {}

    public function render(): View
    {
        $settings = ChampionshipSettingsLayout::visibleItems($this->championship);
        $currentSetting = collect($settings)->firstWhere('current', true);

        return view('layouts.championship', [
            'tabs' => $this->navigationTabs($settings, $currentSetting),
            'settings' => $settings,
            'onSettings' => $currentSetting !== null,
        ]);
    }

    /**
     * The tabs of the championship by priority: the first ones stay visible when the others don't fit.
     *
     * @param  list<array{label: string, url: string, current: bool}>  $settings
     * @param  ?array{label: string, url: string, current: bool}  $currentSetting
     * @return list<array{label: string, url: string, current: bool, badge: ?int, settings: bool, section: ?string}>
     */
    private function navigationTabs(array $settings, ?array $currentSetting): array
    {
        $championship = $this->championship;
        $request = request();
        $earlyAccess = Feature::active(LicencesAndEnrollments::class);

        $tabs = [
            [__('Races'), route('championships.show', $championship), $request->routeIs('championships.show')],
            [__('Participants'), route('championships.participants.index', $championship), $request->routeIs('championships.participants.index', 'championships.duplicate-drivers.*')],
        ];

        if ($earlyAccess && Gate::allows('viewAny', Enrollment::class) && $championship->listsEnrollments()) {
            $tabs[] = [__('Enrollments'), route('championships.enrollments.index', $championship), $request->routeIs('championships.enrollments.*', 'enrollments.*'), $championship->enrollmentsToProcessCount() ?: null];
        }

        $tabs[] = [__('Awards'), route('championships.awards.index', $championship), $request->routeIs('championships.awards.*', 'awards.*')];

        if ($championship->entitlements_enabled && $earlyAccess) {
            if (Gate::allows('viewAny', PromoCode::class)) {
                $tabs[] = [__('Promo codes'), route('championships.promo-codes.index', $championship), $request->routeIs('championships.promo-codes.*')];
            }
        } else {
            $tabs[] = [__('Bonus'), route('championships.bonuses.index', $championship), $request->routeIs('championships.bonuses.*', 'bonuses.*')];
        }

        $tabs[] = [__('Race Number Reservations'), route('championships.bib-reservations.index', $championship), $request->routeIs('championships.bib-reservations.*', 'bib-reservations.*')];

        if ($settings !== []) {
            $tabs[] = [
                __('Settings'),
                $settings[0]['url'],
                $currentSetting !== null,
                null,
                $currentSetting['label'] ?? null,
            ];
        }

        return array_map(fn (array $tab): array => [
            'label' => (string) $tab[0],
            'url' => $tab[1],
            'current' => $tab[2],
            'badge' => $tab[3] ?? null,
            'settings' => count($tab) > 4,
            'section' => $tab[4] ?? null,
        ], $tabs);
    }
}
