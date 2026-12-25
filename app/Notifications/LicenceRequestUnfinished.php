<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\EnrollmentStatus;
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
        $holder = $this->licenceRequest->holder?->fullName();
        $toDo = $this->licenceRequest->toDoLabels();
        $hasComments = ! $this->licenceRequest->hasResolvedAllChanges();

        $mail = $this->mailMessage()
            ->subject(__('Your licence request is not finished'))
            ->line(match (true) {
                $hasComments => __('The organizer commented on the licence request of :holder and waits for your changes.', ['holder' => $holder]),
                $holder !== null => __('Something is still missing from the licence request of :holder.', ['holder' => $holder]),
                default => __('You started a licence request, but the driver\'s details are still missing.'),
            });

        $this->licenceRequest->enrollments()->where('status', EnrollmentStatus::Submitted)->with('championship')->get()
            ->each(fn (Enrollment $enrollment) => $mail->line(__('This licence is needed for the enrollment in :championship.', ['championship' => $enrollment->championship->title])));

        return $mail
            ->lineIf($toDo !== [], $hasComments
                ? __('Still to fix or add: :items.', ['items' => implode(', ', $toDo)])
                : __('Still missing: :items.', ['items' => implode(', ', $toDo)]))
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
