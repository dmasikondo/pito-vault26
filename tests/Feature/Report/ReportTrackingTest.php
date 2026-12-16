<?php

namespace Tests\Feature\Report;

use App\Enums\ReportCategoryEnum;
use App\Enums\ReportStatusEnum;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReportTrackingTest extends TestCase
{
    use RefreshDatabase;

    private function makeReport(array $attrs = []): Report
    {
        return Report::create(array_merge([
            'category' => ReportCategoryEnum::FRAUD->value,
            'subject' => 'Fraudulent procurement at state hospital',
            'body' => str_repeat('Supporting detail for the report. ', 5),
        ], $attrs));
    }

    // ── Track form ────────────────────────────────────────────────────────────

    public function test_track_form_is_accessible_without_auth(): void
    {
        $this->get(route('report.track'))
            ->assertOk()
            ->assertSee('Track');
    }

    // ── Lookup ────────────────────────────────────────────────────────────────

    public function test_valid_token_shows_status_page(): void
    {
        $report = $this->makeReport();

        $this->post(route('report.track.submit'), ['token' => $report->tracking_token])
            ->assertOk()
            ->assertViewIs('report.status')
            ->assertViewHas('report', fn ($r) => $r->is($report));
    }

    public function test_token_lookup_is_case_insensitive(): void
    {
        $report = $this->makeReport();
        $lower = strtolower($report->tracking_token);

        $this->post(route('report.track.submit'), ['token' => $lower])
            ->assertOk()
            ->assertViewIs('report.status');
    }

    public function test_unknown_token_returns_error(): void
    {
        $this->post(route('report.track.submit'), ['token' => 'AAAAAAAA-BBBBBBBB'])
            ->assertRedirect()
            ->assertSessionHasErrors('token');
    }

    public function test_empty_token_fails_validation(): void
    {
        $this->post(route('report.track.submit'), ['token' => ''])
            ->assertSessionHasErrors('token');
    }

    // ── Status page content ───────────────────────────────────────────────────

    public function test_status_page_shows_report_subject_and_category(): void
    {
        $report = $this->makeReport();

        $this->post(route('report.track.submit'), ['token' => $report->tracking_token])
            ->assertOk()
            ->assertViewIs('report.status')
            ->assertSee($report->subject)
            ->assertSee($report->category->label());
    }

    public function test_status_page_labels_the_person_or_office_involved_as_on_the_form(): void
    {
        $report = $this->makeReport(['organisation_involved' => 'Head of Procurement']);

        $this->post(route('report.track.submit'), ['token' => $report->tracking_token])
            ->assertOk()
            ->assertSee('Person or office involved')
            ->assertSee('Head of Procurement')
            ->assertDontSee('>Organisation<', escape: false);
    }

    public function test_status_page_shows_the_submitted_time_in_the_application_timezone(): void
    {
        $this->travelTo(Carbon::parse('2026-03-10 14:30', 'Africa/Harare'));

        $report = $this->makeReport();

        $this->post(route('report.track.submit'), ['token' => $report->tracking_token])
            ->assertOk()
            ->assertSee('10 Mar 2026, 14:30 CAT')
            ->assertDontSee(' UTC');
    }

    public function test_status_page_shows_timeline_steps(): void
    {
        $report = $this->makeReport();

        $response = $this->post(route('report.track.submit'), ['token' => $report->tracking_token]);
        $response->assertOk();

        // Every status in the timeline should appear on the page, with its explanation
        foreach (ReportStatusEnum::timeline() as $status) {
            $response->assertSee($status->label());
            $response->assertSee($status->reporterDescription());
        }
    }

    public function test_status_page_shows_when_each_reached_stage_happened(): void
    {
        $staff = User::factory()->create();

        $this->travelTo(Carbon::parse('2026-03-01 10:00'));
        $report = $this->makeReport();
        $this->travelTo(Carbon::parse('2026-03-02 10:00'));
        $report->transitionTo(ReportStatusEnum::RECEIVED, $staff);
        $this->travelTo(Carbon::parse('2026-03-05 10:00'));
        $report->transitionTo(ReportStatusEnum::UNDER_REVIEW, $staff);
        $this->travelTo(Carbon::parse('2026-03-10 10:00'));

        $this->post(route('report.track.submit'), ['token' => $report->tracking_token])
            ->assertOk()
            ->assertSee('data-step="submitted" data-state="done"', escape: false)
            ->assertSee('datetime="'.Carbon::parse('2026-03-01 10:00')->toIso8601String().'"', escape: false)
            ->assertSee('datetime="'.Carbon::parse('2026-03-02 10:00')->toIso8601String().'"', escape: false)
            ->assertSee('data-step="under_review" data-state="current"', escape: false)
            ->assertSee('5 days ago')
            ->assertSee('data-step="investigating" data-state="future"', escape: false)
            ->assertDontSee('Not reached');
    }

    public function test_internal_staff_activity_does_not_change_the_status_time_shown_to_the_reporter(): void
    {
        $staff = User::factory()->create();

        $this->travelTo(Carbon::parse('2026-03-01 10:00'));
        $report = $this->makeReport();
        $this->travelTo(Carbon::parse('2026-03-02 10:00'));
        $report->transitionTo(ReportStatusEnum::RECEIVED, $staff);
        $this->travelTo(Carbon::parse('2026-03-09 15:00'));
        $report->changePriority(3, $staff);
        $report->assignTo($staff, $staff);
        $this->travelTo(Carbon::parse('2026-03-10 10:00'));

        $this->post(route('report.track.submit'), ['token' => $report->tracking_token])
            ->assertOk()
            ->assertSee('Status last changed')
            ->assertSee('datetime="'.Carbon::parse('2026-03-02 10:00')->toIso8601String().'"', escape: false)
            ->assertDontSee(Carbon::parse('2026-03-09 15:00')->toIso8601String())
            ->assertDontSee('Last updated');
    }

    public function test_a_closed_case_shows_a_closed_step_and_the_stages_it_never_reached(): void
    {
        $staff = User::factory()->create();
        $report = $this->makeReport();
        $report->transitionTo(ReportStatusEnum::RECEIVED, $staff);
        $report->transitionTo(ReportStatusEnum::CLOSED, $staff, 'Duplicate report.');

        $this->post(route('report.track.submit'), ['token' => $report->tracking_token])
            ->assertOk()
            ->assertSee('data-step="received" data-state="done"', escape: false)
            ->assertSee('data-step="under_review" data-state="skipped"', escape: false)
            ->assertSee('data-step="closed" data-state="current"', escape: false)
            ->assertSee('Not reached')
            ->assertSee(ReportStatusEnum::CLOSED->reporterDescription())
            ->assertDontSee('Duplicate report.');
    }

    public function test_status_page_offers_to_copy_the_tracking_token(): void
    {
        $report = $this->makeReport();

        $this->post(route('report.track.submit'), ['token' => $report->tracking_token])
            ->assertOk()
            ->assertSee('aria-label="Copy tracking token"', escape: false)
            ->assertSee("Keep this token safe. It's the only way to check your report.", escape: false);
    }

    // ── Model helpers ─────────────────────────────────────────────────────────

    public function test_report_is_open_when_not_closed(): void
    {
        $report = $this->makeReport();

        $this->assertTrue($report->isOpen());
        $this->assertFalse($report->isClosed());
    }

    public function test_report_is_closed_when_status_is_closed(): void
    {
        $report = $this->makeReport(['status' => ReportStatusEnum::CLOSED->value]);

        $this->assertFalse($report->isOpen());
        $this->assertTrue($report->isClosed());
    }

    public function test_advance_moves_status_to_next_workflow_step(): void
    {
        $report = $this->makeReport(['status' => ReportStatusEnum::SUBMITTED->value]);
        $report->advance();

        $this->assertEquals(ReportStatusEnum::RECEIVED, $report->fresh()->status);
    }
}
