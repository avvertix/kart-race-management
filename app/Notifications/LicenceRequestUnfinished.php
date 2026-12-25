<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\EnrollmentStatus;
use App\Enums\LicenceRequestStatus;
use App\Enums\NotificationType;
use App\Models\Enrollment;
use App\Models\LicenceRequest;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Reminds the applicant of a request never sent, or with changes still to make, and what is missing.
 */
class LicenceRequestUnfinished extends AccountNotification
{
    public function __construct(public LicenceRequest $licenceRequest) {}

    public function type(): NotificationType
    {
        return NotificationType::LicenceRequestUnfinished;
    }

    public function toMail(User $notifiable): MailMessage
    {
        $isDraft = $this->licenceRequest->status === LicenceRequestStatus::Draft;
        $holder = $this->licenceRequest->holder?->fullName();
        $toDo = $this->licenceRequest->toDoLabels();

        $mail = $this->mailMessage()
            ->subject(__('Your licence request is not finished'))
            ->line(match (true) {
                ! $isDraft => __('The organizer asked for changes to the licence request of :holder and waits for you to send it back.', ['holder' => $holder]),
                $holder !== null => __('You started a licence request for :holder but did not send it yet. The organizer starts checking it once you send it.', ['holder' => $holder]),
                default => __('You started a licence request but did not send it yet. The organizer starts checking it once you send it.'),
            });

        $this->licenceRequest->enrollments()->where('status', EnrollmentStatus::Submitted)->with('championship')->get()
            ->each(fn (Enrollment $enrollment) => $mail->line(__('This licence is needed for the enrollment in :championship.', ['championship' => $enrollment->championship->title])));

        return $mail
            ->line(match (true) {
                $toDo === [] => __('Everything is there: review the request and send it.'),
                $isDraft => __('Still missing: :items.', ['items' => implode(', ', $toDo)]),
                default => __('Still to fix: :items.', ['items' => implode(', ', $toDo)]),
            })
            ->action(__('Continue the request'), $this->openUrl());
    }

    /**
     * @return array{licence_request: string}
     */
    public function toArray(User $notifiable): array
    {
        return ['licence_request' => $this->licenceRequest->ulid];
    }
}
