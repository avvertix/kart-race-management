<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Championship;
use Illuminate\Contracts\View\View;

/**
 * The Settings pages that group the forms of a championship, each saved by its own controller.
 */
class ChampionshipSettingsController extends Controller
{
    /**
     * The registration form, the race number rules and the wildcards.
     */
    public function registration(Championship $championship): View
    {
        $this->authorize('update', $championship);

        return view('championship.registration-settings', [
            'championship' => $championship,
        ]);
    }

    /**
     * The race cost, the bank account and how race fees are discounted.
     */
    public function payments(Championship $championship): View
    {
        $this->authorize('update', $championship);

        return view('championship.payment-settings', [
            'championship' => $championship,
        ]);
    }
}
