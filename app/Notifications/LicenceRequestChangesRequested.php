<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Models\LicenceRequest;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Tells the applicant the organizer commented on the request and asks to fix it. The comments are read on the request.
 */
class LicenceRequestChangesRequested extends AccountNotification
{
    public function __construct(public LicenceRequest $licenceRequest) {}

    public function type(): NotificationType
    {
        return NotificationType::LicenceRequestChangesRequested;
    }

    public function toMail(User $notifiable): MailMessage
    {
        $mail = $this->mailMessage()
            ->subject(__('Your licence request needs changes'))
            ->line(__('The organizer commented on the licence request of :holder (:type) and asks you to make changes.', $this->describe($this->licenceRequest)));

        $this->licenceRequest->openComments()->each(fn (string $comment) => $mail->line('- '.$comment));

        return $mail
            ->action(__('See the comments'), $this->openUrl())
            ->line(__('There is nothing to send again: the organizer sees each change as you make it.'));
    }

    /**
     * @return array{licence_request: string}
     */
    public function toArray(User $notifiable): array
    {
        return ['licence_request' => $this->licenceRequest->ulid];
    }
}
