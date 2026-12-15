<?php

namespace App\Notifications\Contracts;

/**
 * A notification that can be shown as a push notification on a staff device.
 *
 * The text can appear on a lock screen, so it names only the kind of event:
 * never a case reference, subject, description or tracking token.
 */
interface HasPushText
{
    /**
     * @param  array<string, mixed>  $data  The stored in-app notification data.
     */
    public static function pushText(array $data): string;
}
