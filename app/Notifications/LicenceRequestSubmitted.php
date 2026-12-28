<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Models\LicenceRequest;
use App\Models\LicenceRequestDocument;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Tells the organizers which Licence Requests have something new to check, all in one: sent at most once a day, see the
 * licence-requests:notify-organizers command.
 */
class LicenceRequestSubmitted extends AccountNotification
{
    /**
     * @param  array<int, string>  $licenceRequests  the ULIDs of the requests
     */
    public function __construct(public array $licenceRequests) {}

    public function type(): NotificationType
    {
        return NotificationType::LicenceRequestSubmitted;
    }

    public function toMail(User $notifiable): MailMessage
    {
        $licenceRequests = LicenceRequest::query()
            ->whereIn('ulid', $this->licenceRequests)
            ->with(['documents', 'changeRequests'])
            ->orderBy('submitted_at')
            ->get();

        $mail = $this->mailMessage()
            ->subject(trans_choice('{1} 1 licence request has something new to check|[2,*] :count licence requests have something new to check', count($this->licenceRequests)))
            ->line(__('Drivers added or changed these since the last email:'));

        $licenceRequests->each(fn (LicenceRequest $licenceRequest) => $mail->line('- '.$this->summary($licenceRequest)));

        return $mail
            ->lineIf($licenceRequests->contains(fn (LicenceRequest $licenceRequest): bool => $licenceRequest->isFirstLicence()), __('For a first licence get in touch with the driver, as extra steps may be needed.'))
            ->action(count($this->licenceRequests) === 1 ? __('Open the request') : __('Open the requests'), $this->openUrl());
    }

    /**
     * @return array{licence_requests: array<int, string>}
     */
    public function toArray(User $notifiable): array
    {
        return ['licence_requests' => $this->licenceRequests];
    }

    /**
     * Who the request is for and what waits to be checked in it.
     */
    private function summary(LicenceRequest $licenceRequest): string
    {
        $toCheck = $licenceRequest->documentsToCheck()
            ->map(fn (LicenceRequestDocument $document): string => $document->document->label())
            ->when($licenceRequest->hasDetailsToCheck(), fn ($labels) => $labels->prepend((string) __('Details')))
            ->unique()
            ->join(', ');

        return collect([
            $licenceRequest->displayName(),
            $licenceRequest->licenceTypeLabel(),
            $licenceRequest->isFirstLicence() ? (string) __('First licence') : null,
        ])->filter()->join(' · ').($toCheck === '' ? '' : ': '.$toCheck);
    }
}
