<?php

namespace Tests\Feature\Staff;

use App\Enums\ReportStatusEnum;
use App\Enums\RoleEnum;
use App\Models\Report;
use App\Models\User;
use App\Support\TeamBalance;
use App\Support\TeamCaseMetrics;
use Database\Seeders\DemoStaffSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class TeamManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    private function supervisor(array $attributes = []): User
    {
        return User::factory()->withRole(RoleEnum::SUPERVISOR)->create($attributes);
    }

    private function investigator(array $attributes = []): User
    {
        return User::factory()->withRole(RoleEnum::INVESTIGATOR)->create($attributes);
    }

    // ── Access ────────────────────────────────────────────────────────────

    public function test_admins_can_open_the_teams_page(): void
    {
        $this->actingAs(User::factory()->withRole(RoleEnum::ADMIN)->create())
            ->get(route('staff.teams.index'))
            ->assertOk();
    }

    public function test_supervisors_and_investigators_cannot_open_the_teams_page(): void
    {
        foreach ([RoleEnum::SUPERVISOR, RoleEnum::INVESTIGATOR] as $role) {
            $this->actingAs(User::factory()->withRole($role)->create())
                ->get(route('staff.teams.index'))
                ->assertForbidden();
        }
    }

    // ── Assigning ─────────────────────────────────────────────────────────

    public function test_admin_assigns_moves_and_removes_an_investigator_with_history(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $this->actingAs($admin);
        $first = $this->supervisor(['first_name' => 'Chipo', 'last_name' => 'Mutasa']);
        $second = $this->supervisor(['first_name' => 'Farai', 'last_name' => 'Ndlovu']);
        $investigator = $this->investigator();
        $case = Report::factory()->assignedTo($investigator)->create();

        $page = Livewire::test('pages::staff.teams.index')
            ->set("selectedSupervisor.{$investigator->uuid}", $first->uuid)
            ->call('assign', $investigator->uuid)
            ->assertHasNoErrors();
        $this->assertSame($first->id, $investigator->fresh()->supervisor_id);

        $page->call('confirmMove', $investigator->uuid)
            ->assertSet('memberUuid', $investigator->uuid)
            ->assertSee('Move '.$investigator->full_name.' to another team')
            ->assertSee('1 → 0')
            ->assertSee('0 → 1 investigators')
            ->set('moveTo', $second->uuid)
            ->call('performMove')
            ->assertHasNoErrors()
            ->assertSet('memberUuid', '');
        $this->assertSame($second->id, $investigator->fresh()->supervisor_id);

        $page->call('confirmRemoval', $investigator->uuid)
            ->assertSee('Remove '.$investigator->full_name.' from Farai Ndlovu\'s team?')
            ->call('performRemoval');

        $investigator->refresh();
        $this->assertNull($investigator->supervisor_id);
        $this->assertTrue($investigator->is_active);
        $this->assertSame($investigator->id, $case->fresh()->assigned_to);

        foreach ([[null, 'Chipo Mutasa'], ['Chipo Mutasa', 'Farai Ndlovu'], ['Farai Ndlovu', null]] as [$from, $to]) {
            $this->assertDatabaseHas('staff_activities', [
                'user_id' => $investigator->id,
                'actor_id' => $admin->id,
                'field' => 'supervisor',
                'from_value' => $from,
                'to_value' => $to,
            ]);
        }
    }

    public function test_a_move_needs_another_team_to_be_chosen(): void
    {
        $this->actingAs(User::factory()->withRole(RoleEnum::ADMIN)->create());
        $current = $this->supervisor();
        $this->supervisor();
        $investigator = $this->investigator(['supervisor_id' => $current->id]);

        Livewire::test('pages::staff.teams.index')
            ->call('confirmMove', $investigator->uuid)
            ->call('performMove')
            ->assertHasErrors(['moveTo' => 'required'])
            ->set('moveTo', $current->uuid)
            ->call('performMove')
            ->assertHasErrors(['moveTo' => 'in']);

        $this->assertSame($current->id, $investigator->fresh()->supervisor_id);
    }

    public function test_the_investigator_waiting_for_confirmation_cannot_be_changed_from_the_browser(): void
    {
        $this->actingAs(User::factory()->withRole(RoleEnum::ADMIN)->create());

        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test('pages::staff.teams.index')->set('memberUuid', $this->investigator()->uuid);
    }

    public function test_investigators_can_only_join_an_active_supervisor(): void
    {
        $this->actingAs(User::factory()->withRole(RoleEnum::ADMIN)->create());
        $inactiveSupervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->inactive()->create();
        $otherInvestigator = $this->investigator();
        $investigator = $this->investigator();

        foreach ([$inactiveSupervisor, $otherInvestigator] as $target) {
            Livewire::test('pages::staff.teams.index')
                ->set("selectedSupervisor.{$investigator->uuid}", $target->uuid)
                ->call('assign', $investigator->uuid)
                ->assertHasErrors("selectedSupervisor.{$investigator->uuid}");
        }

        $this->assertNull($investigator->fresh()->supervisor_id);
        $this->assertDatabaseMissing('staff_activities', ['user_id' => $investigator->id]);
    }

    public function test_only_investigators_can_be_placed_in_a_team_and_numeric_ids_are_not_accepted(): void
    {
        $this->actingAs(User::factory()->withRole(RoleEnum::ADMIN)->create());
        $supervisor = $this->supervisor();
        $otherSupervisor = $this->supervisor();
        $investigator = $this->investigator();

        Livewire::test('pages::staff.teams.index')
            ->set("selectedSupervisor.{$otherSupervisor->uuid}", $supervisor->uuid)
            ->call('assign', $otherSupervisor->uuid)
            ->assertNotFound();

        foreach ([(string) $investigator->id, 'not-a-uuid'] as $identifier) {
            Livewire::test('pages::staff.teams.index')->call('confirmRemoval', $identifier)->assertNotFound();
        }

        $this->assertNull($otherSupervisor->fresh()->supervisor_id);
    }

    public function test_removing_someone_without_a_team_is_explained(): void
    {
        $this->actingAs(User::factory()->withRole(RoleEnum::ADMIN)->create());
        $this->supervisor();
        $investigator = $this->investigator();

        Livewire::test('pages::staff.teams.index')
            ->call('confirmRemoval', $investigator->uuid)
            ->assertSet('memberUuid', '')
            ->assertSet('teamError', $investigator->full_name.' is not in a team.');
    }

    public function test_supervisors_cannot_change_teams(): void
    {
        $supervisor = $this->supervisor();
        $investigator = $this->investigator(['supervisor_id' => $supervisor->id]);
        $this->actingAs($supervisor);

        Livewire::test('pages::staff.teams.index')->assertForbidden();

        $this->assertSame($supervisor->id, $investigator->fresh()->supervisor_id);
    }

    // ── Balance ───────────────────────────────────────────────────────────

    public function test_uneven_teams_are_flagged(): void
    {
        $this->actingAs(User::factory()->withRole(RoleEnum::ADMIN)->create());
        $busy = $this->supervisor(['first_name' => 'Busy']);
        $this->supervisor(['first_name' => 'Idle']);
        User::factory()->withRole(RoleEnum::INVESTIGATOR)->count(4)->create(['supervisor_id' => $busy->id]);

        // 4 investigators, 2 supervisors: fair share 2, so 4 is +2 and 0 is −2.
        Livewire::test('pages::staff.teams.index')
            ->assertSee('Too many (+2)')
            ->assertSee('Too few (−2)');
    }

    public function test_fair_share_rule(): void
    {
        $balance = new TeamBalance(investigatorCount: 12, supervisorCount: 3);

        $this->assertSame(4.0, $balance->fairShare());
        $this->assertSame(TeamBalance::BALANCED, $balance->statusFor(4));
        $this->assertSame(TeamBalance::TOO_MANY, $balance->statusFor(6));
        $this->assertSame(2, $balance->differenceFor(6));
        $this->assertSame(TeamBalance::TOO_FEW, $balance->statusFor(1));
        $this->assertSame(-3, $balance->differenceFor(1));

        // 13 ÷ 3 = 4.33…: teams of 4 or 5 are both fair.
        $uneven = new TeamBalance(investigatorCount: 13, supervisorCount: 3);
        $this->assertSame(TeamBalance::BALANCED, $uneven->statusFor(5));
        $this->assertSame(TeamBalance::BALANCED, $uneven->statusFor(4));

        $this->assertSame(TeamBalance::BALANCED, (new TeamBalance(5, 0))->statusFor(5));
    }

    public function test_supervisor_options_say_where_each_team_stands(): void
    {
        $balance = new TeamBalance(investigatorCount: 12, supervisorCount: 3);
        $supervisor = User::factory()->make(['first_name' => 'Chipo', 'last_name' => 'Mutasa']);

        foreach ([3 => 'Below fair share', 4 => 'At fair share', 5 => 'Above fair share'] as $size => $position) {
            $supervisor->team_count = $size;
            $this->assertSame("Chipo Mutasa — {$size} investigators · {$position}", $balance->optionLabel($supervisor));
        }

        $this->assertSame('Too many (+2)', $balance->statusLabel(6));
        $this->assertSame('Too few (−1)', $balance->statusLabel(3));
        $this->assertSame('Balanced', $balance->statusLabel(4));
    }

    public function test_signals_flag_stale_cases_and_heavy_caseloads_but_not_plain_counts(): void
    {
        $busy = $this->supervisor(['first_name' => 'Busy']);
        $calm = $this->supervisor(['first_name' => 'Calm']);
        $this->investigator(['supervisor_id' => $busy->id]);
        $this->investigator(['supervisor_id' => $calm->id]);
        $this->investigator(['supervisor_id' => $calm->id]);
        Report::factory()->assignedTo($busy)->count(4)->create(['created_at' => now()->subDays(30)]);
        Report::factory()->assignedTo($calm)->create();

        $supervisors = User::withRole(RoleEnum::SUPERVISOR)->withCount(['team' => fn ($query) => $query->active()->withRole(RoleEnum::INVESTIGATOR)])->get();
        $metrics = new TeamCaseMetrics($supervisors);
        $balance = new TeamBalance(investigatorCount: 3, supervisorCount: 2);

        $busySignals = collect($metrics->signals($supervisors->firstWhere('id', $busy->id), $balance))->pluck('tone', 'key')->all();
        $calmSignals = collect($metrics->signals($supervisors->firstWhere('id', $calm->id), $balance))->pluck('tone', 'key')->all();

        $this->assertSame(['stale' => 'warning', 'caseload' => 'warning'], $busySignals);
        $this->assertSame([], $calmSignals);
    }

    // ── Case metrics ──────────────────────────────────────────────────────

    public function test_team_metrics_count_the_supervisors_and_their_investigators_cases(): void
    {
        $fast = $this->supervisor(['first_name' => 'Fast']);
        $slow = $this->supervisor(['first_name' => 'Slow']);
        $fastInvestigator = $this->investigator(['supervisor_id' => $fast->id]);
        $slowInvestigator = $this->investigator(['supervisor_id' => $slow->id]);
        $loneInvestigator = $this->investigator();

        // Fast team: 4 cases, 3 finished (one the supervisor's own), 1 open high priority.
        Report::factory()->assignedTo($fast)->withStatus(ReportStatusEnum::RESOLVED)->create();
        Report::factory()->assignedTo($fastInvestigator)->withStatus(ReportStatusEnum::RESOLVED)->create();
        Report::factory()->assignedTo($fastInvestigator)->withStatus(ReportStatusEnum::CLOSED)->create();
        Report::factory()->assignedTo($fastInvestigator)->highPriority()->create();

        // Slow team: 2 open cases, one untouched for longer than the stale limit.
        Report::factory()->assignedTo($slowInvestigator)->create();
        Report::factory()->assignedTo($slowInvestigator)->create([
            'created_at' => now()->subDays((int) config('pitovault.stale_case_days') + 1),
        ]);

        // Not in any team, and unassigned: counted nowhere.
        Report::factory()->assignedTo($loneInvestigator)->create();
        Report::factory()->create();

        $supervisors = User::query()->whereKey([$fast->id, $slow->id])
            ->withCount(['team' => fn ($query) => $query->active()->withRole(RoleEnum::INVESTIGATOR)])
            ->get();
        $metrics = new TeamCaseMetrics($supervisors);

        $this->assertSame(
            ['total' => 4, 'open' => 1, 'high' => 1, 'stale' => 0, 'finished' => 3, 'finish_rate' => 75, 'open_per_investigator' => 1.0],
            $metrics->forTeam($supervisors->firstWhere('id', $fast->id)),
        );
        $this->assertSame(
            ['total' => 2, 'open' => 2, 'high' => 0, 'stale' => 1, 'finished' => 0, 'finish_rate' => 0, 'open_per_investigator' => 2.0],
            $metrics->forTeam($supervisors->firstWhere('id', $slow->id)),
        );

        $this->assertSame(37.5, $metrics->average('finish_rate'));
        $this->assertSame('better', $metrics->standing('finish_rate', 75));
        $this->assertSame('worse', $metrics->standing('stale', 1));
        $this->assertSame('neutral', $metrics->standing('total', 4));
        $this->assertSame(
            ['total' => 6, 'open' => 3, 'high' => 1, 'stale' => 1, 'finished' => 3, 'finish_rate' => 50],
            $metrics->overall(),
        );
    }

    public function test_teams_page_compares_teams_and_sorts_by_a_metric(): void
    {
        $this->actingAs(User::factory()->withRole(RoleEnum::ADMIN)->create());
        $alpha = $this->supervisor(['first_name' => 'Alpha', 'last_name' => 'Lead']);
        $zulu = $this->supervisor(['first_name' => 'Zulu', 'last_name' => 'Lead']);
        Report::factory()->assignedTo($zulu)->count(3)->create();
        Report::factory()->assignedTo($alpha)->create();

        Livewire::test('pages::staff.teams.index')
            ->assertSee('Team comparison')
            ->assertSee('Average team')
            ->assertSeeInOrder(['Alpha Lead', 'Zulu Lead'])
            ->call('sortBy', 'open')
            ->assertSet('sort', 'open')
            ->assertSet('direction', 'desc')
            ->assertSeeInOrder(['Team comparison', 'Zulu Lead', 'Alpha Lead'])
            ->call('sortBy', 'open')
            ->assertSet('direction', 'asc')
            ->call('sortBy', 'not-a-column')
            ->assertSet('sort', 'open');
    }

    // ── Demo data ─────────────────────────────────────────────────────────

    public function test_demo_staff_seeder_creates_unassigned_supervisors_and_investigators(): void
    {
        $this->seed(DemoStaffSeeder::class);
        $this->seed(DemoStaffSeeder::class);

        $supervisors = User::withRole(RoleEnum::SUPERVISOR)->get();
        $investigators = User::withRole(RoleEnum::INVESTIGATOR)->get();

        $this->assertCount(2, $supervisors);
        $this->assertCount(12, $investigators);
        $this->assertTrue($investigators->every(fn (User $user): bool => $user->supervisor_id === null && $user->department_id !== null));
        $this->assertTrue(Hash::check('password', $supervisors->first()->password));
    }
}
