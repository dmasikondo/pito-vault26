<?php

namespace Tests\Feature;

use App\Enums\ReportCategoryEnum;
use App\Enums\RoleEnum;
use App\Models\User;
use App\Support\Locales;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_reporting_pages_follow_the_browsers_language(): void
    {
        $this->withHeader('Accept-Language', 'fr-FR,fr;q=0.9,en;q=0.8')
            ->get(route('home'))
            ->assertOk()
            ->assertSee('<html lang="fr">', false)
            ->assertSee('Faire un signalement')
            ->assertDontSee('Speak up about wrongdoing, safely.');
    }

    public function test_a_regional_browser_language_gets_the_matching_translation(): void
    {
        $this->withHeader('Accept-Language', 'pt-BR')
            ->get(route('report.track'))
            ->assertOk()
            ->assertSee('Acompanhe a sua denúncia');
    }

    public function test_an_unsupported_browser_language_falls_back_to_english(): void
    {
        $this->withHeader('Accept-Language', 'de-DE,de;q=0.9')
            ->get(route('home'))
            ->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSee('Speak up about wrongdoing, safely.');
    }

    public function test_a_visitor_chooses_a_language_and_it_is_kept_for_the_next_page(): void
    {
        $this->from(route('report.track'))
            ->post(route('language.update'), ['locale' => 'es'])
            ->assertRedirect(route('report.track'))
            ->assertSessionHas(Locales::SESSION_KEY, 'es');

        $this->withHeader('Accept-Language', 'fr')
            ->get(route('report.create'))
            ->assertOk()
            ->assertSee('Hacer una denuncia')
            ->assertSee(__(ReportCategoryEnum::FRAUD->label(), [], 'es'));
    }

    public function test_an_unknown_language_is_rejected(): void
    {
        $this->post(route('language.update'), ['locale' => 'xx'])
            ->assertSessionHasErrors('locale')
            ->assertSessionMissing(Locales::SESSION_KEY);
    }

    public function test_choosing_a_language_never_redirects_to_another_site(): void
    {
        $this->from('https://evil.example/phish')
            ->post(route('language.update'), ['locale' => 'fr'])
            ->assertRedirect(route('home'));
    }

    public function test_a_draft_translation_says_it_is_a_draft(): void
    {
        $this->withSession([Locales::SESSION_KEY => 'sn'])
            ->get(route('home'))
            ->assertOk()
            ->assertSee('This translation is a draft and is still being checked.');

        $this->withSession([Locales::SESSION_KEY => 'fr'])
            ->get(route('home'))
            ->assertOk()
            ->assertDontSee('This translation is a draft and is still being checked.');
    }

    public function test_report_form_errors_are_shown_in_the_chosen_language(): void
    {
        $this->withSession([Locales::SESSION_KEY => 'pt'])
            ->post(route('report.track.submit'), ['token' => ''])
            ->assertSessionHasErrors(['token' => 'O campo código de acompanhamento é obrigatório.']);
    }

    public function test_the_staff_area_stays_in_the_default_language(): void
    {
        $this->seed(RoleSeeder::class);

        $this->actingAs(User::factory()->withRole(RoleEnum::ADMIN)->create())
            ->withSession([Locales::SESSION_KEY => 'fr'])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('<html lang="en"', false);
    }

    public function test_staff_notifications_are_written_in_the_default_language(): void
    {
        $this->assertSame(config('app.locale'), User::factory()->make()->preferredLocale());
    }
}
