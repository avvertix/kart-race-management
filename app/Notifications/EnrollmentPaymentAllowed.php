<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Tells the User the organizer gave the go-ahead to pay the Enrollment for a first licence, and how to pay.
 */
class EnrollmentPaymentAllowed extends AccountNotification
{
    /**
     * What was to pay when the go-ahead was given, in cents: the deposit when the option asks for one.
     */
    public int $dueNow;

    public function __construct(public Enrollment $enrollment)
    {
        $this->dueNow = $enrollment->dueNow();
    }

    public function type(): NotificationType
    {
        return NotificationType::EnrollmentPaymentAllowed;
    }

    public function toMail(User $notifiable): MailMessage
    {
        $driver = $this->enrollment->holder()?->fullName();
        $championship = $this->enrollment->championship->title;

        return $this->mailMessage()
            ->subject(__('You can now pay your enrollment'))
            ->line($driver === null
                ? __('The organizer gave the go-ahead: you can pay the enrollment in :championship.', ['championship' => $championship])
                : __('The organizer gave the go-ahead: you can pay the enrollment of :driver in :championship.', ['driver' => $driver, 'championship' => $championship]))
            ->line(__('To pay now: :amount.', ['amount' => $this->enrollment->currency->format($this->dueNow)]))
            ->line($this->bankTransferLine($this->enrollment->championship))
            ->line(__('Use the following text as the bank transfer reason:').' '.$this->enrollment->bankTransferReason())
            ->action(__('Upload the payment proof'), $this->openUrl());
    }

    /**
     * @return array{enrollment: string}
     */
    public function toArray(User $notifiable): array
    {
        return ['enrollment' => $this->enrollment->ulid];
    }
}
