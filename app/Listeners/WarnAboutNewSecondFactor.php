<?php

namespace App\Listeners;

use App\Models\User;
use App\Notifications\SecondFactorAddedNotification;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Passkeys\Events\PasskeyRegistered;
use Throwable;

class WarnAboutNewSecondFactor
{
    /**
     * Email the staff member. A mail failure is logged, not shown, because
     * the new sign-in method is already saved.
     */
    public function handle(TwoFactorAuthenticationConfirmed|PasskeyRegistered $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        try {
            $event->user->notify(new SecondFactorAddedNotification($event instanceof PasskeyRegistered));
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
