<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Notifications\Contracts\HasPushText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What a staff device shows after an empty push wakes it: a generic line for
 * the newest unread notification and a link that opens it. Pushes carry no
 * content, so this is fetched with the staff member's own signed-in session.
 */
class LatestPushController extends Controller
{
    public const FALLBACK_TEXT = 'You have a new notification.';

    public function __invoke(Request $request): JsonResponse
    {
        $notification = $request->user()->unreadNotifications()->first();
        $type = $notification?->type;

        $payload = [
            'title' => config('app.name', 'PitoVault'),
            'body' => $notification !== null && is_string($type) && is_subclass_of($type, HasPushText::class)
                ? $type::pushText($notification->data)
                : self::FALLBACK_TEXT,
            'url' => $notification !== null
                ? route('staff.notifications.show', $notification->id)
                : route('staff.notifications.index'),
            'tag' => $notification?->id ?? 'pitovault',
        ];

        return response()->json($payload)->header('Cache-Control', 'no-store, private');
    }
}
