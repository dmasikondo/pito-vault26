<?php

namespace Tests\Feature\Seeders;

use App\Enums\ReportStatusEnum;
use App\Models\Report;
use App\Models\ReportActivity;
use App\Models\User;
use App\Support\Integrity\IntegrityChain;
use Database\Seeders\DemoReportSeeder;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DemoReportSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('pitovault.attachments.disk'));
        Notification::fake();
        $this->seed([RoleSeeder::class, DepartmentSeeder::class]);
    }

    public function test_seeds_demo_cases_with_history_and_an_intact_integrity_chain(): void
    {
        $this->seed(DemoReportSeeder::class);

        $this->assertSame(DemoReportSeeder::REPORT_COUNT, Report::count());
        $this->assertTrue(app(IntegrityChain::class)->verify(checkFiles: true)->passed());

        $quotes = Report::all()->firstWhere('subject', 'Quotes for workshop tools appear to be inflated');
        $this->assertSame(ReportStatusEnum::INVESTIGATING, $quotes->status);
        $this->assertSame('Tendai Moyo', $quotes->assignee->full_name);
        $this->assertTrue($quotes->isStale());
        $this->assertSame(3, $quotes->priority);
        $this->assertCount(1, $quotes->attachments);
        $this->assertTrue(ReportActivity::query()->max('created_at') < now()->subDay(), 'Case history should be back-dated, not stamped with today.');

        $tendai = User::where('email', 'tendai.moyo@pitovault.test')->first();
        $this->assertSame('Chipo Mutasa', $tendai->supervisor->full_name);
        $this->assertNull(User::where('email', 'fadzai.mukanya@pitovault.test')->value('supervisor_id'));
    }

    public function test_does_nothing_when_reports_already_exist(): void
    {
        Report::factory()->create();

        $this->seed(DemoReportSeeder::class);

        $this->assertSame(1, Report::count());
    }
}
