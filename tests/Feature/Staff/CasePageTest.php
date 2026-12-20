<?php

namespace Tests\Feature\Staff;

use App\Actions\Reports\SendReportMessage;
use App\Enums\ReportCategoryEnum;
use App\Enums\ReportStatusEnum;
use App\Enums\RoleEnum;
use App\Models\Report;
use App\Models\ReportActivity;
use App\Models\ReportMessage;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class CasePageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_the_stepper_marks_the_steps_reached_and_the_current_one(): void
    {
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $report = Report::factory()->assignedTo($investigator)->withStatus(ReportStatusEnum::INVESTIGATING)->create();

        $this->actingAs($investigator);

        Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->assertSee('data-step="received" data-step-state="done"', false)
            ->assertSee('data-step="investigating" data-step-state="current"', false)
            ->assertSee('data-step="resolved" data-step-state="upcoming"', false)
            ->assertDontSee('data-step="closed"', false);
    }

    public function test_a_closed_case_shows_the_steps_it_reached_then_closed(): void
    {
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $report = Report::factory()->assignedTo($supervisor)->create();
        $report->transitionTo(ReportStatusEnum::RECEIVED, $supervisor);
        $report->transitionTo(ReportStatusEnum::CLOSED, $supervisor, 'Duplicate of an earlier report.');

        $this->actingAs($supervisor);

        Livewire::test('pages::staff.reports.show', ['report' => $report->refresh()])
            ->assertSee('data-step="received" data-step-state="done"', false)
            ->assertSee('data-step="under_review" data-step-state="skipped"', false)
            ->assertSee('data-step="closed" data-step-state="closed"', false);
    }

    public function test_the_description_offers_help_translating_it_to_english(): void
    {
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $report = Report::factory()->assignedTo($investigator)->create(['status' => ReportStatusEnum::INVESTIGATING]);
        $before = [DB::table('reports')->where('id', $report->id)->first(), DB::table('integrity_seals')->count()];

        $this->actingAs($investigator)
            ->get(route('staff.reports.show', $report))
            ->assertOk()
            ->assertSee('data-translate-link', false)
            ->assertSeeInOrder(['Translate to English', 'Translate with Chrome', 'On a computer:', 'Translate selection to English', 'On a phone:', 'Translate here'])
            ->assertSee("Chrome's Translate uses Google Translate, so the page text is sent to Google.")
            ->assertDontSee('googleapis.com', false);

        $this->assertEquals($before, [DB::table('reports')->where('id', $report->id)->first(), DB::table('integrity_seals')->count()]);
    }

    public function test_reporter_messages_offer_help_translating_them_but_staff_messages_do_not(): void
    {
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $report = Report::factory()->assignedTo($investigator)->create(['status' => ReportStatusEnum::INVESTIGATING]);
        ReportMessage::factory()->for($report)->create(['body' => 'Le directeur a signé la facture.']);
        ReportMessage::factory()->for($report)->fromStaff($investigator)->create(['body' => 'Which invoice was it?']);

        $this->actingAs($investigator);

        // One link beside the description, one beside the reporter's message, none beside the staff reply.
        $html = Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->assertSee('Le directeur a signé la facture.')
            ->html();

        $this->assertSame(2, substr_count($html, 'data-translate-link'));
    }

    public function test_details_show_icons_for_the_category_and_an_anonymous_reporter(): void
    {
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $report = Report::factory()->assignedTo($investigator)->create(['category' => ReportCategoryEnum::NEPOTISM, 'contact_hint' => null]);

        $this->actingAs($investigator);

        Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->assertSee('data-icon="'.ReportCategoryEnum::NEPOTISM->icon().'"', false)
            ->assertSee('data-icon="shield-check"', false)
            ->assertDontSee('data-icon="chat-bubble-oval-left-ellipsis"', false);
    }

    public function test_back_to_reports_keeps_the_filters_of_the_list_the_user_came_from(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $report = Report::factory()->create();
        $filteredList = route('staff.reports.index', ['status' => 'open', 'sort' => 'oldest']);

        $this->actingAs($admin)
            ->withHeader('referer', $filteredList)
            ->get(route('staff.reports.show', $report))
            ->assertOk()
            ->assertSee('href="'.e($filteredList).'"', false);
    }

    public function test_back_to_reports_ignores_any_other_page_it_came_from(): void
    {
        $admin = User::factory()->withRole(RoleEnum::ADMIN)->create();
        $report = Report::factory()->create();
        $otherCase = Report::factory()->create();

        foreach (['https://elsewhere.example/staff/reports?status=open', route('staff.reports.show', $otherCase)] as $referer) {
            $this->actingAs($admin)
                ->withHeader('referer', $referer)
                ->get(route('staff.reports.show', $report))
                ->assertOk()
                ->assertDontSee('href="'.e($referer).'" wire:navigate', false)
                ->assertSee('href="'.e(route('staff.reports.index')).'" wire:navigate', false);
        }
    }

    public function test_only_those_who_may_close_the_case_get_the_close_confirmation(): void
    {
        $supervisor = User::factory()->withRole(RoleEnum::SUPERVISOR)->create();
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create(['supervisor_id' => $supervisor->id]);
        $report = Report::factory()->assignedTo($investigator)->withStatus(ReportStatusEnum::UNDER_REVIEW)->create();

        $this->actingAs($investigator);
        Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->assertDontSee('confirm-close-case', false)
            ->set('statusReason', 'Trying anyway.')
            ->call('changeStatus', ReportStatusEnum::CLOSED->value);
        $this->assertSame(ReportStatusEnum::UNDER_REVIEW, $report->refresh()->status);

        $this->actingAs($supervisor);
        Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->assertSee('confirm-close-case', false)
            ->set('statusReason', 'Outside our remit.')
            ->call('changeStatus', ReportStatusEnum::CLOSED->value)
            ->assertHasNoErrors();
        $this->assertSame(ReportStatusEnum::CLOSED, $report->refresh()->status);
    }

    public function test_the_case_log_is_grouped_by_day(): void
    {
        $this->travelTo(Date::create(2026, 11, 30, 12));
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $report = Report::factory()->assignedTo($investigator)->create(['created_at' => now()->subDays(5)]);
        ReportActivity::factory()->for($report)->for($investigator)->create(['body' => 'Note from today', 'created_at' => now()->subHour()]);
        ReportActivity::factory()->for($report)->for($investigator)->create(['body' => 'Note from yesterday', 'created_at' => now()->subDay()]);
        ReportActivity::factory()->for($report)->for($investigator)->create(['body' => 'Note from last week', 'created_at' => now()->subDays(4)]);

        $this->actingAs($investigator);

        Livewire::test('pages::staff.reports.show', ['report' => $report])
            ->assertSeeInOrder(['Today', 'Note from today', 'Yesterday', 'Note from yesterday', 'Thursday 26 Nov 2026', 'Note from last week']);
    }

    public function test_a_message_notification_opens_the_case_on_its_messages(): void
    {
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $report = Report::factory()->assignedTo($investigator)->create();

        app(SendReportMessage::class)->fromReporter($report, 'It was the second invoice.', (string) Str::uuid());

        $this->actingAs($investigator)
            ->get(route('staff.notifications.show', $investigator->notifications()->firstOrFail()->id))
            ->assertRedirect(route('staff.reports.show', $report).'#messages');
    }
}
