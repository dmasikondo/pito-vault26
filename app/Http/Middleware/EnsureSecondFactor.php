<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSecondFactor
{
    /**
     * Keep staff out of the staff area until their account has an
     * authenticator app or a passkey, so a password alone is never enough.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->needsSecondFactor()) {
            if ($request->expectsJson()) {
                abort(Response::HTTP_FORBIDDEN, __('Set up an authenticator app or a passkey first.'));
            }

            return redirect()->route('security.edit');
        }

        return $next($request);
    }
}
