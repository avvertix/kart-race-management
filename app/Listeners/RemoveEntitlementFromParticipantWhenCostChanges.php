<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Actions\ReleaseEntitlements;
use App\Events\ParticipantUpdated;
use Closure;

class RemoveEntitlementFromParticipantWhenCostChanges
{
    public function __construct(private ReleaseEntitlements $releaseEntitlements) {}

    /**
     * Pipeline stage: when the update changed the category (and so the race fee) or the licence number before any
     * payment, give the Entitlement usage back, so that ApplyEntitlementToParticipant applies again the one of the right
     * licence on the new fee.
     */
    public function handle(ParticipantUpdated $event, Closure $next): ParticipantUpdated
    {
        $participant = $event->participant;

        if (! $event->categoryChanged && ! $event->licenceChanged) {
            return $next($event);
        }

        if ($event->race->isCancelled()
            || filled($participant->payment_confirmed_at)
            || $participant->payments()->exists()) {
            return $next($event);
        }

        ($this->releaseEntitlements)($participant);

        return $next($event);
    }
}
