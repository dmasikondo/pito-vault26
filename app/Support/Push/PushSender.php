<?php

namespace App\Support\Push;

use App\Models\PushSubscription;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends an empty push to a browser. The push only wakes PitoVault's service
 * worker, which then fetches the notification from PitoVault while signed
 * in, so nothing about a case passes through the browser maker's push service.
 */
class PushSender
{
    /**
     * How long the push service should keep trying to deliver, in seconds.
     */
    private const TIME_TO_LIVE = 3600;

    public function __construct(private readonly ?VapidToken $vapid) {}

    public function isConfigured(): bool
    {
        return $this->vapid !== null;
    }

    /**
     * Wake the browser behind the subscription. Never throws: a push problem
     * must not stop the in-app notification or the email.
     */
    public function ping(PushSubscription $subscription): bool
    {
        if ($this->vapid === null) {
            return false;
        }

        try {
            $response = Http::timeout(10)
                ->withHeaders([
                    'Authorization' => $this->vapid->header($subscription->endpoint),
                    'TTL' => (string) self::TIME_TO_LIVE,
                    'Urgency' => 'high',
                ])
                ->withBody('', 'application/octet-stream')
                ->post($subscription->endpoint);
        } catch (Throwable $exception) {
            Log::warning('Push notification could not be sent.', ['error' => $exception->getMessage()]);

            return false;
        }

        // The browser unsubscribed or the subscription expired: forget it.
        if (in_array($response->status(), [404, 410], strict: true)) {
            $subscription->delete();

            return false;
        }

        if ($response->failed()) {
            Log::warning('Push service refused a notification.', ['status' => $response->status()]);

            return false;
        }

        return true;
    }
}
