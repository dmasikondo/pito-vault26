<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.debug' => false]);

        Route::get('/_test/error/{code}', fn (int $code) => abort($code));
    }

    /**
     * @return array<string, array{int, string, string}>
     */
    public static function errorPages(): array
    {
        return [
            'unauthorized' => [401, 'Sign-in required', 'You need to sign in to view this page.'],
            'forbidden' => [403, 'Access restricted', "You don't have permission to access this resource. Please contact your system administrator if you believe this is an error."],
            'not found' => [404, 'Page not found', "The page you're looking for doesn't exist or has been moved."],
            'page expired' => [419, 'Page expired', 'Your session timed out for security reasons and nothing was submitted.'],
            'too many requests' => [429, 'Too many requests', "You've made too many requests in a short time."],
            'server error' => [500, 'Something went wrong', 'An unexpected error occurred on our side.'],
            'maintenance' => [503, 'Down for maintenance', 'PitoVault is briefly unavailable while we carry out maintenance.'],
            'payment required' => [402, "We couldn't complete that request", "Something about the request wasn't quite right"],
            'client error fallback' => [405, "We couldn't complete that request", "Something about the request wasn't quite right"],
            'server error fallback' => [502, 'Service temporarily unavailable', 'We ran into a problem on our side'],
        ];
    }

    #[DataProvider('errorPages')]
    public function test_error_pages_show_a_layered_message_and_a_way_home(int $code, string $headline, string $message): void
    {
        $this->get("/_test/error/{$code}")
            ->assertStatus($code)
            ->assertSee("Error {$code}")
            ->assertSee($headline)
            ->assertSee($message)
            ->assertSee('<svg class="scene"', escape: false)
            ->assertSee('href="'.route('home').'"', escape: false);
    }

    public function test_the_offline_page_is_self_contained_and_offers_a_retry(): void
    {
        // Each real request starts with a fresh Livewire state; earlier tests in this process must not leak into it.
        Livewire::flushState();

        $this->get(route('offline'))
            ->assertOk()
            ->assertSee('No connection')
            ->assertSee("You're offline")
            ->assertSee('Try again')
            ->assertSee('href="'.route('home').'"', escape: false)
            ->assertDontSee('Error')
            ->assertDontSee('<script', escape: false)
            ->assertDontSee('/build/assets/', escape: false);
    }

    public function test_an_unknown_url_shows_the_not_found_page(): void
    {
        $this->get('/this-page-does-not-exist')
            ->assertNotFound()
            ->assertSee('Page not found')
            ->assertSee('href="'.route('report.track').'"', escape: false);
    }
}
