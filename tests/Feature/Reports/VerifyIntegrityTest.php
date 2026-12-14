<?php

namespace Tests\Feature\Reports;

use App\Enums\RoleEnum;
use App\Models\IntegritySeal;
use App\Models\Report;
use App\Models\User;
use App\Notifications\IntegrityCheckNotification;
use App\Support\ReportEncrypter;
use Database\Seeders\RoleSeeder;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class VerifyIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_a_clean_chain_passes_and_admins_are_emailed_the_latest_seal(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        Report::factory()->count(2)->create();
        $latest = IntegritySeal::query()->orderByDesc('sequence')->first();
        Notification::fake();

        $this->artisan('pitovault:verify-integrity --notify')
            ->expectsOutput('All 2 seals check out. Every sealed record is unchanged.')
            ->expectsOutput("Latest seal: #2 {$latest->hash}")
            ->assertSuccessful();

        Notification::assertSentTo($admin, IntegrityCheckNotification::class, fn (IntegrityCheckNotification $notification, array $channels): bool => $notification->latestHash === $latest->hash
            && $notification->sealsChecked === 2
            && $channels === ['mail']);
        Notification::assertNotSentTo($investigator, IntegrityCheckNotification::class);
    }

    public function test_a_broken_chain_fails_and_names_the_case_without_its_content(): void
    {
        $admin = User::factory()->withRole(RoleEnum::SUPERADMIN)->create();
        $report = Report::factory()->create(['subject' => 'Exam papers sold before the exam']);
        DB::table('reports')->where('id', $report->id)->update(['subject' => app(ReportEncrypter::class)->encryptString('Nothing to see')]);
        Notification::fake();

        $this->artisan('pitovault:verify-integrity --notify')
            ->expectsOutput('1 integrity problem(s) found:')
            ->expectsOutput(" - Case {$report->reference}: The report submission sealed in #1 has been changed since it was sealed.")
            ->assertFailed();

        Notification::assertSentTo($admin, IntegrityCheckNotification::class, fn (IntegrityCheckNotification $notification, array $channels): bool => $notification->problems === ["Case {$report->reference}: The report submission sealed in #1 has been changed since it was sealed."]
            && $channels === ['mail', 'database']);
    }

    public function test_admins_are_not_emailed_without_the_notify_option(): void
    {
        User::factory()->withRole(RoleEnum::ADMIN)->create();
        Notification::fake();

        $this->artisan('pitovault:verify-integrity')->assertSuccessful();

        Notification::assertNothingSent();
    }

    public function test_the_email_carries_the_seal_hash_and_lists_problems_without_content(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create(['first_name' => 'Rudo']);
        $hash = str_repeat('c', 64);

        $passed = (new IntegrityCheckNotification(12, 12, $hash, []))->toMail($admin);
        $failed = (new IntegrityCheckNotification(12, 12, $hash, ['Case WB-AAAAAA: Seal #3 has been altered.']))->toMail($admin);

        $this->assertSame('Integrity check passed (12 records sealed)', $passed->subject);
        $this->assertContains("Seal hash: {$hash}", $passed->introLines);
        $this->assertSame('Integrity check FAILED: 1 problem(s) found', $failed->subject);
        $this->assertSame('error', $failed->level);
        $this->assertContains('- Case WB-AAAAAA: Seal #3 has been altered.', $failed->introLines);
    }

    public function test_the_check_is_scheduled_daily_with_admin_emails(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn (Event $event): bool => str_contains($event->command, 'pitovault:verify-integrity --notify'));

        $this->assertCount(1, $events);
        $this->assertSame('0 6 * * *', $events->first()->expression);
    }
}
