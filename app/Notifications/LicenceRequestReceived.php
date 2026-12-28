<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Models\LicenceRequest;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Tells the applicant that nothing is missing from their Licence Request, the first time it happens.
 */
class LicenceRequestReceived extends AccountNotification
{
    public function __construct(public LicenceRequest $licenceRequest) {}

    public function type(): NotificationType
    {
        return NotificationType::LicenceRequestReceived;
    }

    public function toMail(User $notifiable): MailMessage
    {
        return $this->mailMessage()
            ->subject(__('Your licence request is complete'))
            ->line(__('We have everything for the licence request of :holder (:type).', $this->describe($this->licenceRequest)))
            ->line(__('The organizer checks it and tells you if anything needs to be fixed.'))
            ->lineIf($this->licenceRequest->isFirstLicence(), __('The organizer will get in touch with you, as extra steps may be needed.'))
            ->action(__('View the request'), $this->openUrl());
    }

    /**
     * @return array{licence_request: string}
     */
    public function toArray(User $notifiable): array
    {
        return ['licence_request' => $this->licenceRequest->ulid];
    }
}
