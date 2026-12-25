<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Spatie\OneTimePasswords\Notifications\OneTimePasswordNotification;

/**
 * The one-time code to sign in or confirm the email address, in the User's language. Queued, so that asking for a code
 * takes the same time whether or not the address has an account.
 */
class OneTimeCode extends OneTimePasswordNotification implements ShouldQueueAfterCommit
{
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->subject())
            ->greeting(__('Your code'))
            ->line(__('Enter this code on the page where you asked for it:'))
            ->line('**'.$this->oneTimePassword->password.'**')
            ->line(__('It lasts :minutes minutes and works once.', ['minutes' => config('one-time-passwords.default_expires_in_minutes')]))
            ->line(__('Don\'t share it with anyone. If you didn\'t ask for it, ignore this email.'));
    }

    public function subject(): string
    {
        return __(':code is your code for :app', ['code' => $this->oneTimePassword->password, 'app' => config('app.name')]);
    }
}
