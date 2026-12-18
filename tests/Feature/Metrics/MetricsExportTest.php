<?php

namespace Tests\Feature\Metrics;

use App\Enums\RoleEnum;
use App\Models\Department;
use App\Models\Report;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class MetricsExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2026-11-18 12:00'));
    }

    public function test_admins_download_overview_numbers_for_the_chosen_period_without_report_content(): void
    {
        $report = Report::factory()->create(['subject' => 'Secret tender rigging']);
        $this->actingAs(User::factory()->withRole(RoleEnum::ADMIN)->create());

        $response = $this->get(route('staff.metrics.export', ['section' => 'overview', 'period' => 'this_month']));

        $response->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertDownload(Str::slug(config('app.name')).'-metrics-overview-2026-11-01-to-2026-11-30.csv');

        $csv = $response->streamedContent();
        $this->assertStringContainsString('Measure,"1 – 30 Nov 2026","1 – 31 Oct 2026",Change', $csv);
        $this->assertStringContainsString('"New reports",1,0,1', $csv);
        $this->assertStringContainsString('2026-11-18,1,0', $csv);
        $this->assertStringNotContainsString($report->subject, $csv);
        $this->assertStringNotContainsString($report->tracking_token, $csv);
    }

    public function test_team_and_staff_exports_are_for_admins_and_member_exports_for_supervisors(): void
    {
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create(['first_name' => 'Farai', 'supervisor_id' => $supervisor->id]);
        Report::factory()->assignedTo($investigator)->create();

        $this->actingAs($investigator);
        $this->get(route('staff.metrics.export', ['section' => 'teams']))->assertForbidden();
        $this->get(route('staff.metrics.export', ['section' => 'staff']))->assertForbidden();
        $this->get(route('staff.metrics.export', ['section' => 'members']))->assertForbidden();
        $this->get(route('staff.metrics.export', ['section' => 'reports']))->assertOk();

        $this->actingAs($supervisor);
        $this->get(route('staff.metrics.export', ['section' => 'teams']))->assertForbidden();
        $members = $this->get(route('staff.metrics.export', ['section' => 'members']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Farai', $members);

        $this->actingAs(User::factory()->withRole(RoleEnum::ADMIN)->create());
        $this->get(route('staff.metrics.export', ['section' => 'staff']))->assertOk();
        $this->get(route('staff.metrics.export', ['section' => 'teams']))->assertOk();
        $this->get('/staff/metrics/export/everything')->assertNotFound();
    }

    public function test_exports_say_what_they_cover_and_give_rate_changes_in_points(): void
    {
        Report::factory()->create();
        $this->actingAs(User::factory()->withRole(RoleEnum::ADMIN)->create());

        $csv = $this->get(route('staff.metrics.export', ['section' => 'overview', 'period' => 'this_month', 'group' => 'week']))->streamedContent();

        $this->assertStringStartsWith('Scope,"Whole organisation"', $csv);
        $this->assertStringContainsString('Period,"1 – 30 Nov 2026",2026-11-01,2026-11-30', $csv);
        $this->assertStringContainsString('"Compared with","1 – 31 Oct 2026",2026-10-01,2026-10-31', $csv);
        $this->assertStringContainsString('Change,"Change unit",Outcome', $csv);
        $this->assertStringContainsString('"New reports",1,0,1,count,"More activity"', $csv);
        $this->assertStringContainsString('"Resolution rate (%)",0,,,"percentage points","No comparison"', $csv);
        $this->assertStringContainsString('"Week starting","New reports","Resolved or closed"', $csv);
        $this->assertStringContainsString('2026-11-16,1,0', $csv);
    }

    public function test_breakdowns_include_shares_and_typed_names_cannot_run_as_formulas(): void
    {
        $department = Department::factory()->create(['name' => '=HYPERLINK("https://evil.test","Click")']);
        Report::factory()->create(['department_id' => $department->id]);
        Report::factory()->create(['department_id' => null]);
        $this->actingAs(User::factory()->withRole(RoleEnum::ADMIN)->create());

        $csv = $this->get(route('staff.metrics.export', ['section' => 'reports']))->streamedContent();

        $this->assertStringContainsString('Breakdown,Value,"New reports","Share of new reports (%)"', $csv);
        $this->assertStringContainsString(',1,50', $csv);
        $this->assertStringContainsString('"\'=HYPERLINK(', $csv);
        $this->assertStringNotContainsString(',"=HYPERLINK(', $csv);
    }
}
