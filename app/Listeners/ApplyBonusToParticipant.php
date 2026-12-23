<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\ParticipantRegistered;
use App\Events\ParticipantUpdated;
use App\Models\BonusMode;
use App\Models\Participant;
use Closure;
use Illuminate\Support\Facades\DB;

class ApplyBonusToParticipant
{
    /**
     * Create the event listener.
     */
    public function __construct()
    {
        //
    }

    /**
     * Handle the event.
     */
    public function handle(ParticipantRegistered|ParticipantUpdated $event, Closure $next): ParticipantRegistered|ParticipantUpdated
    {
        if (! $event->race->isBonusEnabled()) {
            return $next($event);
        }

        $championship = $event->race->championship;

        $fixedBonusAmount = $championship->bonuses->fixed_bonus_amount ?? (int) config('races.bonus_amount');

        $registrationPrice = $event->participant->raceFee();

        $bonus = $championship->bonuses()->licenceHash($event->participant->driver_licence)->first();

        if (blank($bonus) && filled($event->participant->driver_fiscal_code)) {
            $bonus = $championship->bonuses()->fiscalCode($event->participant->driver_fiscal_code)->first();
        }

        // Check if bonus already applied to participant or if payment is already submitted/confirmed
        if ($event->participant->bonuses()->exists() || $event->participant->use_bonus) {
            if (($championship->bonuses->bonus_mode ?? BonusMode::CREDIT) === BonusMode::BALANCE) {
                $this->fitBalanceUsesToRaceFee($event->participant, $registrationPrice);
            }

            return $next($event);
        }

        if (filled($event->participant->payment_confirmed_at) || $event->participant->payments()->exists()) {
            return $next($event);
        }

        if (blank($bonus)) {
            return $next($event);
        }

        if (! $bonus->hasRemaining()) {
            return $next($event);
        }

        $bonusMode = $championship->bonuses->bonus_mode ?? BonusMode::CREDIT;

        $remainingBonuses = $bonus->remaining;

        $event->participant->update(['use_bonus' => true]);

        $event->participant->unsetRelation('bonuses');

        if ($bonusMode === BonusMode::CREDIT) {
            // In CREDIT mode, deduct the actual registration cost from the credit balance
            // The bonus amount represents total credit available

            // BALANCE mode: traditional behavior with discrete bonus units
            if ((bool) config('races.bonus_use_one_at_time')) {
                $event->participant->bonuses()->attach($bonus, ['amount' => $fixedBonusAmount]);

                return $next($event);
            }

            // Calculate how many bonuses can be applied based on the registration price
            $bonusCount = intdiv($registrationPrice, $fixedBonusAmount);

            // Ensure we do not exceed the remaining bonuses
            $bonusCount = min($bonusCount, $remainingBonuses);

            // Attach the bonuses to the participant
            for ($i = 0; $i < $bonusCount; $i++) {
                $event->participant->bonuses()->attach($bonus, ['amount' => $fixedBonusAmount]);
            }

            return $next($event);
        }

        $amountToDeduct = min($remainingBonuses, $registrationPrice);

        if ($amountToDeduct > 0) {
            $event->participant->bonuses()->attach($bonus, ['amount' => $amountToDeduct]);
        }

        return $next($event);
    }

    /**
     * Keep the balance uses adding up to what they discount: when the race fee is now lower than the uses, even after a
     * payment, lower them to it, newest first. The Bonus gets the excess back, as its remaining amount is what its uses
     * do not add up to.
     */
    private function fitBalanceUsesToRaceFee(Participant $participant, int $raceFee): void
    {
        DB::transaction(function () use ($participant, $raceFee): void {
            $uses = DB::table('participant_bonus')
                ->where('participant_id', $participant->getKey())
                ->orderByDesc('id')
                ->lockForUpdate()
                ->get();

            $excess = (int) $uses->sum('amount') - $raceFee;

            foreach ($uses as $use) {
                if ($excess <= 0) {
                    break;
                }

                $cut = min($excess, (int) $use->amount);

                $usage = DB::table('participant_bonus')->where('id', $use->id);

                if ($cut === (int) $use->amount) {
                    $usage->delete();
                } else {
                    $usage->update(['amount' => (int) $use->amount - $cut, 'updated_at' => now()]);
                }

                $excess -= $cut;
            }
        });

        $participant->unsetRelation('bonuses');
    }
}
