<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent when an administrator resets a staff member's sign-in, with a link to
 * choose a new password. An authenticator app or passkey is added afterwards.
 */
class StaffSignInResetNotification extends Notification
{
    use Queueable;

    public function __construct(public string $token) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);

        $expiresInMinutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject('Your '.config('app.name').' sign-in was reset')
            ->greeting('Hello '.$notifiable->first_name.',')
            ->line('Your '.config('app.name').' sign-in was reset. You have been signed out, and your old password, authenticator app and passkeys no longer work.')
            ->line('Choose a new password, then set up an authenticator app or a passkey again.')
            ->action('Set your password', $url)
            ->line("This link expires in {$expiresInMinutes} minutes. Ask an administrator to resend it if it expires.")
            ->line('If you did not ask for this, contact your system administrator immediately.');
    }
}
