<?php

namespace App\Notifications;

use App\Notifications\Channels\PushChannel;
use App\Notifications\Contracts\HasPushText;
use Illuminate\Notifications\Notification;

/**
 * Sent from the Notifications settings page so staff can check that push
 * notifications reach their device. Sent straight away, not queued.
 */
class TestPushNotification extends Notification implements HasPushText
{
    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', PushChannel::class];
    }

    /**
     * @return array{message: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'message' => 'Test notification: push notifications are working on your devices.',
        ];
    }

    public static function pushText(array $data): string
    {
        return 'Push notifications are working on this device.';
    }
}
