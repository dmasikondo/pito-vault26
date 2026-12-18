<?php

namespace Tests\Feature\Metrics;

use App\Enums\ReportCategoryEnum;
use App\Enums\ReportStatusEnum;
use App\Enums\RoleEnum;
use App\Models\Report;
use App\Models\User;
use App\Support\Metrics\MetricsScope;
use App\Support\Metrics\Period;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MetricsInsightsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2026-11-18 12:00'));
        $this->admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
    }

    /**
     * @return array<string, array{key: string, tone: string, icon: string, text: string, href: ?string}>
     */
    private function insights(?User $user = null): array
    {
        return collect((new MetricsScope($user ?? $this->admin, Period::preset('this_month')))->insights())->keyBy('key')->all();
    }

    public function test_insights_state_what_needs_attention_and_how_the_period_went(): void
    {
        $fraud = ReportCategoryEnum::cases()[0];
        $theft = ReportCategoryEnum::cases()[1];

        Report::factory()->count(2)->create(['category' => $fraud, 'priority' => 3]);
        Report::factory()->create(['category' => $theft]);
        Report::factory()->create(['category' => $theft, 'created_at' => now()->subDays(40)]);
        Report::factory()->withStatus(ReportStatusEnum::CLOSED)->create(['category' => $fraud, 'created_at' => now()->subMonth()]);

        $insights = $this->insights();

        $this->assertSame('1 open case has had no status change in the last 14 days.', $insights['stale']['text']);
        $this->assertSame('warning', $insights['stale']['tone']);
        $this->assertSame('2 high-priority cases are open.', $insights['high']['text']);
        $this->assertStringStartsWith('3 reports came in and 0 cases were resolved or closed: 3 more arrived than were finished.', $insights['intake']['text']);
        $this->assertStringContainsString('not the same cases', $insights['intake']['text']);
        $this->assertSame('New reports rose from 2 to 3 (+50%) compared with 1 – 31 Oct 2026.', $insights['volume']['text']);
        $this->assertSame($fraud->label().' was the most reported category: 2 of 3 new reports (67%).', $insights['category']['text']);
        $this->assertArrayNotHasKey('team', $insights);
    }

    public function test_tied_categories_are_named_together_and_a_quiet_period_says_little(): void
    {
        $this->assertSame([], $this->insights());

        Report::factory()->create(['category' => ReportCategoryEnum::cases()[0]]);
        Report::factory()->create(['category' => ReportCategoryEnum::cases()[1]]);

        $this->assertStringContainsString(' and ', $this->insights()['category']['text']);
        $this->assertStringContainsString('with 1 new reports each', $this->insights()['category']['text']);
    }

    public function test_finishing_more_than_arrived_is_not_flagged_as_a_problem(): void
    {
        $old = Report::factory()->withStatus(ReportStatusEnum::INVESTIGATING)->create(['created_at' => now()->subMonths(2)]);
        $old->transitionTo(ReportStatusEnum::RESOLVED, $this->admin, 'Done.');

        $intake = $this->insights()['intake'];

        $this->assertSame('info', $intake['tone']);
        $this->assertStringStartsWith('0 reports came in and 1 cases were resolved or closed: 1 more were finished than arrived.', $intake['text']);
    }

    public function test_administrators_are_told_which_team_carries_more_than_the_average_caseload(): void
    {
        $busy = User::factory()->withRole(RoleEnum::SUPERVISOR)->create(['first_name' => 'Busy', 'last_name' => 'Lead']);
        $calm = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $busyMember = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create(['supervisor_id' => $busy->id]);
        User::factory()->withRole(RoleEnum::INVESTIGATOR)->create(['supervisor_id' => $calm->id]);
        Report::factory()->assignedTo($busyMember)->count(3)->create();
        Report::factory()->assignedTo($calm)->create();

        $this->assertSame("Busy Lead's team holds 3 open cases per investigator, above the average team (2).", $this->insights()['team']['text']);
        $this->assertArrayNotHasKey('team', $this->insights($busy));
    }

    public function test_the_page_shows_the_insights_section(): void
    {
        Report::factory()->create(['priority' => 3]);

        Livewire::actingAs($this->admin)
            ->test('pages::staff.metrics.index')
            ->assertSee('Operational insights')
            ->assertSee('1 high-priority case is open.')
            ->assertSee('Reporting performance')
            ->assertSee('Current position');
    }
}
