<?php

namespace Tests\Feature\Auth;

use App\Enums\RoleEnum;
use App\Models\ReportAttachment;
use App\Models\User;
use App\Notifications\SecondFactorAddedNotification;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Passkeys\Events\PasskeyRegistered;
use Laravel\Passkeys\Passkey;
use Livewire\Livewire;
use Tests\TestCase;

class SecondFactorRequirementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        config(['pitovault.require_second_factor' => true]);
        Notification::fake();
    }

    private function admin(): User
    {
        return User::factory()->withRole(RoleEnum::ADMIN)->create();
    }

    private function addPasskey(User $user, string $name = 'Phone'): Passkey
    {
        return $user->passkeys()->create(['name' => $name, 'credential_id' => "credential-{$user->id}-{$name}", 'credential' => []]);
    }

    private function signInWithPassword(User $user, string $password = 'password'): TestResponse
    {
        return $this->post(route('login.store'), ['email' => $user->email, 'password' => $password]);
    }

    // ── The staff area ────────────────────────────────────────────────────

    public function test_staff_without_a_second_step_are_sent_to_set_one_up(): void
    {
        $this->actingAs($this->admin());

        foreach (['dashboard', 'staff.reports.index', 'staff.metrics', 'staff.users.index', 'case-assignment.edit'] as $route) {
            $this->get(route($route))->assertRedirect(route('security.edit'));
        }

        $this->get(route('profile.edit'))->assertOk();
        $this->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('security.edit'))
            ->assertOk()
            ->assertSee('Protect your account to continue');
    }

    public function test_evidence_cannot_be_downloaded_without_a_second_step(): void
    {
        $attachment = ReportAttachment::factory()->create();

        $this->actingAs($this->admin())
            ->get(route('staff.reports.attachments.show', [$attachment->report, $attachment]))
            ->assertRedirect(route('security.edit'));
    }

    public function test_json_requests_without_a_second_step_are_refused(): void
    {
        $this->actingAs($this->admin())->getJson(route('staff.push.latest'))->assertForbidden();
    }

    public function test_an_authenticator_app_or_a_passkey_opens_the_staff_area(): void
    {
        $withApp = User::factory()->withTwoFactor()->withRole(RoleEnum::ADMIN)->create();
        $withPasskey = $this->admin();
        $this->addPasskey($withPasskey);

        $this->actingAs($withApp)->get(route('dashboard'))->assertOk();
        $this->actingAs($withPasskey)->get(route('dashboard'))->assertOk();
    }

    public function test_an_unconfirmed_authenticator_app_does_not_count(): void
    {
        $user = User::factory()->withTwoFactor()->withRole(RoleEnum::ADMIN)->create(['two_factor_confirmed_at' => null]);

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('security.edit'));
    }

    public function test_nothing_changes_when_the_requirement_is_off(): void
    {
        config(['pitovault.require_second_factor' => false]);
        $user = $this->admin();
        $this->addPasskey($user);

        $this->actingAs($this->admin())->get(route('dashboard'))->assertOk();
        auth()->logout();
        $this->signInWithPassword($user)->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
    }

    // ── Pages that are already open ───────────────────────────────────────

    public function test_actions_on_an_open_page_stop_when_the_account_is_deactivated(): void
    {
        $user = User::factory()->withTwoFactor()->withRole(RoleEnum::ADMIN)->create();
        $this->actingAs($user);
        $snapshot = $this->openPageSnapshot(route('staff.integrity'));

        $this->callOpenPage($snapshot, 'runCheck')->assertOk();
        Livewire::flushState(); // as happens after every real request

        $user->deactivate();

        $this->assertNotSame(200, $this->callOpenPage($snapshot, 'runCheck')->getStatusCode());
        $this->assertGuest();
    }

    public function test_actions_on_an_open_page_stop_when_the_second_step_is_removed(): void
    {
        $user = User::factory()->withTwoFactor()->withRole(RoleEnum::ADMIN)->create();
        $this->actingAs($user);
        $snapshot = $this->openPageSnapshot(route('staff.integrity'));

        $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save();

        $this->assertNotSame(200, $this->callOpenPage($snapshot, 'runCheck')->getStatusCode());
    }

    private function openPageSnapshot(string $url): string
    {
        $html = $this->get($url)->assertOk()->getContent();

        return collect(preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches) ? $matches[1] : [])
            ->map(fn (string $snapshot): string => html_entity_decode($snapshot, ENT_QUOTES))
            ->first(fn (string $snapshot): bool => str_contains($snapshot, 'integrity'));
    }

    private function callOpenPage(string $snapshot, string $method): TestResponse
    {
        return $this->withHeader('X-Livewire', 'true')->postJson(Livewire::getUpdateUri(), [
            '_token' => csrf_token(),
            'components' => [[
                'snapshot' => $snapshot,
                'updates' => [],
                'calls' => [['path' => '', 'method' => $method, 'params' => []]],
            ]],
        ]);
    }

    // ── Signing in with a password ────────────────────────────────────────

    public function test_a_password_alone_does_not_open_an_account_that_has_only_a_passkey(): void
    {
        $user = $this->admin();
        $this->addPasskey($user);

        $this->signInWithPassword($user)
            ->assertSessionHasErrors(['email' => 'This account uses a passkey. Choose "Sign in with a passkey".']);

        $this->assertGuest();
    }

    public function test_a_wrong_password_does_not_reveal_that_the_account_uses_a_passkey(): void
    {
        $user = $this->admin();
        $this->addPasskey($user);

        $this->signInWithPassword($user, 'wrong')->assertSessionHasErrors(['email' => trans('auth.failed')]);
    }

    public function test_setting_up_after_signing_in_does_not_ask_for_the_password_again(): void
    {
        $this->signInWithPassword($this->admin())->assertRedirect(route('dashboard', absolute: false));

        $this->get(route('dashboard'))->assertRedirect(route('security.edit'));
        $this->get(route('security.edit'))->assertOk()->assertSee('Protect your account to continue');
    }

    public function test_an_account_with_both_is_asked_for_the_app_code(): void
    {
        $user = User::factory()->withTwoFactor()->withRole(RoleEnum::ADMIN)->create();
        $this->addPasskey($user);

        $this->signInWithPassword($user)->assertRedirect(route('two-factor.login'));
        $this->assertGuest();
    }

    // ── Removing a method ─────────────────────────────────────────────────

    public function test_the_last_second_step_cannot_be_removed(): void
    {
        $withApp = User::factory()->withTwoFactor()->create();
        Livewire::actingAs($withApp)->test('pages::settings.security')->call('disable')->assertSet('twoFactorEnabled', true);
        $this->assertTrue($withApp->fresh()->hasEnabledTwoFactorAuthentication());

        $withPasskey = User::factory()->create();
        $passkey = $this->addPasskey($withPasskey);
        Livewire::actingAs($withPasskey)->test('pages::settings.security')
            ->call('confirmDelete', $passkey->id)
            ->call('deletePasskey');
        $this->assertModelExists($passkey);
    }

    public function test_a_second_step_can_be_removed_when_another_remains(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $passkey = $this->addPasskey($user);

        Livewire::actingAs($user)->test('pages::settings.security')
            ->call('confirmDelete', $passkey->id)
            ->call('deletePasskey');

        $this->assertModelMissing($passkey);

        $this->addPasskey($user, 'Laptop');
        Livewire::actingAs($user)->test('pages::settings.security')->call('disable')->assertSet('twoFactorEnabled', false);
    }

    // ── Warning email ─────────────────────────────────────────────────────

    public function test_staff_are_emailed_when_a_second_step_is_added(): void
    {
        $user = User::factory()->create();

        event(new TwoFactorAuthenticationConfirmed($user));
        event(new PasskeyRegistered($user, $this->addPasskey($user)));

        Notification::assertSentToTimes($user, SecondFactorAddedNotification::class, 2);
        Notification::assertSentTo($user, fn (SecondFactorAddedNotification $notification): bool => $notification->isPasskey);
        Notification::assertSentTo($user, fn (SecondFactorAddedNotification $notification): bool => ! $notification->isPasskey);
    }
}
