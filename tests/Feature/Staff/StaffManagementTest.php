<?php

namespace Tests\Feature\Staff;

use App\Actions\Staff\CreateStaffMember;
use App\Enums\RoleEnum;
use App\Models\Department;
use App\Models\Report;
use App\Models\Setting;
use App\Models\StaffActivity;
use App\Models\User;
use App\Notifications\StaffInvitationNotification;
use App\Support\Integrity\IntegrityCheckHistory;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class StaffManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Notification::fake();
    }

    /**
     * @return array{first_name: string, last_name: string, email: string}
     */
    private function newStaffDetails(): array
    {
        return [
            'first_name' => 'Tendai',
            'last_name' => 'Moyo',
            'email' => 'tendai.moyo@example.org',
        ];
    }

    private function submitCreateForm(array $details, RoleEnum $role, ?Department $department = null): Testable
    {
        return Livewire::test('pages::staff.users.create')
            ->set('first_name', $details['first_name'])
            ->set('last_name', $details['last_name'])
            ->set('email', $details['email'])
            ->set('role', $role->value)
            ->set('department_id', $department ? (string) $department->id : '')
            ->call('save');
    }

    public function test_public_registration_is_disabled(): void
    {
        $this->get('/register')->assertNotFound();
    }

    public function test_superadmin_creates_an_admin_and_invitation_is_sent(): void
    {
        $this->actingAs(User::factory()->withRole(RoleEnum::SUPERADMIN)->create());

        $this->submitCreateForm($this->newStaffDetails(), RoleEnum::ADMIN)
            ->assertHasNoErrors()
            ->assertRedirect(route('staff.users.index'));

        $created = User::where('email', 'tendai.moyo@example.org')->firstOrFail();

        $this->assertTrue($created->hasRole(RoleEnum::ADMIN));
        $this->assertTrue($created->is_active);
        Notification::assertSentTo($created, StaffInvitationNotification::class);
    }

    public function test_admin_creates_supervisors_and_investigators(): void
    {
        $this->actingAs(User::factory()->withRole(RoleEnum::ADMIN)->create());
        [$finance, $procurement] = Department::factory()->count(2)->create();

        $this->submitCreateForm($this->newStaffDetails(), RoleEnum::SUPERVISOR, $finance)->assertHasNoErrors();
        $this->submitCreateForm([...$this->newStaffDetails(), 'email' => 'rudo@example.org'], RoleEnum::INVESTIGATOR, $procurement)->assertHasNoErrors();

        $supervisor = User::where('email', 'tendai.moyo@example.org')->firstOrFail();
        $investigator = User::where('email', 'rudo@example.org')->firstOrFail();

        $this->assertTrue($supervisor->hasRole(RoleEnum::SUPERVISOR));
        $this->assertTrue($supervisor->department->is($finance));
        $this->assertTrue($investigator->hasRole(RoleEnum::INVESTIGATOR));
        $this->assertTrue($investigator->department->is($procurement));
    }

    public function test_supervisors_and_investigators_must_have_a_department(): void
    {
        $this->actingAs(User::factory()->withRole(RoleEnum::ADMIN)->create());

        $this->submitCreateForm($this->newStaffDetails(), RoleEnum::SUPERVISOR)
            ->assertHasErrors(['department_id' => 'required']);
        $this->submitCreateForm($this->newStaffDetails(), RoleEnum::INVESTIGATOR)
            ->assertHasErrors(['department_id' => 'required']);

        $this->assertDatabaseMissing('users', ['email' => 'tendai.moyo@example.org']);
    }

    public function test_new_investigator_can_be_placed_in_a_supervisors_team(): void
    {
        $this->actingAs(User::factory()->withRole(RoleEnum::ADMIN)->create());
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create(['first_name' => 'Chipo', 'last_name' => 'Mutasa']);

        Livewire::test('pages::staff.users.create')
            ->set('first_name', 'Tendai')
            ->set('last_name', 'Moyo')
            ->set('email', 'tendai.moyo@example.org')
            ->set('role', RoleEnum::INVESTIGATOR->value)
            ->set('department_id', (string) Department::factory()->create()->id)
            ->set('supervisor_id', (string) $supervisor->id)
            ->call('save')
            ->assertHasNoErrors();

        $investigator = User::where('email', 'tendai.moyo@example.org')->firstOrFail();
        $this->assertTrue($investigator->supervisor->is($supervisor));

        $this->get(route('staff.users.index'))->assertSee('Chipo Mutasa');
    }

    public function test_supervisor_choice_must_be_an_active_supervisor_and_only_applies_to_investigators(): void
    {
        $this->actingAs(User::factory()->withRole(RoleEnum::ADMIN)->create());
        $inactiveSupervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->inactive()->create();
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $department = Department::factory()->create();

        Livewire::test('pages::staff.users.create')
            ->set('first_name', 'Tendai')
            ->set('last_name', 'Moyo')
            ->set('email', 'tendai.moyo@example.org')
            ->set('role', RoleEnum::INVESTIGATOR->value)
            ->set('department_id', (string) $department->id)
            ->set('supervisor_id', (string) $inactiveSupervisor->id)
            ->call('save')
            ->assertHasErrors(['supervisor_id' => 'Choose an active supervisor.'])
            ->set('role', RoleEnum::SUPERVISOR->value)
            ->set('supervisor_id', (string) $supervisor->id)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertNull(User::where('email', 'tendai.moyo@example.org')->firstOrFail()->supervisor_id);
    }

    public function test_administrators_are_created_without_a_department(): void
    {
        $this->actingAs(User::factory()->withRole(RoleEnum::SUPERADMIN)->create());

        $this->submitCreateForm($this->newStaffDetails(), RoleEnum::ADMIN, Department::factory()->create())
            ->assertHasNoErrors();

        $this->assertNull(User::where('email', 'tendai.moyo@example.org')->firstOrFail()->department_id);
    }

    public function test_admin_cannot_create_an_admin(): void
    {
        $this->actingAs(User::factory()->withRole(RoleEnum::ADMIN)->create());

        $this->submitCreateForm($this->newStaffDetails(), RoleEnum::ADMIN)
            ->assertHasErrors(['role' => 'You are not allowed to create accounts with this role.']);

        $this->assertDatabaseMissing('users', ['email' => 'tendai.moyo@example.org']);
        Notification::assertNothingSent();
    }

    public function test_supervisor_cannot_open_the_create_staff_page(): void
    {
        $this->actingAs(User::factory()->withRole(RoleEnum::SUPERVISOR)->create())
            ->get(route('staff.users.create'))
            ->assertForbidden();
    }

    public function test_investigator_cannot_open_the_staff_list(): void
    {
        $this->actingAs(User::factory()->withRole(RoleEnum::INVESTIGATOR)->create())
            ->get(route('staff.users.index'))
            ->assertForbidden();
    }

    public function test_required_fields_are_validated(): void
    {
        $this->actingAs(User::factory()->withRole(RoleEnum::SUPERADMIN)->create());

        $this->submitCreateForm(['first_name' => '', 'last_name' => '', 'email' => ''], RoleEnum::INVESTIGATOR)
            ->assertHasErrors(['first_name' => 'required', 'last_name' => 'required', 'email' => 'required']);
    }

    public function test_email_must_be_unique(): void
    {
        User::factory()->create(['email' => 'tendai.moyo@example.org']);
        $this->actingAs(User::factory()->withRole(RoleEnum::SUPERADMIN)->create());

        $this->submitCreateForm($this->newStaffDetails(), RoleEnum::INVESTIGATOR)
            ->assertHasErrors(['email' => 'unique']);
    }

    public function test_admin_deactivates_an_investigator_after_confirming(): void
    {
        config(['session.driver' => 'database']);
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create(['last_login_at' => now()]);
        $openCase = Report::factory()->assignedTo($investigator)->create();
        DB::table('sessions')->insert(['id' => 'open', 'user_id' => $investigator->id, 'payload' => '', 'last_activity' => time()]);
        $this->actingAs($admin);

        $page = Livewire::test('pages::staff.users.index')
            ->call('confirmAccountAction', 'deactivate', $investigator->uuid)
            ->assertSet('accountAction', 'deactivate')
            ->assertSee('Deactivate '.$investigator->full_name.'?')
            ->assertSee('They hold 1 open case')
            ->assertSee($openCase->reference);

        $this->assertTrue($investigator->fresh()->is_active);

        $page->call('performAccountAction')->assertHasNoErrors()->assertSet('accountAction', '');

        $this->assertFalse($investigator->fresh()->is_active);
        $this->assertSame($investigator->id, $openCase->fresh()->assigned_to);
        $this->assertDatabaseMissing('sessions', ['id' => 'open']);
        $this->assertDatabaseHas('staff_activities', [
            'user_id' => $investigator->id,
            'actor_id' => $admin->id,
            'field' => 'status',
            'from_value' => 'Active',
            'to_value' => 'Deactivated',
        ]);
    }

    public function test_admin_reactivates_a_deactivated_account(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->inactive()->create();
        $this->actingAs($admin);

        Livewire::test('pages::staff.users.index')
            ->call('confirmAccountAction', 'reactivate', $investigator->uuid)
            ->assertSee('Reactivate '.$investigator->full_name.'?')
            ->call('performAccountAction');

        $this->assertTrue($investigator->fresh()->is_active);
        $this->assertDatabaseHas('staff_activities', ['user_id' => $investigator->id, 'actor_id' => $admin->id, 'field' => 'status', 'to_value' => 'Active']);
    }

    public function test_a_deactivated_account_cannot_sign_in(): void
    {
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create(['last_login_at' => now()]);
        $this->actingAs(User::factory()->withRole(RoleEnum::ADMIN)->create());

        Livewire::test('pages::staff.users.index')
            ->call('confirmAccountAction', 'deactivate', $investigator->uuid)
            ->call('performAccountAction');

        auth()->logout();
        $this->post(route('login.store'), ['email' => $investigator->email, 'password' => 'password']);

        $this->get(route('staff.reports.index'))->assertRedirect(route('login'));
    }

    public function test_admin_cannot_deactivate_another_admin_and_sees_why(): void
    {
        $this->actingAs(User::factory()->withRole(RoleEnum::ADMIN)->create());
        $otherAdmin = User::factory()->withRole(RoleEnum::ADMIN)->create();

        Livewire::test('pages::staff.users.index')
            ->call('confirmAccountAction', 'deactivate', $otherAdmin->uuid)
            ->assertSet('accountAction', '')
            ->assertSet('accountActionError', 'You do not have permission to do this.');

        $this->assertTrue($otherAdmin->fresh()->is_active);
    }

    public function test_nobody_can_deactivate_their_own_account(): void
    {
        $superadmin = User::factory()->withRole(RoleEnum::SUPERADMIN)->create();
        $this->actingAs($superadmin);

        Livewire::test('pages::staff.users.index')
            ->call('confirmAccountAction', 'deactivate', $superadmin->uuid)
            ->assertSet('accountActionError', 'You do not have permission to do this.');

        $this->assertTrue($superadmin->fresh()->is_active);
    }

    public function test_an_unknown_account_action_is_refused(): void
    {
        $this->actingAs(User::factory()->withRole(RoleEnum::SUPERADMIN)->create());
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();

        Livewire::test('pages::staff.users.index')
            ->call('confirmAccountAction', 'delete', $investigator->uuid)
            ->assertSet('accountAction', '')
            ->assertSet('accountActionError', 'You do not have permission to do this.');

        $this->assertModelExists($investigator);
    }

    public function test_the_action_waiting_for_confirmation_cannot_be_changed_from_the_browser(): void
    {
        $this->actingAs(User::factory()->withRole(RoleEnum::ADMIN)->create());
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();

        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test('pages::staff.users.index')->set('accountActionUuid', $investigator->uuid);
    }

    public function test_admin_resends_an_investigator_invitation_after_confirming(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $this->actingAs($admin);
        $accounts = User::count();

        Livewire::test('pages::staff.users.index')
            ->call('confirmAccountAction', 'resend', $investigator->uuid)
            ->assertSee('Resend the invitation?')
            ->assertSee($investigator->email)
            ->call('performAccountAction')
            ->assertHasNoErrors();

        Notification::assertSentTo($investigator, StaffInvitationNotification::class);
        $this->assertSame($accounts, User::count());
        $this->assertDatabaseHas('staff_activities', ['user_id' => $investigator->id, 'actor_id' => $admin->id, 'field' => 'invitation', 'to_value' => 'Sent again']);
    }

    public function test_invitations_cannot_be_resent_once_used_after_deactivation_or_to_oneself(): void
    {
        $superadmin = User::factory()->withRole(RoleEnum::SUPERADMIN)->create();
        $this->actingAs($superadmin);

        foreach ([
            User::factory()->withRole(RoleEnum::INVESTIGATOR)->create(['last_login_at' => now()]),
            User::factory()->withRole(RoleEnum::INVESTIGATOR)->inactive()->create(),
            $superadmin,
        ] as $target) {
            Livewire::test('pages::staff.users.index')
                ->call('confirmAccountAction', 'resend', $target->uuid)
                ->assertSet('accountAction', '')
                ->assertSet('accountActionError', 'You do not have permission to do this.');
        }

        Notification::assertNothingSent();
    }

    public function test_a_failed_invitation_email_is_explained_in_a_modal(): void
    {
        $this->actingAs(User::factory()->withRole(RoleEnum::ADMIN)->create());
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $this->mock(CreateStaffMember::class)->shouldReceive('resendInvitation')->andThrow(new \RuntimeException('Mail server down'));

        Livewire::test('pages::staff.users.index')
            ->call('confirmAccountAction', 'resend', $investigator->uuid)
            ->call('performAccountAction')
            ->assertSet('accountActionError', 'The invitation to '.$investigator->email.' could not be sent. Check the mail settings or try again in a few minutes.')
            ->assertSee('That could not be done');
    }

    public function test_member_card_shows_the_staff_members_details_and_actions(): void
    {
        $this->actingAs(User::factory()->withRole(RoleEnum::ADMIN)->create());
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create(['first_name' => 'Chipo', 'last_name' => 'Mutasa']);
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create([
            'first_name' => 'Tendai',
            'last_name' => 'Moyo',
            'email' => 'tendai.moyo@example.org',
            'department_id' => Department::factory()->create(['name' => 'Procurement'])->id,
            'supervisor_id' => $supervisor->id,
        ]);

        $this->blade('<x-staff.member-card :member="$member" />', ['member' => $investigator->load(['roles', 'department', 'supervisor'])])
            ->assertSee('Tendai Moyo')
            ->assertSee('TM')
            ->assertSee('tendai.moyo@example.org')
            ->assertSee(RoleEnum::INVESTIGATOR->label())
            ->assertSee('Procurement')
            ->assertSee('Chipo Mutasa')
            ->assertSee('Invitation pending')
            ->assertSee('Never')
            ->assertSee('Actions for Tendai Moyo')
            ->assertSee('Resend invitation')
            ->assertSee('Deactivate account')
            ->assertDontSee('Reset sign-in')
            ->assertSeeHtml('wire:click="confirmAccountAction(\'deactivate\', \''.$investigator->uuid.'\')"');
    }

    public function test_member_menu_offers_reset_instead_of_resend_once_the_invitation_is_used(): void
    {
        $this->actingAs(User::factory()->withRole(RoleEnum::ADMIN)->create());
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create(['last_login_at' => now()->subDays(3)]);

        $this->blade('<x-staff.member-card :member="$member" />', ['member' => $investigator->load(['roles', 'department', 'supervisor'])])
            ->assertSee('Active')
            ->assertSee('3 days ago')
            ->assertSee('Reset sign-in')
            ->assertDontSee('Resend invitation');
    }

    public function test_member_card_hides_actions_the_viewer_is_not_allowed_to_take(): void
    {
        $this->actingAs(User::factory()->withRole(RoleEnum::ADMIN)->create());
        $otherAdmin = User::factory()->withRole(RoleEnum::ADMIN)->create();

        $this->blade('<x-staff.member-card :member="$member" />', ['member' => $otherAdmin->load(['roles', 'department', 'supervisor'])])
            ->assertSee($otherAdmin->full_name)
            ->assertSee('View profile')
            ->assertDontSee('Resend invitation')
            ->assertDontSee('Deactivate')
            ->assertDontSeeHtml('confirmAccountAction');
    }

    public function test_staff_list_renders_both_the_card_and_table_views(): void
    {
        $this->actingAs(User::factory()->withRole(RoleEnum::ADMIN)->create());
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();

        Livewire::test('pages::staff.users.index')
            ->assertSeeHtml('wire:key="user-card-'.$investigator->id.'"')
            ->assertSeeHtml('wire:key="user-'.$investigator->id.'"');
    }

    public function test_staff_list_shows_one_empty_message(): void
    {
        $this->actingAs(User::factory()->withRole(RoleEnum::ADMIN)->create());

        $html = Livewire::test('pages::staff.users.index')
            ->set('search', 'nobody-matches-this')
            ->html();

        $this->assertSame(1, substr_count($html, 'No staff match these filters.'));
    }

    public function test_summary_counts_accounts_by_status_and_filters_when_chosen(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create(['last_login_at' => now()]);
        $invited = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $deactivated = User::factory()->withRole(RoleEnum::INVESTIGATOR)->inactive()->create(['last_login_at' => now()]);
        $this->actingAs($admin);

        $page = Livewire::test('pages::staff.users.index')
            ->assertSee(route('staff.users.index', ['status' => 'invited']), false);

        $this->assertSame(['' => 3, 'active' => 1, 'invited' => 1, 'deactivated' => 1], $page->instance()->statusCounts);

        $page->call('showStatus', 'invited')
            ->assertSee($invited->email)
            ->assertDontSee($deactivated->email)
            ->assertDontSee($admin->email);

        $page->call('showStatus', 'deactivated')
            ->assertSee($deactivated->email)
            ->assertDontSee($invited->email);
    }

    public function test_staff_list_filters_by_role_department_supervisor_and_full_name(): void
    {
        $this->actingAs(User::factory()->withRole(RoleEnum::ADMIN)->create());
        $procurement = Department::factory()->create();
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $teamMember = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create(['supervisor_id' => $supervisor->id, 'first_name' => 'Tendai', 'last_name' => 'Moyo']);
        $loner = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create(['department_id' => $procurement->id]);

        Livewire::test('pages::staff.users.index')
            ->set('supervisor', $supervisor->uuid)
            ->assertSee($teamMember->email)
            ->assertDontSee($loner->email)
            ->set('supervisor', 'none')
            ->assertSee($loner->email)
            ->assertDontSee($teamMember->email)
            ->call('clearFilters')
            ->set('department', (string) $procurement->id)
            ->assertSee($loner->email)
            ->assertDontSee($teamMember->email)
            ->call('clearFilter', 'department')
            ->set('role', RoleEnum::SUPERVISOR->value)
            ->assertSee($supervisor->email)
            ->assertDontSee($teamMember->email)
            ->call('clearFilters')
            ->set('search', 'tendai moyo')
            ->assertSee($teamMember->email)
            ->assertDontSee($loner->email);
    }

    public function test_invitation_link_lets_the_new_staff_member_set_a_password(): void
    {
        $this->actingAs(User::factory()->withRole(RoleEnum::SUPERADMIN)->create());
        $this->submitCreateForm($this->newStaffDetails(), RoleEnum::INVESTIGATOR, Department::factory()->create());
        auth()->logout();

        $created = User::where('email', 'tendai.moyo@example.org')->firstOrFail();

        Notification::assertSentTo($created, StaffInvitationNotification::class, function (StaffInvitationNotification $notification) use ($created) {
            $this->post(route('password.update'), [
                'token' => $notification->token,
                'email' => $created->email,
                'password' => 'a-new-password',
                'password_confirmation' => 'a-new-password',
            ])->assertSessionHasNoErrors();

            return true;
        });

        $this->assertTrue(auth()->attempt(['email' => $created->email, 'password' => 'a-new-password']));
    }

    public function test_names_are_shown_and_saved_with_capital_first_letters(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create(['first_name' => 'tendai', 'last_name' => 'moyo']);

        $this->assertDatabaseHas('users', ['id' => $investigator->id, 'first_name' => 'Tendai', 'last_name' => 'Moyo']);

        // An account saved in lower case before this rule still displays capitalised.
        DB::table('users')->where('id', $investigator->id)->update(['first_name' => 'rudo', 'last_name' => 'van der merwe']);
        $legacy = $investigator->fresh();

        $this->assertSame('Rudo Van Der Merwe', $legacy->full_name);
        $this->assertSame('RV', $legacy->initials());

        Livewire::actingAs($admin)->test('pages::staff.users.index')
            ->assertSee('Rudo Van Der Merwe')
            ->assertDontSee('rudo van der merwe');
    }

    public function test_names_saved_as_text_before_capitalisation_are_shown_capitalised(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        StaffActivity::create([
            'user_id' => $investigator->id,
            'actor_id' => $admin->id,
            'field' => 'supervisor',
            'from_value' => 'chipo mutasa',
            'to_value' => 'farai ndlovu',
        ]);
        Setting::put(IntegrityCheckHistory::LOG_KEY, [[
            'checked_at' => now()->toIso8601String(),
            'checked_by' => 'rudo moyo',
            'source' => 'page',
            'files_checked' => false,
            'outcome' => 'passed',
            'seals_checked' => 0,
            'problems' => 0,
            'duration_ms' => 5,
            'notified' => false,
            'notified_count' => 0,
            'error' => null,
        ]]);

        $this->actingAs($admin)->get(route('staff.users.show', $investigator))
            ->assertSee('Chipo Mutasa → Farai Ndlovu')
            ->assertDontSee('chipo mutasa');

        $this->actingAs($admin)->get(route('staff.integrity'))
            ->assertSee('Rudo Moyo')
            ->assertDontSee('rudo moyo');
    }
}
