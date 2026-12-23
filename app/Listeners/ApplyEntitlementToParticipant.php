<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Enums\EntitlementMode;
use App\Events\ParticipantRegistered;
use App\Events\ParticipantUpdated;
use App\Models\Entitlement;
use App\Models\Participant;
use Closure;
use Illuminate\Support\Facades\DB;

class ApplyEntitlementToParticipant
{
    /**
     * Pipeline stage: discount the race fee with one Entitlement of the participant's licence, when the race accepts
     * them. The oldest one is used, credits before balance: a credit covers the full race fee of the chosen category, a
     * balance up to what is left. Tyres are never discounted. No Entitlement is applied once a payment is recorded.
     *
     * The uses recorded for the participant always add up to what they discount: when the race fee is now lower than
     * the uses, even after a payment, they are lowered to it, newest first. A balance gets the excess back; a credit
     * stays used and records the fee it covered.
     */
    public function handle(ParticipantRegistered|ParticipantUpdated $event, Closure $next): ParticipantRegistered|ParticipantUpdated
    {
        $participant = $event->participant;
        $race = $event->race;

        if (! $race->isEntitlementEnabled() || $race->isCancelled()) {
            return $next($event);
        }

        $raceFee = $participant->raceFee();

        $paid = filled($participant->payment_confirmed_at) || $participant->payments()->exists();

        DB::transaction(function () use ($participant, $race, $raceFee, $paid): void {
            $participant->newQuery()->whereKey($participant->getKey())->lockForUpdate()->first();

            if ($participant->entitlements()->exists()) {
                $this->fitUsesToRaceFee($participant, $raceFee);

                return;
            }

            if ($paid || $raceFee <= 0) {
                return;
            }

            $entitlement = Entitlement::query()
                ->where('championship_id', $race->championship_id)
                ->where('licence_hash', $participant->driver_licence)
                ->available()
                ->orderByRaw('CASE WHEN mode = ? THEN 0 ELSE 1 END', [EntitlementMode::Credit->value])
                ->oldest()
                ->oldest('id')
                ->lockForUpdate()
                ->first();

            if ($entitlement === null) {
                return;
            }

            $participant->entitlements()->attach($entitlement, ['amount' => $entitlement->consume($raceFee)]);
        });

        return $next($event);
    }

    /**
     * Lower the uses that add up to more than the race fee, newest first.
     */
    private function fitUsesToRaceFee(Participant $participant, int $raceFee): void
    {
        $uses = DB::table('participant_entitlement')
            ->where('participant_id', $participant->getKey())
            ->orderByDesc('id')
            ->get();

        $excess = (int) $uses->sum('amount') - $raceFee;

        foreach ($uses as $use) {
            if ($excess <= 0) {
                return;
            }

            $cut = min($excess, (int) $use->amount);

            $entitlement = Entitlement::query()->whereKey($use->entitlement_id)->lockForUpdate()->first();

            $isBalance = $entitlement?->mode === EntitlementMode::Balance;

            if ($isBalance) {
                $entitlement->giveBack($cut);
            }

            $usage = DB::table('participant_entitlement')->where('id', $use->id);

            if ($isBalance && $cut === (int) $use->amount) {
                $usage->delete();
            } else {
                $usage->update(['amount' => (int) $use->amount - $cut, 'updated_at' => now()]);
            }

            $excess -= $cut;
        }
    }
}
