<?php

namespace App\Notifications\Channels;

use App\Models\User;
use App\Support\Push\PushSender;
use Illuminate\Notifications\Notification;

/**
 * Wakes every browser where the staff member turned on push notifications.
 * The text itself is fetched by the browser from staff/push/latest.
 */
class PushChannel
{
    public function __construct(private readonly PushSender $sender) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! $notifiable instanceof User || ! $this->sender->isConfigured()) {
            return;
        }

        $notifiable->pushSubscriptions()->each(fn ($subscription) => $this->sender->ping($subscription));
    }
}
