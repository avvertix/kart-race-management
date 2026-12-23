<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\ParticipantUpdated;
use Closure;

class RemoveBonusFromParticipantWhenCostChanges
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
    public function handle(ParticipantUpdated $event, Closure $next): ParticipantUpdated
    {
        // If the registration cost has changed, we need to remove the bonus usage before it gets calculated again

        if (! $event->race->isBonusEnabled()) {
            return $next($event);
        }

        if ($event->race->isCancelled()) {
            return $next($event);
        }

        // TODO: what if the race is already completed?

        if ($event->categoryChanged
            && blank($event->participant->payment_confirmed_at)
            && ! $event->participant->payments()->exists()) {
            $event->participant->bonuses()->detach();
            $event->participant->update(['use_bonus' => false]);
        }

        return $next($event);
    }
}
