<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Who a Licence Request in progress waits for, see LicenceRequest::turn().
 */
enum LicenceRequestTurn: string
{
    case Organizer = 'organizer';
    case Requester = 'requester';

    /**
     * The name of the organizer's list of these requests.
     */
    public function label(): string
    {
        return trans("licences.request_turn.{$this->value}");
    }
}
