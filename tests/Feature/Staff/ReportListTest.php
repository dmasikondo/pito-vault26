<?php

namespace Tests\Feature\Staff;

use App\Enums\ReportStatusEnum;
use App\Enums\RoleEnum;
use App\Models\Report;
use App\Models\ReportMessage;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ReportListTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $this->actingAs($this->admin);
    }

    public function test_cases_are_grouped_by_status_in_workflow_order(): void
    {
        Report::factory()->withStatus(ReportStatusEnum::INVESTIGATING)->create(['subject' => 'Investigated case']);
        Report::factory()->withStatus(ReportStatusEnum::RESOLVED)->create(['subject' => 'Resolved case']);
        Report::factory()->create(['subject' => 'New case']);

        Livewire::test('pages::staff.reports.index')
            ->set('status', '')
            ->assertSeeInOrder(['group-submitted-heading', 'New case', 'group-investigating-heading', 'Investigated case', 'group-resolved-heading', 'Resolved case'], false)
            ->assertDontSee('group-under_review-heading', false)
            ->assertSee('3 cases');
    }

    public function test_choosing_one_status_shows_a_flat_paged_list(): void
    {
        Report::factory()->withStatus(ReportStatusEnum::INVESTIGATING)->create(['subject' => 'Investigated case']);
        Report::factory()->create(['subject' => 'New case']);

        Livewire::test('pages::staff.reports.index')
            ->set('status', ReportStatusEnum::INVESTIGATING->value)
            ->assertSee('Investigated case')
            ->assertDontSee('New case')
            ->assertDontSee('group-investigating-heading', false);
    }

    public function test_a_long_group_shows_its_first_cases_then_more_on_request(): void
    {
        Report::factory()->count(12)->sequence(fn ($sequence) => ['subject' => 'Case number '.($sequence->index + 1)])->create();

        $page = Livewire::test('pages::staff.reports.index')->set('sort', 'oldest');

        $this->assertSame(10, preg_match_all('/\sdata-case-row\s/', $page->html()));
        $page->assertSee('Show more (2 not shown)')
            ->call('showMore', ReportStatusEnum::SUBMITTED->value)
            ->assertDontSee('Show more');
        $this->assertSame(12, preg_match_all('/\sdata-case-row\s/', $page->html()));
    }

    public function test_cases_can_be_sorted(): void
    {
        $this->travelTo(now()->subDays(5));
        Report::factory()->create(['subject' => 'Older high case', 'priority' => 3]);
        $this->travelBack();
        Report::factory()->create(['subject' => 'Newer low case', 'priority' => 1]);

        $page = Livewire::test('pages::staff.reports.index');

        $page->assertSeeInOrder(['Older high case', 'Newer low case'])
            ->set('sort', 'newest')
            ->assertSeeInOrder(['Newer low case', 'Older high case'])
            ->set('sort', 'oldest')
            ->assertSeeInOrder(['Older high case', 'Newer low case'])
            ->set('sort', 'waiting')
            ->assertSeeInOrder(['Older high case', 'Newer low case']);
    }

    public function test_one_filter_chip_can_be_removed_and_the_others_stay(): void
    {
        Report::factory()->create(['subject' => 'Low case', 'priority' => 1, 'category' => 'fraud']);
        Report::factory()->create(['subject' => 'High case', 'priority' => 3, 'category' => 'fraud']);

        Livewire::test('pages::staff.reports.index')
            ->set('category', 'fraud')
            ->set('status', ReportStatusEnum::SUBMITTED->value)
            ->set('priority', '3')
            ->assertSee('Remove the filter High priority')
            ->assertDontSee('Low case')
            ->call('clearFilter', 'priority')
            ->assertSet('priority', '')
            ->assertSet('category', 'fraud')
            ->assertSet('status', ReportStatusEnum::SUBMITTED->value)
            ->assertSee('Low case')
            ->call('clearFilter', 'groupLimits')
            ->assertSet('category', 'fraud');
    }

    public function test_rows_never_show_the_report_text(): void
    {
        Report::factory()->create(['subject' => 'Canteen stock', 'body' => 'The storeman takes rice home every Friday evening.']);

        Livewire::test('pages::staff.reports.index')
            ->assertSee('Canteen stock')
            ->assertDontSee('takes rice home');
    }

    public function test_cases_with_activity_after_the_list_opened_are_marked(): void
    {
        $quiet = Report::factory()->create(['subject' => 'Quiet case']);
        $busy = Report::factory()->create(['subject' => 'Busy case']);
        ReportMessage::factory()->for($quiet)->create();

        $page = Livewire::test('pages::staff.reports.index')->assertDontSee('data-new-activity', false);

        ReportMessage::factory()->for($busy)->create();

        $html = $page->call('$refresh')->html();
        $this->assertSame(1, substr_count($html, 'data-new-activity'));
        $this->assertMatchesRegularExpression('/Busy case<\/span>(?:(?!data-case-row).)*data-new-activity/s', $html);
    }

    public function test_admins_can_narrow_the_list_to_one_team(): void
    {
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create(['first_name' => 'Chipo', 'last_name' => 'Mutasa']);
        $teamMember = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create(['supervisor_id' => $supervisor->id]);
        $outsider = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $supervisorsCase = Report::factory()->assignedTo($supervisor)->create();
        $teamCase = Report::factory()->assignedTo($teamMember)->create();
        $otherCase = Report::factory()->assignedTo($outsider)->create();

        Livewire::actingAs(User::factory()->withRole(RoleEnum::ADMIN)->create())
            ->withQueryParams(['team' => $supervisor->uuid])
            ->test('pages::staff.reports.index')
            ->assertSee('Team: Chipo Mutasa')
            ->assertSee($supervisorsCase->reference)
            ->assertSee($teamCase->reference)
            ->assertDontSee($otherCase->reference)
            ->call('clearFilter', 'team')
            ->assertSee($otherCase->reference);
    }

    public function test_the_team_filter_is_ignored_for_supervisors(): void
    {
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $otherSupervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $teamMember = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create(['supervisor_id' => $supervisor->id]);
        $teamCase = Report::factory()->assignedTo($teamMember)->create();

        Livewire::actingAs($supervisor)
            ->withQueryParams(['team' => $otherSupervisor->uuid])
            ->test('pages::staff.reports.index')
            ->assertDontSee('Team:')
            ->assertSee($teamCase->reference);
    }
}
