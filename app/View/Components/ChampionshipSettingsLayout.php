<?php

declare(strict_types=1);

namespace App\View\Components;

use App\Features\LicencesAndEnrollments;
use App\Models\Category;
use App\Models\Championship;
use App\Models\ChampionshipPenalty;
use App\Models\ChampionshipPointScheme;
use App\Models\ChampionshipTire;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\Component;
use Laravel\Pennant\Feature;

/**
 * The championship page of a setting, with the menu of all the settings the user can open on the side.
 */
class ChampionshipSettingsLayout extends Component
{
    public function __construct(
        public Championship $championship,
    ) {}

    /**
     * The settings the user can open, in the order of the menu.
     *
     * @return list<array{label: string, url: string, current: bool}>
     */
    public static function visibleItems(Championship $championship): array
    {
        $canUpdate = Gate::allows('update', $championship);

        $items = [
            [__('General'), 'championships.edit', ['championships.edit'], $canUpdate],
            [__('Race registration'), 'championships.registration-settings.edit', ['championships.registration-settings.*'], $canUpdate],
            [__('Enrollment'), 'championships.enrollment-settings.edit', ['championships.enrollment-settings.*'], $canUpdate && Feature::active(LicencesAndEnrollments::class)],
            [__('Accepted licences'), 'championships.licence-settings.edit', ['championships.licence-settings.*'], $canUpdate],
            [__('Payments and discounts'), 'championships.payment-settings.edit', ['championships.payment-settings.*', 'championships.bonus-settings.*'], $canUpdate],
            [__('Categories'), 'championships.categories.index', ['championships.categories.*', 'categories.*'], Gate::allows('viewAny', Category::class)],
            [__('Tires'), 'championships.tire-options.index', ['championships.tire-options.*', 'tire-options.*'], Gate::allows('viewAny', ChampionshipTire::class)],
            [__('Point Schemes'), 'championships.point-schemes.index', ['championships.point-schemes.*', 'point-schemes.*'], Gate::allows('viewAny', ChampionshipPointScheme::class)],
            [__('Saved Penalties'), 'championships.penalties.index', ['championships.penalties.*', 'penalties.*'], Gate::allows('viewAny', ChampionshipPenalty::class)],
        ];

        return array_values(array_map(
            fn (array $item): array => [
                'label' => (string) $item[0],
                'url' => route($item[1], $championship),
                'current' => request()->routeIs(...$item[2]),
            ],
            array_filter($items, fn (array $item): bool => $item[3]),
        ));
    }

    public function render(): View
    {
        return view('layouts.championship-settings', [
            'items' => self::visibleItems($this->championship),
        ]);
    }
}
