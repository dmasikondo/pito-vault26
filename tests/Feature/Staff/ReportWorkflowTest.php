<?php

namespace Tests\Feature\Staff;

use App\Enums\ReportActivityTypeEnum;
use App\Enums\ReportStatusEnum;
use App\Enums\RoleEnum;
use App\Models\Department;
use App\Models\Report;
use App\Models\User;
use App\Notifications\CaseAssignedNotification;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReportWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    // ── Access ────────────────────────────────────────────────────────────

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('staff.reports.index'))->assertRedirect(route('login'));
    }

    public function test_deactivated_staff_are_signed_out(): void
    {
        $user = User::factory()->withRole(RoleEnum::SUPERVISOR)->inactive()->create();

        $this->actingAs($user)
            ->get(route('staff.reports.index'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_investigator_cannot_open_a_case_assigned_to_someone_else(): void
    {
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $report = Report::factory()->create();

        $this->actingAs($investigator)
            ->get(route('staff.reports.show', $report))
            ->assertForbidden();
    }

    public function test_every_report_gets_a_random_uuid_used_in_its_case_urls(): void
    {
        [$first, $second] = Report::factory()->count(2)->create();

        $this->assertTrue(Str::isUuid($first->uuid));
        $this->assertNotSame($first->uuid, $second->uuid);
        $this->assertSame(url("/staff/reports/{$first->uuid}"), route('staff.reports.show', $first));
    }

    public function test_cases_cannot_be_opened_by_numeric_id_or_a_malformed_identifier(): void
    {
        $report = Report::factory()->create();
        $this->actingAs(User::factory()->withRole(RoleEnum::ADMIN)->create());

        $this->get("/staff/reports/{$report->id}")->assertNotFound();
        $this->get('/staff/reports/not-a-uuid')->assertNotFound();
        $this->get('/staff/reports/'.Str::uuid())->assertNotFound();
        $this->get(route('staff.reports.show', $report))->assertOk();
    }

    public function test_investigator_list_shows_only_their_cases(): void
    {
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $mine = Report::factory()->assignedTo($investigator)->create(['subject' => 'Ghost workers on payroll']);
        Report::factory()->create(['subject' => 'Inflated tender at council']);

        $this->actingAs($investigator)
            ->get(route('staff.reports.index'))
            ->assertOk()
            ->assertSee($mine->subject)
            ->assertDontSee('Inflated tender at council');
    }

    public function test_admin_list_shows_every_open_case_including_unassigned_ones(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $assigned = Report::factory()->assignedTo(User::factory()->withRole(RoleEnum::INVESTIGATOR)->create())->create();
        $unassigned = Report::factory()->create();

        $this->actingAs($admin)
            ->get(route('staff.reports.index'))
            ->assertOk()
            ->assertSee($assigned->subject)
            ->assertSee($unassigned->subject);
    }

    public function test_list_flags_open_cases_whose_status_has_not_changed_for_a_while(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();

        $this->travelTo(now()->subDays(20));
        $staleCase = Report::factory()->create(['subject' => 'Stale open case']);
        $this->travelBack();
        $this->travelTo(now()->subDays(15));
        $staleCase->transitionTo(ReportStatusEnum::RECEIVED, $admin);
        $this->travelBack();

        $this->travelTo(now()->subDays(30));
        Report::factory()->withStatus(ReportStatusEnum::RESOLVED)->create(['subject' => 'Old resolved case']);
        $this->travelBack();

        $this->travelTo(now()->subDays(2));
        Report::factory()->create(['subject' => 'Recently changed case']);
        $this->travelBack();

        $this->actingAs($admin);

        $html = Livewire::test('pages::staff.reports.index')
            ->set('status', '')
            ->assertSee('Stale open case')
            ->assertSee('Old resolved case')
            ->assertSee('Recently changed case')
            ->assertSee('No update in 15 days')
            ->html();

        // The badge appears once in the desktop table and once in the mobile card, for the stale case only.
        $this->assertSame(2, substr_count($html, 'No update in 15 days'));
    }

    public function test_supervisor_list_shows_only_their_own_and_their_teams_cases(): void
    {
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $teamMember = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create(['supervisor_id' => $supervisor->id]);
        $otherTeamMember = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create([
            'supervisor_id' => User::factory()->withRole(RoleEnum::SUPERVISOR)->create()->id,
        ]);

        Report::factory()->assignedTo($supervisor)->create(['subject' => 'Supervisor own case']);
        Report::factory()->assignedTo($teamMember)->create(['subject' => 'Team member case']);
        Report::factory()->assignedTo($otherTeamMember)->create(['subject' => 'Other team case']);
        Report::factory()->create(['subject' => 'Nobody has this case']);

        $this->actingAs($supervisor)
            ->get(route('staff.reports.index'))
            ->assertOk()
            ->assertSee('Team cases')
            ->assertSee('Supervisor own case')
            ->assertSee('Team member case')
            ->assertDontSee('Other team case')
            ->assertDontSee('Nobody has this case');
    }

    public function test_supervisor_cannot_open_a_case_outside_their_team_or_an_unassigned_case(): void
    {
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $otherTeamCase = Report::factory()->assignedTo(User::factory()->withRole(RoleEnum::INVESTIGATOR)->create())->create();
        $unassignedCase = Report::factory()->create();

        $this->actingAs($supervisor);

        $this->get(route('staff.reports.show', $otherTeamCase))->assertForbidden();
        $this->get(route('staff.reports.show', $unassignedCase))->assertForbidden();
    }

    public function test_list_can_be_filtered_by_department(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $exams = Department::factory()->create(['name' => 'Exams']);
        Report::factory()->forDepartment($exams)->create(['subject' => 'Leaked exam papers']);
        Report::factory()->forDepartment(Department::factory()->create())->create(['subject' => 'Missing canteen stock']);

        $this->actingAs($admin);

        Livewire::test('pages::staff.reports.index')
            ->set('department', (string) $exams->id)
            ->assertSee('Leaked exam papers')
            ->assertDontSee('Missing canteen stock');
    }

    public function test_every_report_gets_a_short_random_case_reference(): void
    {
        [$first, $second] = Report::factory()->count(2)->create();

        $this->assertMatchesRegularExpression('/^WB-[A-HJ-NP-Z2-9]{6}$/', $first->reference);
        $this->assertNotSame($first->reference, $second->reference);
    }

    public function test_list_shows_the_case_reference_not_the_tracking_token(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $report = Report::factory()->create();

        $this->actingAs($admin)
            ->get(route('staff.reports.index'))
            ->assertSee($report->reference)
            ->assertDontSee($report->tracking_token);
    }

    public function test_list_can_be_searched_by_case_reference(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $wanted = Report::factory()->create(['subject' => 'Fuel taken from workshop']);
        Report::factory()->create(['subject' => 'Hostel rooms sold']);

        $this->actingAs($admin);

        Livewire::test('pages::staff.reports.index')
            ->set('search', strtolower($wanted->reference))
            ->assertSee('Fuel taken from workshop')
            ->assertDontSee('Hostel rooms sold');
    }

    public function test_list_can_be_searched_by_tracking_token(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $wanted = Report::factory()->create(['subject' => 'Fuel taken from workshop']);
        Report::factory()->create(['subject' => 'Hostel rooms sold']);

        $this->actingAs($admin);

        Livewire::test('pages::staff.reports.index')
            ->set('search', strtolower($wanted->tracking_token))
            ->assertSee('Fuel taken from workshop')
            ->assertDontSee('Hostel rooms sold');
    }

    // ── Assignment ────────────────────────────────────────────────────────

    public function test_supervisor_assigns_a_case_to_an_investigator(): void
    {
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create(['supervisor_id' => $supervisor->id]);
        $report = Report::factory()->assignedTo($supervisor)->create();

        $this->actingAs($supervisor);

        Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->set('assigneeId', (string) $investigator->id)
            ->call('assign')
            ->assertHasNoErrors();

        $this->assertSame($investigator->id, $report->fresh()->assigned_to);
        $this->assertDatabaseHas('report_activities', [
            'report_id' => $report->id,
            'user_id' => $supervisor->id,
            'type' => ReportActivityTypeEnum::ASSIGNED->value,
            'to_value' => (string) $investigator->id,
        ]);
    }

    public function test_cases_cannot_be_assigned_to_inactive_or_non_case_staff(): void
    {
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $inactive = User::factory()->withRole(RoleEnum::INVESTIGATOR)->inactive()->create();
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $report = Report::factory()->assignedTo($supervisor)->create();

        $this->actingAs($supervisor);

        foreach ([$inactive, $admin] as $candidate) {
            Livewire::test('pages::staff.reports.show', ['report' => $report])
                ->set('assigneeId', (string) $candidate->id)
                ->call('assign')
                ->assertHasErrors(['assigneeId' => 'Choose an active investigator or supervisor.']);
        }

        $this->assertSame($supervisor->id, $report->fresh()->assigned_to);
    }

    public function test_staff_from_the_case_department_are_hidden_and_cannot_be_assigned(): void
    {
        $finance = Department::factory()->create();
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $insider = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create(['first_name' => 'Insider', 'department_id' => $finance->id, 'supervisor_id' => $supervisor->id]);
        $outsider = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create(['first_name' => 'Outsider', 'department_id' => Department::factory()->create()->id, 'supervisor_id' => $supervisor->id]);
        $report = Report::factory()->forDepartment($finance)->assignedTo($supervisor)->create();

        $this->actingAs($supervisor);

        Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->assertSee('Outsider')
            ->assertDontSee('Insider')
            ->set('assigneeId', (string) $insider->id)
            ->call('assign')
            ->assertHasErrors('assigneeId')
            ->set('assigneeId', (string) $outsider->id)
            ->call('assign')
            ->assertHasNoErrors();

        $this->assertSame($outsider->id, $report->fresh()->assigned_to);
    }

    public function test_reports_without_a_department_list_all_case_staff(): void
    {
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        User::factory()->withRole(RoleEnum::INVESTIGATOR)->create(['first_name' => 'Insider', 'department_id' => Department::factory()->create()->id, 'supervisor_id' => $supervisor->id]);
        $report = Report::factory()->assignedTo($supervisor)->create(['department_id' => null]);

        $this->actingAs($supervisor);

        Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->assertSee('Insider')
            ->assertDontSee('Show staff from');
    }

    public function test_same_department_staff_can_be_assigned_with_a_recorded_reason(): void
    {
        $finance = Department::factory()->create();
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $insider = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create(['department_id' => $finance->id, 'supervisor_id' => $supervisor->id]);
        $report = Report::factory()->forDepartment($finance)->assignedTo($supervisor)->create();

        $this->actingAs($supervisor);

        Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->set('includeSameDepartment', true)
            ->set('assigneeId', (string) $insider->id)
            ->call('assign')
            ->assertHasErrors(['assignmentReason' => 'required'])
            ->set('assignmentReason', 'Only investigator available in this region.')
            ->call('assign')
            ->assertHasNoErrors();

        $this->assertSame($insider->id, $report->fresh()->assigned_to);
        $this->assertSame(
            'Only investigator available in this region.',
            $report->activities()->where('type', ReportActivityTypeEnum::ASSIGNED)->sole()->body,
        );
    }

    public function test_people_with_the_same_name_are_told_apart_by_email_when_assigning(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $namesakes = collect(['tmoyo@example.com', 'tendai.moyo@example.com'])->map(
            fn (string $email): User => User::factory()->withRole(RoleEnum::INVESTIGATOR)
                ->create(['first_name' => 'Tendai', 'last_name' => 'Moyo', 'email' => $email]),
        );
        $report = Report::factory()->create(['department_id' => null]);

        $this->actingAs($admin);

        Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->assertSeeHtml('data-search="Tendai Moyo tmoyo@example.com')
            ->assertSeeHtml('data-search="Tendai Moyo tendai.moyo@example.com')
            ->set('assigneeId', (string) $namesakes[1]->id)
            ->call('assign')
            ->assertHasNoErrors();

        $this->assertSame($namesakes[1]->id, $report->fresh()->assigned_to);
    }

    public function test_a_deactivated_assignee_is_still_shown_in_the_assignment_box(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $report = Report::factory()->assignedTo($investigator)->create(['department_id' => null]);
        $investigator->update(['is_active' => false]);

        $this->actingAs($admin);

        Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->assertSee($investigator->email)
            ->assertDontSeeHtml('id="assignee-option-'.$investigator->id.'"');
    }

    public function test_supervisors_assign_only_within_their_own_team(): void
    {
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $teamMember = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create(['first_name' => 'Teammate', 'supervisor_id' => $supervisor->id]);
        $outsider = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create(['first_name' => 'Stranger']);
        $report = Report::factory()->assignedTo($supervisor)->create(['department_id' => null]);

        $this->actingAs($supervisor);

        Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->assertSee('Teammate')
            ->assertDontSee('Stranger')
            ->set('assigneeId', (string) $outsider->id)
            ->call('assign')
            ->assertHasErrors('assigneeId');

        $this->assertSame($supervisor->id, $report->fresh()->assigned_to);
        $this->assertNotNull($teamMember);
    }

    public function test_supervisor_who_unassigns_a_case_is_sent_back_to_the_list(): void
    {
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $report = Report::factory()->assignedTo($supervisor)->create(['department_id' => null]);

        $this->actingAs($supervisor);

        Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->set('assigneeId', '')
            ->call('assign')
            ->assertHasNoErrors()
            ->assertRedirect(route('staff.reports.index'));

        $this->assertNull($report->fresh()->assigned_to);
        $this->assertFalse($supervisor->can('view', $report->fresh()));
    }

    public function test_admins_can_assign_any_investigator_and_the_team_is_notified(): void
    {
        Notification::fake();
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create(['supervisor_id' => $supervisor->id]);
        $report = Report::factory()->create(['department_id' => null]);

        $this->actingAs($admin);

        Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->set('assigneeId', (string) $investigator->id)
            ->call('assign')
            ->assertHasNoErrors();

        $this->assertSame($investigator->id, $report->fresh()->assigned_to);
        Notification::assertSentTo([$investigator, $supervisor], CaseAssignedNotification::class);
        Notification::assertNotSentTo($admin, CaseAssignedNotification::class);
    }

    public function test_investigator_cannot_reassign_their_case(): void
    {
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $colleague = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $report = Report::factory()->assignedTo($investigator)->create();

        $this->actingAs($investigator);

        Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->set('assigneeId', (string) $colleague->id)
            ->call('assign')
            ->assertForbidden();

        $this->assertSame($investigator->id, $report->fresh()->assigned_to);
    }

    // ── Status ────────────────────────────────────────────────────────────

    public function test_a_new_case_is_marked_received_when_the_assigned_investigator_first_opens_it(): void
    {
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $report = Report::factory()->assignedTo($investigator)->create();

        $this->actingAs($investigator)
            ->get(route('staff.reports.show', $report))
            ->assertOk();

        $this->assertSame(ReportStatusEnum::RECEIVED, $report->fresh()->status);
        $this->assertDatabaseHas('report_activities', [
            'report_id' => $report->id,
            'user_id' => $investigator->id,
            'type' => ReportActivityTypeEnum::STATUS_CHANGED->value,
            'from_value' => ReportStatusEnum::SUBMITTED->value,
            'to_value' => ReportStatusEnum::RECEIVED->value,
        ]);
    }

    public function test_a_new_case_is_marked_received_when_a_supervisor_first_opens_it(): void
    {
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $report = Report::factory()->assignedTo(User::factory()->withRole(RoleEnum::INVESTIGATOR)->create(['supervisor_id' => $supervisor->id]))->create();

        $this->actingAs($supervisor)
            ->get(route('staff.reports.show', $report))
            ->assertOk();

        $this->assertSame(ReportStatusEnum::RECEIVED, $report->fresh()->status);
    }

    public function test_opening_a_case_again_or_further_along_records_no_status_change(): void
    {
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $newReport = Report::factory()->assignedTo($supervisor)->create();
        $reportUnderReview = Report::factory()->assignedTo($supervisor)->withStatus(ReportStatusEnum::UNDER_REVIEW)->create();

        $this->actingAs($supervisor);
        $this->get(route('staff.reports.show', $newReport))->assertOk();
        $this->get(route('staff.reports.show', $newReport))->assertOk();
        $this->get(route('staff.reports.show', $reportUnderReview))->assertOk();

        $this->assertSame(1, $newReport->activities()->count());
        $this->assertSame(0, $reportUnderReview->activities()->count());
        $this->assertSame(ReportStatusEnum::UNDER_REVIEW, $reportUnderReview->fresh()->status);
    }

    public function test_assigned_investigator_moves_case_forward_with_a_reason(): void
    {
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $report = Report::factory()->assignedTo($investigator)->withStatus(ReportStatusEnum::RECEIVED)->create();

        $this->actingAs($investigator);

        Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->set('statusReason', 'Initial documents verified.')
            ->call('changeStatus', ReportStatusEnum::UNDER_REVIEW->value)
            ->assertHasNoErrors();

        $this->assertSame(ReportStatusEnum::UNDER_REVIEW, $report->fresh()->status);
        $this->assertDatabaseHas('report_activities', [
            'report_id' => $report->id,
            'type' => ReportActivityTypeEnum::STATUS_CHANGED->value,
            'from_value' => ReportStatusEnum::RECEIVED->value,
            'to_value' => ReportStatusEnum::UNDER_REVIEW->value,
        ]);
        $this->assertSame('Initial documents verified.', $report->activities()->first()->body);
    }

    public function test_investigator_cannot_close_a_case(): void
    {
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $report = Report::factory()->assignedTo($investigator)->withStatus(ReportStatusEnum::RECEIVED)->create();

        $this->actingAs($investigator);

        Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->call('changeStatus', ReportStatusEnum::CLOSED->value)
            ->assertForbidden();

        $this->assertSame(ReportStatusEnum::RECEIVED, $report->fresh()->status);
    }

    public function test_supervisor_closes_a_case(): void
    {
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $report = Report::factory()->assignedTo($supervisor)->withStatus(ReportStatusEnum::UNDER_REVIEW)->create();

        $this->actingAs($supervisor);

        Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->set('statusReason', 'Duplicate of an existing case.')
            ->call('changeStatus', ReportStatusEnum::CLOSED->value)
            ->assertHasNoErrors();

        $this->assertSame(ReportStatusEnum::CLOSED, $report->fresh()->status);
    }

    /**
     * @return array<string, array{ReportStatusEnum, ReportStatusEnum}>
     */
    public static function finishingTransitions(): array
    {
        return [
            'resolve' => [ReportStatusEnum::INVESTIGATING, ReportStatusEnum::RESOLVED],
            'close' => [ReportStatusEnum::UNDER_REVIEW, ReportStatusEnum::CLOSED],
        ];
    }

    #[DataProvider('finishingTransitions')]
    public function test_resolving_or_closing_a_case_requires_a_recorded_outcome(ReportStatusEnum $from, ReportStatusEnum $to): void
    {
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $report = Report::factory()->assignedTo($supervisor)->withStatus($from)->create();

        $this->actingAs($supervisor);

        $component = Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->call('changeStatus', $to->value)
            ->assertHasErrors(['statusReason' => 'required']);

        $this->assertSame($from, $report->fresh()->status);

        $component
            ->set('statusReason', 'Allegation confirmed; disciplinary action taken.')
            ->call('changeStatus', $to->value)
            ->assertHasNoErrors();

        $this->assertSame($to, $report->fresh()->status);
        $this->assertSame(
            'Allegation confirmed; disciplinary action taken.',
            $report->activities()->where('to_value', $to->value)->sole()->body,
        );
    }

    public function test_status_change_that_skips_steps_is_refused(): void
    {
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $report = Report::factory()->assignedTo($supervisor)->withStatus(ReportStatusEnum::RECEIVED)->create();

        $this->actingAs($supervisor);

        Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->call('changeStatus', ReportStatusEnum::RESOLVED->value)
            ->assertForbidden();

        $this->assertSame(ReportStatusEnum::RECEIVED, $report->fresh()->status);
    }

    // ── Priority & notes ──────────────────────────────────────────────────

    public function test_supervisor_changes_priority_by_choosing_a_new_one(): void
    {
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $report = Report::factory()->assignedTo($supervisor)->create();

        $this->actingAs($supervisor);

        Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->set('priority', '3')
            ->assertHasNoErrors();

        $this->assertSame(3, $report->fresh()->priority);
        $this->assertDatabaseHas('report_activities', [
            'report_id' => $report->id,
            'type' => ReportActivityTypeEnum::PRIORITY_CHANGED->value,
            'from_value' => '2',
            'to_value' => '3',
        ]);
    }

    public function test_assigned_investigator_adds_a_note_shown_in_the_case_log(): void
    {
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $report = Report::factory()->assignedTo($investigator)->create();

        $this->actingAs($investigator);

        Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->set('note', 'Interviewed the procurement officer.')
            ->call('addNote')
            ->assertHasNoErrors()
            ->assertSet('note', '')
            ->assertSee('Interviewed the procurement officer.');

        $this->assertDatabaseHas('report_activities', [
            'report_id' => $report->id,
            'user_id' => $investigator->id,
            'type' => ReportActivityTypeEnum::NOTE_ADDED->value,
        ]);
    }

    public function test_the_assigned_investigators_first_note_moves_a_received_case_to_under_review(): void
    {
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $report = Report::factory()->assignedTo($investigator)->withStatus(ReportStatusEnum::RECEIVED)->create();

        $this->actingAs($investigator);

        Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->set('note', 'Requested the tender documents.')
            ->call('addNote')
            ->assertHasNoErrors();

        $this->assertSame(ReportStatusEnum::UNDER_REVIEW, $report->fresh()->status);
        $this->assertDatabaseHas('report_activities', [
            'report_id' => $report->id,
            'user_id' => $investigator->id,
            'type' => ReportActivityTypeEnum::STATUS_CHANGED->value,
            'from_value' => ReportStatusEnum::RECEIVED->value,
            'to_value' => ReportStatusEnum::UNDER_REVIEW->value,
        ]);
    }

    public function test_notes_by_a_supervisor_or_on_a_case_already_under_review_do_not_change_the_status(): void
    {
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create(['supervisor_id' => $supervisor->id]);
        $receivedCase = Report::factory()->assignedTo($investigator)->withStatus(ReportStatusEnum::RECEIVED)->create();
        $caseUnderReview = Report::factory()->assignedTo($investigator)->withStatus(ReportStatusEnum::UNDER_REVIEW)->create();

        $this->actingAs($supervisor);
        Livewire::test('pages::staff.reports.show', ['report' => $receivedCase])
            ->assertDontSee('Your first note will move this case')
            ->set('note', 'Please prioritise this one.')
            ->call('addNote')
            ->assertHasNoErrors();

        $this->actingAs($investigator);
        Livewire::test('pages::staff.reports.show', ['report' => $caseUnderReview])
            ->assertDontSee('Your first note will move this case')
            ->set('note', 'Follow-up call made.')
            ->call('addNote')
            ->assertHasNoErrors();

        $this->assertSame(ReportStatusEnum::RECEIVED, $receivedCase->fresh()->status);
        $this->assertSame(ReportStatusEnum::UNDER_REVIEW, $caseUnderReview->fresh()->status);
    }

    public function test_status_card_shows_the_current_status_and_when_it_was_reached(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 30));

        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $report = Report::factory()->assignedTo($investigator)->withStatus(ReportStatusEnum::RECEIVED)->create([
            'created_at' => now()->subDays(2),
        ]);

        $this->actingAs($investigator);

        Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->assertSee('Since 28 Nov 2026 (2 days ago)')
            ->assertSee('Assigned to you and ready for review.')
            ->assertSee('Your first note will move this case to Under Review.');
    }

    public function test_received_hint_reflects_who_holds_the_case(): void
    {
        $supervisor = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $teammate = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create(['first_name' => 'Tendai', 'last_name' => 'Moyo']);
        $unassigned = Report::factory()->withStatus(ReportStatusEnum::RECEIVED)->create();
        $assigned = Report::factory()->assignedTo($teammate)->withStatus(ReportStatusEnum::RECEIVED)->create();

        $this->actingAs($supervisor);

        Livewire::test('pages::staff.reports.show', ['report' => $unassigned])
            ->assertSee('Opened by staff. Assign an investigator to begin the review.');

        Livewire::test('pages::staff.reports.show', ['report' => $assigned])
            ->assertSee('Opened by staff. Waiting for Tendai Moyo to begin the review.');
    }

    public function test_the_viewers_own_name_is_marked_me_on_the_assignment(): void
    {
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create(['first_name' => 'Rudo', 'last_name' => 'Chari']);
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create(['first_name' => 'Farai', 'last_name' => 'Ncube', 'supervisor_id' => $supervisor->id]);
        $report = Report::factory()->assignedTo($investigator)->withStatus(ReportStatusEnum::UNDER_REVIEW)->create();

        $this->actingAs($investigator);
        Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->assertSeeText('Farai Ncube (me)');

        $this->actingAs($supervisor);
        Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->assertSeeText('Rudo Chari (me)')
            ->assertDontSeeText('Farai Ncube (me)');
    }

    public function test_investigators_are_told_why_closing_or_reopening_is_not_offered(): void
    {
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $openCase = Report::factory()->assignedTo($investigator)->withStatus(ReportStatusEnum::INVESTIGATING)->create();
        $resolvedCase = Report::factory()->assignedTo($investigator)->withStatus(ReportStatusEnum::RESOLVED)->create();

        $this->actingAs($investigator);

        Livewire::test('pages::staff.reports.show', ['report' => $openCase])
            ->assertSee('Move to Resolved')
            ->assertSee('Only a supervisor can close this case.');

        Livewire::test('pages::staff.reports.show', ['report' => $resolvedCase])
            ->assertSee('Only a supervisor can reopen this case.')
            ->assertDontSee('No status changes available to you.');
    }

    public function test_a_repeated_status_change_to_the_same_status_is_ignored(): void
    {
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $report = Report::factory()->assignedTo($investigator)->withStatus(ReportStatusEnum::RECEIVED)->create();

        $this->actingAs($investigator);

        Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->call('changeStatus', ReportStatusEnum::UNDER_REVIEW->value)
            ->call('changeStatus', ReportStatusEnum::UNDER_REVIEW->value)
            ->assertOk()
            ->assertHasNoErrors();

        $this->assertSame(ReportStatusEnum::UNDER_REVIEW, $report->fresh()->status);
        $this->assertSame(1, $report->activities()->where('type', ReportActivityTypeEnum::STATUS_CHANGED)->count());
    }

    public function test_a_stale_case_shows_a_warning_in_the_header(): void
    {
        $supervisor = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $report = Report::factory()->withStatus(ReportStatusEnum::UNDER_REVIEW)->create([
            'created_at' => now()->subDays((int) config('pitovault.stale_case_days') + 5),
        ]);

        $this->actingAs($supervisor);

        Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->assertSee('No update in');
    }

    public function test_status_reason_is_labelled_optional_unless_the_case_can_be_resolved_or_closed(): void
    {
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create(['supervisor_id' => $supervisor->id]);
        $report = Report::factory()->assignedTo($investigator)->withStatus(ReportStatusEnum::RECEIVED)->create();

        $this->actingAs($investigator);
        Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->assertSee('Move to Under Review')
            ->assertSee('Reason (optional, recorded in the case log)')
            ->assertDontSee('Reason (required to resolve or close)');

        $this->actingAs($supervisor);
        Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->assertSee('Move to Closed')
            ->assertSee('Close this case? The reporter will see it as closed.')
            ->assertSee('Reason (required to resolve or close)');
    }

    public function test_a_finished_case_offers_to_reopen_it(): void
    {
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $report = Report::factory()->assignedTo($supervisor)->withStatus(ReportStatusEnum::RESOLVED)->create();

        $this->actingAs($supervisor);

        Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->assertSee('Reopen as Investigating')
            ->assertDontSee('Move to Investigating');
    }

    public function test_the_list_shows_every_status_by_default_including_resolved_cases(): void
    {
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        Report::factory()->assignedTo($investigator)->create(['subject' => 'Open payroll case']);
        Report::factory()->assignedTo($investigator)->withStatus(ReportStatusEnum::RESOLVED)->create(['subject' => 'Resolved fuel case']);

        $this->actingAs($investigator)
            ->get(route('staff.reports.index'))
            ->assertOk()
            ->assertSee('Open payroll case')
            ->assertSee('Resolved fuel case');
    }

    public function test_count_tiles_show_each_view_and_filter_the_list(): void
    {
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        Report::factory()->assignedTo($investigator)->highPriority()->create(['subject' => 'Urgent tender case']);
        Report::factory()->assignedTo($investigator)->create(['subject' => 'Routine payroll case', 'priority' => 1]);
        Report::factory()->assignedTo($investigator)->withStatus(ReportStatusEnum::CLOSED)->create(['subject' => 'Closed canteen case']);
        Report::factory()->create(['subject' => 'Someone else case']);

        $this->actingAs($investigator);

        $page = Livewire::test('pages::staff.reports.index');

        $this->assertSame(
            ['open' => 2, 'reply' => 0, 'high' => 1, 'stale' => 0, 'finished' => 1, 'all' => 3],
            collect($page->instance()->caseTiles)->pluck('count', 'key')->all(),
        );

        $page->assertSee(e(route('staff.reports.index', ['status' => 'open', 'priority' => '3'])), false)
            ->call('showScope', 'high')
            ->assertSet('status', 'open')
            ->assertSet('priority', '3')
            ->assertSee('Urgent tender case')
            ->assertDontSee('Routine payroll case')
            ->call('showScope', 'finished')
            ->assertSee('Closed canteen case')
            ->assertDontSee('Urgent tender case');
    }

    public function test_count_tiles_follow_the_other_filters_and_clear_filters_resets_everything(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $exams = Department::factory()->create();
        Report::factory()->forDepartment($exams)->create(['subject' => 'Leaked exam papers']);
        Report::factory()->forDepartment(Department::factory()->create())->create(['subject' => 'Missing canteen stock']);

        $this->actingAs($admin);

        $page = Livewire::test('pages::staff.reports.index')
            ->set('department', (string) $exams->id)
            ->call('showScope', 'open');

        $this->assertSame(1, collect($page->instance()->caseTiles)->firstWhere('key', 'open')['count']);

        $page->assertSee('Clear filters')
            ->call('clearFilters')
            ->assertSet('department', '')
            ->assertSet('status', '')
            ->assertSee('Missing canteen stock')
            ->assertDontSee('Clear filters');
    }

    public function test_the_list_can_show_only_cases_received_between_two_dates(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        Report::factory()->create(['subject' => 'November case', 'created_at' => '2026-11-10 09:00']);
        Report::factory()->create(['subject' => 'October case', 'created_at' => '2026-10-10 09:00']);

        $this->actingAs($admin);

        $page = Livewire::withQueryParams(['from' => '2026-11-01', 'to' => '2026-11-30'])
            ->test('pages::staff.reports.index')
            ->assertSee('November case')
            ->assertDontSee('October case')
            ->assertSee('Received 1 – 30 Nov 2026')
            ->assertSee(e(route('staff.reports.index', ['from' => '2026-11-01', 'to' => '2026-11-30', 'status' => 'open'])), false);

        $this->assertSame(1, collect($page->instance()->caseTiles)->firstWhere('key', 'all')['count']);

        $page->call('clearReceivedBetween')
            ->assertSee('October case')
            ->assertDontSee('Received 1 – 30 Nov 2026');

        Livewire::withQueryParams(['from' => 'not-a-date', 'to' => '2026-11-30'])
            ->test('pages::staff.reports.index')
            ->assertSee('October case');
    }

    public function test_the_stale_filter_lists_only_open_cases_without_a_recent_status_change(): void
    {
        $old = now()->subDays((int) config('pitovault.stale_case_days') + 1);
        $stale = Report::factory()->withStatus(ReportStatusEnum::UNDER_REVIEW)->create(['subject' => 'Untouched stale case', 'created_at' => $old]);
        $movedRecently = Report::factory()->withStatus(ReportStatusEnum::UNDER_REVIEW)->create(['subject' => 'Recently moved case', 'created_at' => $old]);
        Report::factory()->withStatus(ReportStatusEnum::CLOSED)->create(['subject' => 'Old finished case', 'created_at' => $old]);

        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $movedRecently->transitionTo(ReportStatusEnum::INVESTIGATING, $admin);

        $this->actingAs($admin);

        Livewire::withQueryParams(['status' => 'stale'])
            ->test('pages::staff.reports.index')
            ->assertSee($stale->subject)
            ->assertDontSee('Recently moved case')
            ->assertDontSee('Old finished case');
    }

    // ── Keeping open pages up to date ─────────────────────────────────────

    public function test_a_status_change_from_an_out_of_date_page_is_stopped_and_the_page_reloaded(): void
    {
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create([
            'first_name' => 'Farai', 'last_name' => 'Ncube', 'supervisor_id' => $supervisor->id,
        ]);
        $report = Report::factory()->assignedTo($investigator)->withStatus(ReportStatusEnum::UNDER_REVIEW)->create();

        $this->actingAs($supervisor);
        $supervisorPage = Livewire::test('pages::staff.reports.show', ['report' => $report]);

        $report->fresh()->transitionTo(ReportStatusEnum::INVESTIGATING, $investigator);

        $supervisorPage
            ->set('statusReason', 'Not worth pursuing.')
            ->call('changeStatus', ReportStatusEnum::CLOSED->value)
            ->assertHasNoErrors()
            ->assertSee('Updated by Farai Ncube')
            ->assertSee('Move to Resolved');

        $this->assertSame(ReportStatusEnum::INVESTIGATING, $report->fresh()->status);
        $this->assertSame(1, $report->activities()->where('type', ReportActivityTypeEnum::STATUS_CHANGED)->count());
    }

    public function test_assignment_and_priority_changes_from_an_out_of_date_page_are_stopped(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $otherAdmin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $first = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $second = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $report = Report::factory()->withStatus(ReportStatusEnum::RECEIVED)->create(['priority' => 2]);

        $this->actingAs($admin);
        $page = Livewire::test('pages::staff.reports.show', ['report' => $report]);

        $report->fresh()->assignTo($first, $otherAdmin);

        $page->set('assigneeId', (string) $second->id)->call('assign')->assertHasNoErrors();
        $this->assertSame($first->id, $report->fresh()->assigned_to);

        $report->fresh()->changePriority(1, $otherAdmin);

        $page->set('priority', '3')
            ->assertSet('priority', '1');
        $this->assertSame(1, $report->fresh()->priority);
    }

    public function test_polling_shows_changes_made_by_others_but_not_your_own(): void
    {
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create([
            'first_name' => 'Farai', 'last_name' => 'Ncube', 'supervisor_id' => $supervisor->id,
        ]);
        $report = Report::factory()->assignedTo($investigator)->withStatus(ReportStatusEnum::UNDER_REVIEW)->create();

        $this->actingAs($supervisor);
        $page = Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->set('note', 'Supervisor check-in.')
            ->call('addNote')
            ->call('checkForUpdates')
            ->assertDontSee('Updated by');

        $report->fresh()->transitionTo(ReportStatusEnum::INVESTIGATING, $investigator);

        $page->call('checkForUpdates')
            ->assertSee('Updated by Farai Ncube')
            ->assertSee('Move to Resolved')
            ->call('dismissUpdateBanner')
            ->assertDontSee('Updated by');
    }

    public function test_polling_leaves_a_case_the_viewer_can_no_longer_see(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $teamMember = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create(['supervisor_id' => $supervisor->id]);
        $outsider = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $report = Report::factory()->assignedTo($teamMember)->withStatus(ReportStatusEnum::UNDER_REVIEW)->create();

        $this->actingAs($supervisor);
        $page = Livewire::test('pages::staff.reports.show', ['report' => $report]);

        $report->fresh()->assignTo($outsider, $admin);

        $page->call('checkForUpdates')->assertRedirect(route('staff.reports.index'));
    }

    public function test_empty_note_is_rejected(): void
    {
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $report = Report::factory()->assignedTo($supervisor)->withStatus(ReportStatusEnum::RECEIVED)->create();

        $this->actingAs($supervisor);

        Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->set('note', '')
            ->call('addNote')
            ->assertHasErrors(['note' => 'required']);

        $this->assertSame(0, $report->activities()->count());
    }
}
