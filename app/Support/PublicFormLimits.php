<?php

namespace App\Support;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Cache\RateLimiting\Unlimited;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Limits on sending reports and trying tracking tokens. Deliberately generous
 * and per connection: an office or a mobile network can share one address, and
 * a site-wide limit would let an attacker silence every reporter.
 */
class PublicFormLimits
{
    public static function register(): void
    {
        RateLimiter::for('report-submit', self::submitting(...));
        RateLimiter::for('report-token', self::lookingUpToken(...));
    }

    /**
     * Only saved reports count, so mistakes in the form use nothing up.
     */
    private static function submitting(Request $request): Limit
    {
        $visitor = VisitorKey::for($request);

        return Limit::perHour(self::allowance('reports_per_hour', $visitor))
            ->by($visitor->key)
            ->after(fn (Response $response): bool => $response->isSuccessful()
                || str_contains((string) $response->headers->get('Location'), '/report/submitted/'));
    }

    /**
     * Only wrong tokens count. Someone who has just sent a report arrives with a
     * signed link and is never stopped, because they could not see their token again.
     * The same goes for someone using the forms on their own tracking page.
     */
    private static function lookingUpToken(Request $request): Limit|Unlimited
    {
        if ($request->routeIs('report.submitted') ? $request->hasValidRelativeSignature() : self::hasValidProof($request)) {
            return Limit::none();
        }

        $visitor = VisitorKey::for($request);

        $limit = Limit::perMinutes(10, self::allowance('wrong_tokens', $visitor))
            ->by($visitor->key)
            ->after(fn (Response $response): bool => $response->isRedirection() || $response->isNotFound());

        return $request->routeIs('report.submitted')
            ? $limit
            : $limit->response(self::tooManyWrongTokens(...));
    }

    /**
     * Placed in the forms on a tracking page to show the visitor already entered
     * this token correctly. It is worth nothing without the token itself.
     */
    public static function proofFor(string $token): string
    {
        return hash_hmac('sha256', 'tracking-page:'.$token, (string) config('app.key'));
    }

    /**
     * Whether the request carries a token and the proof that its tracking page placed beside it.
     */
    public static function hasValidProof(Request $request): bool
    {
        $token = $request->input('token');
        $proof = $request->input('proof');

        return is_string($token) && is_string($proof) && hash_equals(self::proofFor($token), $proof);
    }

    /**
     * @param  array<string, int>  $headers
     */
    private static function tooManyWrongTokens(Request $request, array $headers): RedirectResponse
    {
        $minutes = max(1, (int) ceil($headers['Retry-After'] / 60));

        return redirect()->route('report.track')->withErrors([
            'token' => "Too many wrong tokens have been entered from your connection. Try again in about {$minutes} ".str('minute')->plural($minutes).'.',
        ]);
    }

    private static function allowance(string $limit, VisitorKey $visitor): int
    {
        return max(1, (int) config('pitovault.limits.'.($visitor->isShared ? 'shared_' : '').$limit));
    }
}
