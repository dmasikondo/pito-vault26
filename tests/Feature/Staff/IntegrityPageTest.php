<?php

namespace Tests\Feature\Staff;

use App\Enums\RoleEnum;
use App\Models\IntegritySeal;
use App\Models\Report;
use App\Models\Setting;
use App\Models\User;
use App\Support\Integrity\IntegrityChain;
use App\Support\Integrity\IntegrityCheckHistory;
use App\Support\Integrity\IntegrityCheckResult;
use App\Support\ReportEncrypter;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class IntegrityPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_admins_reach_the_integrity_page_from_the_sidebar(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('href="'.route('staff.integrity').'"', false);

        $this->actingAs($admin)->get(route('staff.integrity'))
            ->assertOk()
            ->assertSee('Record integrity')
            ->assertSee('No check has been run yet');
    }

    public function test_supervisors_and_investigators_cannot_open_the_page_or_see_the_link(): void
    {
        foreach ([RoleEnum::SUPERVISOR, RoleEnum::INVESTIGATOR] as $role) {
            $user = User::factory()->withRole($role)->create();

            $this->actingAs($user)->get(route('staff.integrity'))->assertForbidden();
            $this->actingAs($user)->get(route('dashboard'))
                ->assertOk()
                ->assertDontSee('href="'.route('staff.integrity').'"', false);
        }
    }

    public function test_an_admin_runs_a_check_and_sees_that_every_record_is_unchanged(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create(['first_name' => 'Rudo', 'last_name' => 'Moyo']);
        Report::factory()->count(3)->create();

        Livewire::actingAs($admin)->test('pages::staff.integrity.index')
            ->call('runCheck')
            ->assertSee('All records are unchanged')
            ->assertSee('All 3 sealed records matched their seals')
            ->assertSee('Rudo Moyo');

        $check = app(IntegrityCheckHistory::class)->latest();
        $this->assertSame('Rudo Moyo', $check['checked_by']);
        $this->assertSame(3, $check['seals_checked']);
        $this->assertFalse($check['files_checked']);
    }

    public function test_problems_are_listed_with_a_link_to_the_affected_case(): void
    {
        $admin = User::factory()->withRole(RoleEnum::SUPERADMIN)->create();
        $report = Report::factory()->create();
        DB::table('reports')->where('id', $report->id)->update(['body' => app(ReportEncrypter::class)->encryptString('Rewritten.')]);

        Livewire::actingAs($admin)->test('pages::staff.integrity.index')
            ->call('runCheck')
            ->assertSee('1 integrity discrepancy detected')
            ->assertSee('Some records no longer match their stored integrity seals. Technical investigation is required.')
            ->assertSee('The report submission sealed in #1 has been changed since it was sealed.')
            ->assertSee($report->reference)
            ->assertSee(route('staff.reports.show', $report->uuid))
            ->assertSee('What to do next')
            ->assertSee('does not show who caused the change');
    }

    public function test_findings_are_paginated_grouped_by_report_and_can_be_filtered(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $reports = Report::factory()->count(26)->create();
        $this->rewriteEveryReportBody();

        $page = Livewire::actingAs($admin)->test('pages::staff.integrity.index')
            ->call('runCheck')
            ->assertSee('26 integrity discrepancies detected');

        $this->assertSame(10, $page->instance()->groupsPage->count());
        $this->assertSame(26, $page->instance()->typeCounts['report']);
        $this->assertSame(['record_changed' => 26], $page->instance()->kindCounts);

        $page->set('view', 'list');
        $this->assertSame(25, $page->instance()->findingsPage->count());
        $this->assertSame(26, $page->instance()->findingsPage->total());

        $page->set('search', $reports[3]->reference)
            ->assertSee($reports[3]->reference)
            ->assertDontSee($reports[4]->reference);
        $this->assertSame(1, $page->instance()->filteredProblems->count());

        $page->call('clearFilters')
            ->call('filterBy', 'type', 'activity');
        $this->assertSame(0, $page->instance()->filteredProblems->count());
        $page->assertSee('No findings match these filters.');
    }

    private function rewriteEveryReportBody(): void
    {
        DB::table('reports')->update(['body' => app(ReportEncrypter::class)->encryptString('Rewritten.')]);
    }

    public function test_the_daily_check_result_is_shown_on_the_page(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        Report::factory()->create();

        $this->artisan('pitovault:verify-integrity')->assertSuccessful();

        $this->actingAs($admin)->get(route('staff.integrity'))
            ->assertOk()
            ->assertSee('All records are unchanged')
            ->assertSee('Command line');
    }

    public function test_every_run_is_kept_in_the_history_with_how_it_was_started_and_how_long_it_took(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create(['first_name' => 'Rudo', 'last_name' => 'Moyo']);
        Report::factory()->create();

        $this->artisan('pitovault:verify-integrity --notify')->assertSuccessful();
        Livewire::actingAs($admin)->test('pages::staff.integrity.index')->call('runCheck', true);

        $runs = app(IntegrityCheckHistory::class)->runs();
        $this->assertCount(2, $runs);
        $this->assertSame(['Rudo Moyo', 'page', true, 'passed', 1, 0], [$runs[0]['checked_by'], $runs[0]['source'], $runs[0]['files_checked'], $runs[0]['outcome'], $runs[0]['seals_checked'], $runs[0]['problems']]);
        $this->assertIsInt($runs[0]['duration_ms']);
        $this->assertSame(['command', true, 1], [$runs[1]['source'], $runs[1]['notified'], $runs[1]['notified_count']]);

        $this->actingAs($admin)->get(route('staff.integrity'))
            ->assertSee('Verification history')
            ->assertSee('Records and evidence files')
            ->assertSee('Automatic or command line, emailed')
            ->assertSee('queued the result email for 1 administrator');
    }

    public function test_the_history_keeps_only_the_most_recent_runs(): void
    {
        $history = app(IntegrityCheckHistory::class);
        $result = new IntegrityCheckResult([], 0);

        foreach (range(1, IntegrityCheckHistory::LOG_LIMIT + 5) as $run) {
            $history->record($result, false, durationMs: $run);
        }

        $this->assertCount(IntegrityCheckHistory::LOG_LIMIT, $history->runs());
        $this->assertSame(IntegrityCheckHistory::LOG_LIMIT + 5, $history->runs()[0]['duration_ms']);
    }

    public function test_a_check_that_fails_to_run_is_recorded_and_never_shown_as_verified(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        Report::factory()->create();

        Livewire::actingAs($admin)->test('pages::staff.integrity.index')->call('runCheck')->assertSee('All records are unchanged');

        $this->mock(IntegrityChain::class)->shouldReceive('verify')->andThrow(new \RuntimeException('Database went away'));

        Livewire::actingAs($admin)->test('pages::staff.integrity.index')
            ->call('runCheck')
            ->assertSet('checkError', fn (string $message): bool => str_contains($message, 'could not be completed'))
            ->assertSee('The most recent check did not complete')
            ->assertDontSee('All records are unchanged')
            ->assertSeeHtml('data-integrity-status="attention"');

        $run = app(IntegrityCheckHistory::class)->runs()[0];
        $this->assertSame(['error', 'RuntimeException'], [$run['outcome'], $run['error']]);
        $this->assertStringNotContainsString('Database went away', json_encode($run));
    }

    public function test_only_one_check_runs_from_the_page_at_a_time(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $lock = Cache::lock('integrity-check-page', 60);
        $lock->get();

        Livewire::actingAs($admin)->test('pages::staff.integrity.index')
            ->call('runCheck')
            ->assertSet('checkError', fn (string $message): bool => str_contains($message, 'already running'));

        $this->assertSame([], app(IntegrityCheckHistory::class)->runs());
        $lock->release();
    }

    public function test_a_passed_check_becomes_overdue_after_a_day_without_one(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        Report::factory()->create();
        $this->artisan('pitovault:verify-integrity')->assertSuccessful();

        $this->travel(27)->hours();

        $this->actingAs($admin)->get(route('staff.integrity'))
            ->assertSee('The daily check is overdue')
            ->assertSee('data-integrity-status="attention"', false);
    }

    public function test_checks_only_read_and_never_change_seals_or_records(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        Report::factory()->count(2)->create();
        $this->rewriteEveryReportBody();
        $before = [DB::table('integrity_seals')->orderBy('sequence')->get()->toArray(), DB::table('reports')->orderBy('id')->get()->toArray()];

        Livewire::actingAs($admin)->test('pages::staff.integrity.index')->call('runCheck', true)->assertSee('2 integrity discrepancies detected');

        $this->assertEquals($before, [DB::table('integrity_seals')->orderBy('sequence')->get()->toArray(), DB::table('reports')->orderBy('id')->get()->toArray()]);
    }

    public function test_the_latest_seal_and_the_daily_schedule_are_shown(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        Report::factory()->create();
        $seal = IntegritySeal::query()->orderByDesc('sequence')->first();

        $this->actingAs($admin)->get(route('staff.integrity'))
            ->assertSee('#'.$seal->sequence)
            ->assertSee($seal->hash)
            ->assertSee('Copy the seal code')
            ->assertDontSee('@js(', false)
            ->assertSee('Every day at 06:00')
            ->assertSee('Next run');
    }

    public function test_a_check_saved_before_findings_were_labelled_still_shows_its_findings(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        Setting::put(IntegrityCheckHistory::SETTING_KEY, [
            'checked_at' => now()->toIso8601String(),
            'checked_by' => null,
            'files_checked' => false,
            'seals_checked' => 3,
            'latest_sequence' => 3,
            'latest_hash' => str_repeat('b', 64),
            'problems' => [['message' => 'Seal #2 has been altered.', 'case_reference' => null, 'report_uuid' => null]],
        ]);

        $this->actingAs($admin)->get(route('staff.integrity'))
            ->assertOk()
            ->assertSee('1 integrity discrepancy detected')
            ->assertSee('Seal #2 has been altered.')
            ->assertSee('saved before findings were labelled');
    }

    public function test_failed_checks_say_how_many_sealed_records_are_affected_and_how_many_matched(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $reports = Report::factory()->count(3)->create();
        DB::table('reports')->whereIn('id', [$reports[0]->id, $reports[1]->id])->update(['body' => app(ReportEncrypter::class)->encryptString('Rewritten.')]);
        DB::table('report_activities')->insert(['report_id' => $reports[2]->id, 'type' => 'note_added', 'created_at' => now(), 'updated_at' => now()]);

        $page = Livewire::actingAs($admin)->test('pages::staff.integrity.index')
            ->call('runCheck')
            ->assertSee('3 integrity discrepancies detected')
            ->assertSee('2 of 3 sealed records affected')
            ->assertSee('(67%)')
            ->assertSee('1 sealed record matched its seal')
            ->assertSee('1 record with no seal, added outside PitoVault')
            ->assertSee('Evidence file contents were not checked in this run');

        $this->assertSame(['total' => 3, 'affected' => 2, 'matched' => 1, 'unsealed' => 1, 'chain' => 0], $page->instance()->recordSummary);
    }

    public function test_a_record_with_several_findings_counts_once(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $report = Report::factory()->create();
        DB::table('reports')->where('id', $report->id)->update(['body' => app(ReportEncrypter::class)->encryptString('Rewritten.')]);
        DB::table('integrity_seals')->where('sequence', 1)->update(['content_hash' => str_repeat('c', 64)]);

        $page = Livewire::actingAs($admin)->test('pages::staff.integrity.index')
            ->call('runCheck')
            ->assertSee('2 integrity discrepancies detected')
            ->assertSee('1 of 1 sealed record affected')
            ->assertSee('No sealed record matched its seal');

        $this->assertSame(1, $page->instance()->recordSummary['affected']);
    }
}
