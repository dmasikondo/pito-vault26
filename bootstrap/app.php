<?php

use App\Http\Middleware\EnsureSecondFactor;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\StartPrivateSession;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(replace: [StartSession::class => StartPrivateSession::class], append: [SetLocale::class]);

        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'second-factor' => EnsureSecondFactor::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*')
                || ($request->routeIs('report.store', 'report.track.message', 'staff.push-subscriptions.*', 'staff.push.latest') && $request->expectsJson()),
        );
    })->create();
