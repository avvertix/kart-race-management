<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where a Licence Request is in its lifecycle, see docs/reference/lifecycles.md#licence-request.
 */
enum LicenceRequestStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Verified = 'verified';
    case Forwarded = 'forwarded';
    case Emitted = 'emitted';
    case Rejected = 'rejected';

    /**
     * The statuses in which the organizer checks the request, while the requester can still add to it and change it.
     *
     * @return array<int, self>
     */
    public static function underReview(): array
    {
        return [self::Submitted];
    }

    /**
     * The statuses after a review without changes to ask: the organizer reviews the payment and emits the licence.
     *
     * @return array<int, self>
     */
    public static function verified(): array
    {
        return [self::Verified, self::Forwarded];
    }

    /**
     * The statuses from which the organizer can reject the request.
     *
     * @return array<int, self>
     */
    public static function rejectable(): array
    {
        return [...self::underReview(), ...self::verified()];
    }

    /**
     * The statuses of the requests in progress for the organizer: those with a holder, not closed.
     *
     * @return array<int, self>
     */
    public static function toProcess(): array
    {
        return [...self::underReview(), ...self::verified()];
    }

    /**
     * The human readable name of the status.
     */
    public function label(): string
    {
        return trans("licences.request_status.{$this->value}");
    }

    /**
     * Whether the requester can change the request: until the organizer verifies it.
     */
    public function isEditableByRequester(): bool
    {
        return in_array($this, [self::Draft, self::Submitted], true);
    }

    /**
     * Whether the request is over: emitted or rejected.
     */
    public function isClosed(): bool
    {
        return in_array($this, [self::Emitted, self::Rejected], true);
    }
}
