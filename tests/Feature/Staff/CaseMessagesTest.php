<?php

namespace Tests\Feature\Staff;

use App\Enums\ReportStatusEnum;
use App\Enums\RoleEnum;
use App\Models\Report;
use App\Models\ReportAttachment;
use App\Models\ReportMessage;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Livewire\Livewire;
use Tests\TestCase;

class CaseMessagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_everyone_handling_the_case_can_write_to_the_reporter(): void
    {
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create(['supervisor_id' => $supervisor->id]);
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $report = Report::factory()->assignedTo($investigator)->withStatus(ReportStatusEnum::UNDER_REVIEW)->create();

        foreach ([$investigator, $supervisor, $admin] as $author) {
            Livewire::actingAs($author)->test('pages::staff.reports.show', ['report' => $report])
                ->set('message', "Question from {$author->id}")
                ->call('sendMessage')
                ->assertHasNoErrors()
                ->assertSet('message', '')
                ->assertSee("Question from {$author->id}")
                ->assertSee($author->full_name);
        }

        $this->assertSame([$investigator->id, $supervisor->id, $admin->id], $report->messages()->pluck('user_id')->all());
        $this->assertSame(ReportStatusEnum::UNDER_REVIEW, $report->refresh()->status);
        $this->assertTrue($report->messages->every(fn (ReportMessage $message): bool => ! $message->from_reporter));
    }

    public function test_the_report_messages_and_case_log_show_how_long_ago_they_happened(): void
    {
        $now = Date::create(2026, 11, 30, 12);
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $report = Report::factory()->assignedTo($investigator)->withStatus(ReportStatusEnum::UNDER_REVIEW)->create([
            'created_at' => $now->copy()->subDays(3),
        ]);
        ReportMessage::factory()->for($report)->create(['body' => 'A reply', 'created_at' => $now->copy()->subHours(2)]);

        $this->travelTo($now->copy()->subMinutes(5));
        $page = Livewire::actingAs($investigator)->test('pages::staff.reports.show', ['report' => $report])
            ->set('note', 'Called the supplier.')
            ->call('addNote')
            ->assertHasNoErrors();

        $this->travelTo($now);
        $page->call('$refresh')
            ->assertSee('27 Nov 2026, 12:00 · 3 days ago')
            ->assertSee('30 Nov 2026, 10:00 · 2 hours ago')
            ->assertSee('30 Nov 2026, 11:55 · 5 minutes ago');
    }

    public function test_staff_who_cannot_open_the_case_cannot_write(): void
    {
        $outsider = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $report = Report::factory()->assignedTo(User::factory()->withRole(RoleEnum::INVESTIGATOR)->create())->create();

        $this->assertTrue($outsider->cannot('sendMessage', $report));
    }

    public function test_an_empty_message_is_not_sent(): void
    {
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $report = Report::factory()->assignedTo($investigator)->create();

        Livewire::actingAs($investigator)->test('pages::staff.reports.show', ['report' => $report])
            ->call('sendMessage')
            ->assertHasErrors(['message' => 'required'])
            ->assertSee('Write a message before sending.');
    }

    public function test_a_finished_case_takes_no_messages_until_it_is_reopened(): void
    {
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $report = Report::factory()->assignedTo($supervisor)->withStatus(ReportStatusEnum::INVESTIGATING)->create();

        $openPage = Livewire::actingAs($supervisor)->test('pages::staff.reports.show', ['report' => $report])
            ->set('message', 'Almost too late');
        Report::find($report->id)->transitionTo(ReportStatusEnum::RESOLVED, $supervisor, 'Done.');

        $openPage->call('sendMessage')
            ->assertSee('This case is finished, so no more messages can be sent.')
            ->assertSet('message', 'Almost too late');
        $openPage->call('sendMessage')->assertForbidden();
        $this->assertDatabaseCount('report_messages', 0);
    }

    public function test_an_open_page_notices_a_reply_from_the_reporter(): void
    {
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $report = Report::factory()->assignedTo($investigator)->withStatus(ReportStatusEnum::UNDER_REVIEW)->create();

        $page = Livewire::actingAs($investigator)->test('pages::staff.reports.show', ['report' => $report])
            ->set('message', 'A half-written question');
        ReportMessage::factory()->for($report)->create(['body' => 'Here is the detail you asked for']);

        $page->call('checkForUpdates')
            ->assertDispatched('conversation-updated')
            ->assertSee('Updated by the reporter')
            ->assertSee('Here is the detail you asked for')
            ->assertSet('message', 'A half-written question')
            ->call('dismissUpdateBanner')
            ->assertDontSee('Updated by the reporter');
    }

    public function test_evidence_sent_with_a_message_can_be_previewed(): void
    {
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $report = Report::factory()->assignedTo($investigator)->withStatus(ReportStatusEnum::UNDER_REVIEW)->create();
        $message = ReportMessage::factory()->for($report)->create();
        $attachment = ReportAttachment::factory()->for($report)->create(['report_message_id' => $message->id]);

        Livewire::actingAs($investigator)->test('pages::staff.reports.show', ['report' => $report])
            ->assertSeeHtml('data-evidence-preview')
            ->assertSeeHtml('data-file-preview')
            ->assertSee(route('staff.reports.attachments.show', [$report, $attachment]));
    }

    public function test_the_description_messages_and_notes_show_their_formatting_but_never_html(): void
    {
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $report = Report::factory()->assignedTo($investigator)->withStatus(ReportStatusEnum::UNDER_REVIEW)->create([
            'body' => "The payments were **doubled** in March.\n- first invoice\n- second invoice",
        ]);
        ReportMessage::factory()->for($report)->create(['body' => '__Here__ is <img src=x onerror=alert(1)>']);
        $report->addNote('++Checked++ the ledger', $investigator);

        Livewire::actingAs($investigator)->test('pages::staff.reports.show', ['report' => $report])
            ->assertSeeHtml('<strong>doubled</strong>')
            ->assertSeeHtml('<ul><li>first invoice</li><li>second invoice</li></ul>')
            ->assertSeeHtml('<em>Here</em> is &lt;img src=x onerror=alert(1)&gt;')
            ->assertDontSeeHtml('<img src=x')
            ->assertSeeHtml('<u>Checked</u> the ledger');
    }
}
