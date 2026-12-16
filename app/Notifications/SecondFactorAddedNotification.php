<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a staff member that a new way to sign in was added to their account,
 * so they notice if someone else who knows their password did it.
 */
class SecondFactorAddedNotification extends Notification
{
    use Queueable;

    public function __construct(public bool $isPasskey) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('New sign-in method on your '.config('app.name').' account')
            ->greeting('Hello '.$notifiable->first_name.',')
            ->line($this->isPasskey
                ? 'A passkey was added to your '.config('app.name').' staff account.'
                : 'An authenticator app was set up for your '.config('app.name').' staff account.')
            ->line('If this was you, there is nothing to do.')
            ->line('If it was not you, someone may know your password. Contact your system administrator immediately and ask them to reset your sign-in.');
    }
}
