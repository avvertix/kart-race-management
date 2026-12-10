<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\BonusMode;
use App\Models\Championship;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\ValidationException;

class UpdateChampionshipBonusSettingsController extends Controller
{
    /**
     * The bonus settings are on the Payments and discounts settings, kept here for older links.
     */
    public function edit(Championship $championship)
    {
        $this->authorize('update', $championship);

        return to_route('championships.payment-settings.edit', $championship);
    }

    /**
     * Handle the incoming request.
     */
    public function update(Request $request, Championship $championship)
    {
        $this->authorize('update', $championship);

        $validated = $this->validate($request, [
            'bonus_mode' => ['required', 'integer', new Enum(BonusMode::class)],
            'fixed_bonus_amount' => 'nullable|integer|min:100|max:'.($championship->registration_price ?? config('races.price')),
            'bonus_enabled' => ['nullable', 'in:true,false'],
        ]);

        if ($championship->entitlements_enabled && ($validated['bonus_enabled'] ?? null) !== 'false') {
            throw ValidationException::withMessages([
                'bonus_enabled' => __('Disable promo codes and enrollment discounts before enabling bonuses.'),
            ]);
        }

        $bonusMode = BonusMode::from((int) $validated['bonus_mode']);

        $championship->bonuses->bonus_mode = $bonusMode;

        if ($bonusMode === BonusMode::CREDIT && isset($validated['fixed_bonus_amount'])) {
            $championship->bonuses->fixed_bonus_amount = (int) ($validated['fixed_bonus_amount']);
        }

        $championship->bonus_enabled = blank($validated['bonus_enabled'] ?? null) ? null : ($validated['bonus_enabled'] === 'true');
        $championship->save();

        return to_route('championships.payment-settings.edit', $championship)
            ->with('flash.banner', __(':championship bonus configuration updated.', [
                'championship' => $championship->title,
            ]));
    }
}
