<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\EnrollmentStatus;
use App\Enums\NotificationType;
use App\Models\Enrollment;
use App\Models\LicenceRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Reminds the applicant of their requests with something missing or to fix, all in one: sent at most every
 * LicenceRequest::REMINDER_INTERVAL_DAYS days, see the licence-requests:remind-unfinished command.
 */
class LicenceRequestUnfinished extends AccountNotification
{
    /**
     * @param  array<int, string>  $licenceRequests  the ULIDs of the requests
     */
    public function __construct(public array $licenceRequests) {}

    public function type(): NotificationType
    {
        return NotificationType::LicenceRequestUnfinished;
    }

    public function toMail(User $notifiable): MailMessage
    {
        $licenceRequests = LicenceRequest::query()
            ->whereIn('ulid', $this->licenceRequests)
            ->with(['documents', 'changeRequests', 'enrollments.championship'])
            ->orderBy('id')
            ->get();

        return $licenceRequests->count() === 1
            ? $this->mailAboutOne($licenceRequests->sole())
            : $this->mailAboutSeveral($licenceRequests);
    }

    /**
     * @return array{licence_request: string}|array{licence_requests: array<int, string>}
     */
    public function toArray(User $notifiable): array
    {
        return count($this->licenceRequests) === 1
            ? ['licence_request' => $this->licenceRequests[0]]
            : ['licence_requests' => $this->licenceRequests];
    }

    private function mailAboutOne(LicenceRequest $licenceRequest): MailMessage
    {
        $holder = $licenceRequest->holder?->fullName();
        $toDo = $licenceRequest->toDoLabels();
        $hasComments = ! $licenceRequest->hasResolvedAllChanges();

        $mail = $this->mailMessage()
            ->subject(__('Your licence request is not finished'))
            ->line(match (true) {
                $hasComments => __('The organizer commented on the licence request of :holder and waits for your changes.', ['holder' => $holder]),
                $holder !== null => __('Something is still missing from the licence request of :holder.', ['holder' => $holder]),
                default => __('You started a licence request, but the driver\'s details are still missing.'),
            });

        $licenceRequest->enrollments->where('status', EnrollmentStatus::Submitted)
            ->each(fn (Enrollment $enrollment) => $mail->line(__('This licence is needed for the enrollment in :championship.', ['championship' => $enrollment->championship->title])));

        return $mail
            ->lineIf($toDo !== [], $hasComments
                ? __('Still to fix or add: :items.', ['items' => implode(', ', $toDo)])
                : __('Still missing: :items.', ['items' => implode(', ', $toDo)]))
            ->action(__('Continue the request'), $this->openUrl());
    }

    /**
     * @param  Collection<int, LicenceRequest>  $licenceRequests
     */
    private function mailAboutSeveral(Collection $licenceRequests): MailMessage
    {
        $mail = $this->mailMessage()
            ->subject(__('Your licence requests are not finished'))
            ->line(__('Something is still missing, or to fix, in these licence requests:'));

        $licenceRequests->each(fn (LicenceRequest $licenceRequest) => $mail->line('- '.$this->summary($licenceRequest)));

        return $mail->action(__('Go to my licences'), $this->openUrl());
    }

    /**
     * Who the request is for, the championships waiting for it and what is still to do.
     */
    private function summary(LicenceRequest $licenceRequest): string
    {
        $championships = $licenceRequest->enrollments->where('status', EnrollmentStatus::Submitted)
            ->map(fn (Enrollment $enrollment): string => $enrollment->championship->title);

        return collect([$licenceRequest->displayName(), ...$championships])->join(' · ').': '.implode(', ', $licenceRequest->toDoLabels());
    }
}
