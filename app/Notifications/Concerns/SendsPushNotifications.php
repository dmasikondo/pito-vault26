<?php

namespace App\Notifications\Concerns;

use App\Models\User;
use App\Notifications\Channels\PushChannel;
use App\Support\Push\PushSender;

/**
 * Adds the push channel for staff who turned on push notifications on at
 * least one device. The class using this must also implement
 * HasPushText, which gives the line shown on the device.
 */
trait SendsPushNotifications
{
    /**
     * @param  array<int, string>  $channels
     * @return array<int, string>
     */
    protected function withPush(object $notifiable, array $channels): array
    {
        $wantsPush = $notifiable instanceof User
            && $notifiable->is_active
            && app(PushSender::class)->isConfigured()
            && $notifiable->pushSubscriptions()->exists();

        return $wantsPush ? [...$channels, PushChannel::class] : $channels;
    }
}
