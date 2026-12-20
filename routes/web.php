<?php

use App\Http\Controllers\HelpController;
use App\Http\Controllers\LanguageController;
use App\Http\Controllers\Report\ReportController;
use App\Http\Controllers\Staff\LatestPushController;
use App\Http\Controllers\Staff\MetricsExportController;
use App\Http\Controllers\Staff\NotificationController;
use App\Http\Controllers\Staff\PushSubscriptionController;
use App\Http\Controllers\Staff\ReportAttachmentController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');
Route::post('language', [LanguageController::class, 'update'])->middleware('throttle:30,1')->name('language.update');

// Cached by the service worker (public/sw.js) and shown when the device is offline.
// offline/home is a copy of the homepage without the tracking form or session tokens.
Route::view('offline', 'errors.offline')->name('offline');
Route::view('offline/home', 'welcome', ['offlineCopy' => true])->name('offline.home');

// ── Anonymous report submission (no auth) ─────────────────────────────────────
Route::prefix('report')->name('report.')->group(function () {
    Route::get('submit', [ReportController::class, 'create'])->name('create');
    Route::post('submit', [ReportController::class, 'store'])->middleware('throttle:report-submit')->name('store');
    Route::get('submitted/{token}', [ReportController::class, 'submitted'])->middleware('throttle:report-token')->name('submitted');
    Route::get('track', [ReportController::class, 'trackForm'])->name('track');
    Route::post('track', [ReportController::class, 'track'])->middleware('throttle:report-token')->name('track.submit');
    // Opening this address directly, e.g. by reloading from the address bar, starts again at the token form.
    Route::get('track/messages', [ReportController::class, 'trackForm']);
    Route::post('track/messages', [ReportController::class, 'message'])->middleware('throttle:report-token')->name('track.message');
    // Polled by an open tracking page; it carries the token and proof in the body, never the address.
    Route::post('track/messages/latest', [ReportController::class, 'latestMessages'])->middleware('throttle:report-token')->name('track.messages.latest');
});

// ── Authenticated staff area ──────────────────────────────────────────────────
Route::livewire('help/ask', 'pages::help.ask')->name('help.ask');

// ── Help guides from docs/ (served here because some networks block GitHub Pages) ──
Route::get('help/assets/{path}', [HelpController::class, 'asset'])->where('path', '(img|screenshots)/[A-Za-z0-9_-]+\\.(png|svg)')->name('help.asset');
Route::get('help/{page?}', [HelpController::class, 'show'])->where('page', '[a-z0-9-]+(/[a-z0-9-]+)?')->name('help.show');

Route::middleware(['auth', 'verified', 'active', 'second-factor'])->group(function () {
    Route::livewire('dashboard', 'pages::dashboard')->name('dashboard');

    Route::prefix('staff')->name('staff.')->group(function () {
        // Case handling — supervisors see all cases, investigators their own
        Route::livewire('reports', 'pages::staff.reports.index')->name('reports.index');
        Route::livewire('reports/{report}', 'pages::staff.reports.show')->name('reports.show');
        Route::get('reports/{report}/attachments/{attachment}', [ReportAttachmentController::class, 'show'])
            ->scopeBindings()
            ->name('reports.attachments.show');

        // Metrics — organisation for admins, team for supervisors, own cases for investigators
        Route::livewire('metrics', 'pages::staff.metrics.index')->name('metrics');
        Route::get('metrics/export/{section}', MetricsExportController::class)
            ->whereIn('section', MetricsExportController::SECTIONS)
            ->name('metrics.export');

        // Notifications — every staff member's own
        Route::livewire('notifications', 'pages::staff.notifications.index')->name('notifications.index');
        Route::get('notifications/{notification}', [NotificationController::class, 'show'])->name('notifications.show');

        // Push notifications — this browser's subscription, and the text a woken device shows
        Route::post('push-subscriptions', [PushSubscriptionController::class, 'store'])->name('push-subscriptions.store');
        Route::delete('push-subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push-subscriptions.destroy');
        Route::get('push/latest', LatestPushController::class)->name('push.latest');

        // Staff account management — superadmins and admins
        Route::livewire('users', 'pages::staff.users.index')->name('users.index');
        Route::livewire('users/create', 'pages::staff.users.create')->name('users.create');

        // Staff profiles — admins, a supervisor for their team, and everyone for themselves
        Route::livewire('users/{user}', 'pages::staff.users.show')->name('users.show');
        Route::livewire('users/{user}/edit', 'pages::staff.users.edit')->name('users.edit');

        // Supervisor teams — superadmins and admins
        Route::livewire('teams', 'pages::staff.teams.index')->name('teams.index');

        // Tamper-evident record checks — superadmins and admins
        Route::livewire('integrity', 'pages::staff.integrity.index')->name('integrity');
    });
});

require __DIR__.'/settings.php';
