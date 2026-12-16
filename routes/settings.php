<?php

use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'active'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Route::livewire('settings/profile', 'pages::settings.profile')->name('profile.edit');
});

Route::middleware(['auth', 'verified', 'active'])->group(function () {
    Route::middleware('second-factor')->group(function () {
        Route::livewire('settings/appearance', 'pages::settings.appearance')->name('appearance.edit');
        Route::livewire('settings/notifications', 'pages::settings.notifications')->name('notifications.edit');

        // Organisation-wide settings — admins only (checked on the page)
        Route::livewire('settings/case-assignment', 'pages::settings.case-assignment')->name('case-assignment.edit');
    });

    // Stays open without a second sign-in step, because it is where one is set up
    Route::livewire('settings/security', 'pages::settings.security')
        ->middleware([
            'password.confirm',
        ])
        ->name('security.edit');
});
