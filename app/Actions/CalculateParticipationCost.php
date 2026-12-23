<?php

declare(strict_types=1);

namespace App\Actions;

use App\Events\ParticipantRegistered;
use App\Events\ParticipantUpdated;
use Closure;
use Illuminate\Validation\ValidationException;

class CalculateParticipationCost
{
    /**
     * Calculate and save participation cost for the current participant. A saved cost keeps its fee and tires, even if
     * their prices changed since: an update that changes the category clears them first.
     */
    public function handle(ParticipantRegistered|ParticipantUpdated $event, Closure $next): ParticipantRegistered|ParticipantUpdated
    {
        if ($event->race->isCancelled()) {
            throw ValidationException::withMessages([
                'bib' => __('The race has been cancelled and registration is now closed.'),
            ]);
        }

        $participant = $event->participant;

        $participant->cost = $participant->calculateParticipationCost();
        $participant->save();

        return $next($event);
    }
}
