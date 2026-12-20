<?php

namespace Tests\Feature\Staff;

use App\Enums\RoleEnum;
use App\Models\User;
use App\Notifications\StaffSignInResetNotification;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class ResetSignInTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Notification::fake();
    }

    private function staff(RoleEnum $role): User
    {
        $user = User::factory()->withTwoFactor()->withRole($role)->create(['last_login_at' => now()->subDay()]);
        $user->passkeys()->create(['name' => 'Phone', 'credential_id' => "credential-{$user->id}", 'credential' => []]);

        return $user;
    }

    public function test_an_admin_resets_the_sign_in_of_an_investigator(): void
    {
        config(['session.driver' => 'database']);
        $admin = $this->staff(RoleEnum::ADMIN);
        $investigator = $this->staff(RoleEnum::INVESTIGATOR);
        DB::table('sessions')->insert(['id' => 'open', 'user_id' => $investigator->id, 'payload' => '', 'last_activity' => time()]);

        Livewire::actingAs($admin)->test('pages::staff.users.show', ['user' => $investigator])
            ->assertSee('Reset sign-in')
            ->call('confirmAccountAction', 'reset', $investigator->uuid)
            ->assertSee('Reset sign-in for '.$investigator->full_name.'?')
            ->call('performAccountAction')
            ->assertSee('Set up → Reset');

        $investigator->refresh();
        $this->assertFalse($investigator->hasSecondFactor());
        $this->assertFalse(Hash::check('password', $investigator->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'open']);
        $this->assertDatabaseHas('staff_activities', ['user_id' => $investigator->id, 'actor_id' => $admin->id, 'field' => 'sign_in']);
        Notification::assertSentTo($investigator, StaffSignInResetNotification::class);
    }

    public function test_only_people_who_may_edit_an_account_can_reset_it(): void
    {
        $admin = $this->staff(RoleEnum::ADMIN);
        $supervisor = $this->staff(RoleEnum::SUPERVISOR);
        $teamMember = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create(['supervisor_id' => $supervisor->id]);

        foreach ([
            [$admin, $this->staff(RoleEnum::ADMIN)],
            [$admin, $this->staff(RoleEnum::SUPERADMIN)],
            [$admin, $admin],
            [$supervisor, $teamMember],
        ] as [$actor, $target]) {
            Livewire::actingAs($actor)->test('pages::staff.users.show', ['user' => $target])
                ->assertDontSee('Reset sign-in')
                ->call('confirmAccountAction', 'reset', $target->uuid)
                ->assertSet('accountAction', '')
                ->assertSet('accountActionError', 'You do not have permission to do this.');
        }

        Notification::assertNothingSent();
    }

    public function test_a_superadmin_resets_an_admin(): void
    {
        $admin = $this->staff(RoleEnum::ADMIN);

        Livewire::actingAs($this->staff(RoleEnum::SUPERADMIN))->test('pages::staff.users.show', ['user' => $admin])
            ->call('confirmAccountAction', 'reset', $admin->uuid)
            ->call('performAccountAction')
            ->assertOk();

        $this->assertFalse($admin->fresh()->hasSecondFactor());
    }

    public function test_the_command_resets_a_locked_out_superadmin(): void
    {
        $superAdmin = $this->staff(RoleEnum::SUPERADMIN);

        $this->artisan('pitovault:reset-sign-in', ['email' => $superAdmin->email])
            ->expectsConfirmation("Reset sign-in for {$superAdmin->full_name}? They will be signed out, and their password, authenticator app and passkeys will stop working.", 'yes')
            ->assertSuccessful();

        $this->assertFalse($superAdmin->fresh()->hasSecondFactor());
        $this->assertDatabaseHas('staff_activities', ['user_id' => $superAdmin->id, 'actor_id' => null, 'to_value' => 'Reset on the server']);
        Notification::assertSentTo($superAdmin, StaffSignInResetNotification::class);
    }

    public function test_the_command_changes_nothing_when_declined_or_the_email_is_unknown(): void
    {
        $user = $this->staff(RoleEnum::SUPERADMIN);

        $this->artisan('pitovault:reset-sign-in', ['email' => $user->email])
            ->expectsConfirmation("Reset sign-in for {$user->full_name}? They will be signed out, and their password, authenticator app and passkeys will stop working.", 'no')
            ->assertFailed();
        $this->artisan('pitovault:reset-sign-in', ['email' => 'nobody@example.com'])->assertFailed();

        $this->assertTrue($user->fresh()->hasSecondFactor());
        Notification::assertNothingSent();
    }

    public function test_the_staff_list_marks_accounts_without_a_second_step(): void
    {
        config(['pitovault.require_second_factor' => true]);
        $admin = $this->staff(RoleEnum::ADMIN);

        Livewire::actingAs($admin)->test('pages::staff.users.index')->assertDontSee('No 2FA');

        User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();

        Livewire::actingAs($admin)->test('pages::staff.users.index')->assertSee('No 2FA');
    }
}
