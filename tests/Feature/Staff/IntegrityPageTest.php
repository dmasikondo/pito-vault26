<?php

namespace Tests\Feature\Staff;

use App\Enums\RoleEnum;
use App\Models\Report;
use App\Models\User;
use App\Support\Integrity\IntegrityCheckHistory;
use App\Support\ReportEncrypter;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            ->assertSee('by Rudo Moyo');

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
            ->assertSee('1 problem found')
            ->assertSee('The report submission sealed in #1 has been changed since it was sealed.')
            ->assertSee(route('staff.reports.show', $report->uuid))
            ->assertSee('What to do next');
    }

    public function test_the_problem_list_scrolls_only_when_it_has_more_than_25_entries(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        Report::factory()->count(25)->create();
        $this->rewriteEveryReportBody();

        $page = Livewire::actingAs($admin)->test('pages::staff.integrity.index')
            ->call('runCheck')
            ->assertSee('25 problems found')
            ->assertDontSeeHtml('data-problems-scroll');

        Report::factory()->create();
        $this->rewriteEveryReportBody();

        $page->call('runCheck')
            ->assertSee('26 problems found')
            ->assertSeeHtml('data-problems-scroll');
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
            ->assertSee('by the daily automatic check');
    }
}
