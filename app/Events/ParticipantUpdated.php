<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Participant;
use App\Models\Race;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ParticipantUpdated
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * Create a new event instance.
     *
     * @param  bool  $categoryChanged  Whether this update changed the category, and so the fee and tires to pay
     * @param  bool  $licenceChanged  Whether this update changed the driver licence number, and so the credits to use
     */
    public function __construct(
        public Participant $participant,
        public Race $race,
        public bool $categoryChanged,
        public bool $licenceChanged,
    ) {
        //
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('channel-name'),
        ];
    }
}
