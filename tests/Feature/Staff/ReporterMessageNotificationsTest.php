<?php

namespace Tests\Feature\Staff;

use App\Actions\Reports\SendReportMessage;
use App\Enums\ReportStatusEnum;
use App\Enums\RoleEnum;
use App\Models\Report;
use App\Models\ReportMessage;
use App\Models\User;
use App\Notifications\ReportMessageReceivedNotification;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class ReporterMessageNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    private function reporterWrites(Report $report, string $body = 'It was the second invoice.'): ?ReportMessage
    {
        return app(SendReportMessage::class)->fromReporter($report, $body, (string) Str::uuid());
    }

    public function test_the_assignee_and_their_supervisor_are_told_without_the_message(): void
    {
        Notification::fake();
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create(['supervisor_id' => $supervisor->id]);
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $report = Report::factory()->assignedTo($investigator)->create();

        $this->reporterWrites($report);

        Notification::assertSentTo([$investigator, $supervisor], ReportMessageReceivedNotification::class, function (ReportMessageReceivedNotification $notification, array $channels, User $user) use ($report): bool {
            $content = json_encode([$notification->toArray($user), $notification->toMail($user)->toArray()]);

            return str_contains($content, $report->reference)
                && ! str_contains($content, 'second invoice')
                && ! str_contains($content, $report->subject)
                && ! str_contains($content, $report->tracking_token);
        });
        Notification::assertNotSentTo($admin, ReportMessageReceivedNotification::class);
    }

    public function test_administrators_are_told_when_nobody_active_is_assigned(): void
    {
        Notification::fake();
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $formerInvestigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create(['is_active' => false]);

        $this->reporterWrites(Report::factory()->create());
        $this->reporterWrites(Report::factory()->assignedTo($formerInvestigator)->create());

        Notification::assertSentToTimes($admin, ReportMessageReceivedNotification::class, 2);
        Notification::assertNotSentTo($formerInvestigator, ReportMessageReceivedNotification::class);
    }

    public function test_staff_messages_notify_nobody(): void
    {
        Notification::fake();
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();

        app(SendReportMessage::class)->fromStaff(Report::factory()->assignedTo($investigator)->create(), $investigator, 'Hello');

        Notification::assertNothingSent();
    }

    public function test_further_messages_are_not_announced_until_the_case_is_opened(): void
    {
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $report = Report::factory()->assignedTo($investigator)->withStatus(ReportStatusEnum::UNDER_REVIEW)->create();

        $this->reporterWrites($report);
        $this->reporterWrites($report);
        $this->reporterWrites(Report::factory()->assignedTo($investigator)->create());
        $this->assertSame(2, $investigator->unreadNotifications()->count());

        Livewire::actingAs($investigator)->test('pages::staff.reports.show', ['report' => $report]);
        $this->assertSame(1, $investigator->unreadNotifications()->count());

        $this->reporterWrites($report);
        $this->assertSame(2, $investigator->unreadNotifications()->count());
    }

    public function test_the_message_is_kept_when_notifying_staff_fails(): void
    {
        $report = Report::factory()->assignedTo(User::factory()->withRole(RoleEnum::INVESTIGATOR)->create())->create();
        Notification::shouldReceive('send')->once()->andThrow(new RuntimeException('Mail server down'));

        $this->assertNotNull($this->reporterWrites($report));
        $this->assertDatabaseCount('report_messages', 1);
    }

    public function test_the_case_list_shows_and_filters_cases_that_need_a_reply(): void
    {
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $cases = Report::factory()->assignedTo($investigator)->withStatus(ReportStatusEnum::UNDER_REVIEW);

        $waiting = $cases->create();
        ReportMessage::factory()->for($waiting)->fromStaff($investigator)->create();
        ReportMessage::factory()->for($waiting)->create();

        $answered = $cases->create();
        ReportMessage::factory()->for($answered)->create();
        ReportMessage::factory()->for($answered)->fromStaff($investigator)->create();

        $finished = Report::factory()->assignedTo($investigator)->withStatus(ReportStatusEnum::CLOSED)->create();
        ReportMessage::factory()->for($finished)->create();

        $cases->create();

        $page = Livewire::actingAs($investigator)->test('pages::staff.reports.index');
        $this->assertSame(1, collect($page->instance()->caseTiles)->firstWhere('key', 'reply')['count']);
        $this->assertSame([$waiting->id], $page->instance()->reports->getCollection()->filter->needsReply()->pluck('id')->all());

        $page->call('showScope', 'reply')->assertSet('status', 'reply');
        $this->assertSame([$waiting->id], $page->instance()->reports->pluck('id')->all());

        // The same rule when the list query has not added the column.
        $this->assertSame(
            [true, false, false],
            [$waiting->fresh()->needsReply(), $answered->fresh()->needsReply(), $finished->fresh()->needsReply()],
        );
    }
}
