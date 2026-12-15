<?php

namespace Tests\Feature;

use App\Models\Report;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class HomepageTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_renders_the_three_main_actions(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('PitoVault')
            ->assertSee('href="'.route('report.create').'"', escape: false)
            ->assertSee('href="'.route('report.track').'"', escape: false)
            ->assertSee('href="'.route('login').'"', escape: false)
            ->assertSee('action="'.route('report.track.submit').'"', escape: false);
    }

    public function test_footer_links_to_the_configured_help_site(): void
    {
        config(['pitovault.docs_url' => 'https://help.example.org/']);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('href="https://help.example.org/"', escape: false);
    }

    public function test_homepage_shows_the_configured_onion_address(): void
    {
        config(['pitovault.onion_url' => 'http://pitovaultexampleonionaddress.onion']);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('http://pitovaultexampleonionaddress.onion');
    }

    public function test_homepage_falls_back_to_generic_tor_instructions_without_an_onion_address(): void
    {
        config(['pitovault.onion_url' => null]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('using the address published by your organisation');
    }

    public function test_quick_track_form_shows_the_status_for_a_valid_token(): void
    {
        $report = Report::factory()->create();

        $this->post(route('report.track.submit'), ['token' => $report->tracking_token])
            ->assertOk()
            ->assertViewIs('report.status');
    }

    public function test_unknown_token_from_the_homepage_returns_to_the_homepage_with_an_error(): void
    {
        $this->from(route('home'))
            ->post(route('report.track.submit'), ['token' => 'AAAAAAAA-BBBBBBBB'])
            ->assertRedirect(route('home'));

        $this->get(route('home'))
            ->assertSee('No report found with that tracking token. Please check and try again.');
    }

    public function test_the_offline_copy_of_the_homepage_holds_no_form_tokens_or_scripts(): void
    {
        $this->from(route('home'))
            ->post(route('report.track.submit'), ['token' => 'AAAAAAAA-BBBBBBBB']);

        // Each real request starts with a fresh Livewire state; earlier requests in this test must not leak into it.
        Livewire::flushState();

        $this->get(route('offline.home'))
            ->assertOk()
            ->assertSee("You're offline. This is a saved copy of the homepage.", escape: false)
            ->assertSee('Tracking needs an internet connection.')
            ->assertSee('href="'.route('report.create').'"', escape: false)
            ->assertDontSee('AAAAAAAA-BBBBBBBB')
            ->assertDontSee('action="'.route('report.track.submit').'"', escape: false)
            ->assertDontSee('name="_token"', escape: false)
            ->assertDontSee('data-csrf', escape: false)
            ->assertDontSee('livewire.js', escape: false)
            ->assertDontSee('flux.js', escape: false);
    }

    public function test_the_live_homepage_has_no_offline_notice(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('This is a saved copy of the homepage.');
    }
}
