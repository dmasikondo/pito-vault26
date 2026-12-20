<?php

namespace App\Http\Middleware;

use App\Support\Locales;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shows the reporting pages in the visitor's language: the one they chose
 * from the language menu, else their browser's language when PitoVault has
 * it, else APP_LOCALE. The choice is kept in the session only, so it leaves
 * no longer-lived trace on a shared phone.
 *
 * Only the public reporting pages are translated so far. The staff area keeps
 * APP_LOCALE until it has translations of its own.
 */
class SetLocale
{
    /**
     * @var list<string>
     */
    public const TRANSLATED_ROUTES = ['home', 'offline.home', 'report.*', 'language.update'];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs(...self::TRANSLATED_ROUTES)) {
            $locale = Locales::chosenFor($request);

            App::setLocale($locale);
            Carbon::setLocale($locale);
        }

        return $next($request);
    }
}
