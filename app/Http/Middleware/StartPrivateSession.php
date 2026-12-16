<?php

namespace App\Http\Middleware;

use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;

/**
 * Laravel remembers the last page each visitor opened. The address of the
 * confirmation page contains the tracking token, so that page is never
 * remembered: a session must not show which report a visitor sent.
 */
class StartPrivateSession extends StartSession
{
    /**
     * @param  Session  $session
     */
    protected function storeCurrentUrl(Request $request, $session): void
    {
        if ($request->routeIs('report.submitted')) {
            return;
        }

        parent::storeCurrentUrl($request, $session);
    }
}
