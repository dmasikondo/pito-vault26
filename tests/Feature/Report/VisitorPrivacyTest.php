<?php

namespace Tests\Feature\Report;

use App\Enums\ReportCategoryEnum;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VisitorPrivacyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['session.driver' => 'database']);
    }

    private function submitReportAndOpenConfirmation(): Report
    {
        $confirmationUrl = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7', 'HTTP_USER_AGENT' => 'Reporter Browser'])
            ->post(route('report.store'), [
                'category' => ReportCategoryEnum::FRAUD->value,
                'subject' => 'Fraudulent procurement at state hospital',
                'body' => str_repeat('Supporting detail for the report. ', 5),
            ])
            ->assertRedirect()
            ->headers->get('Location');

        // Every real request gets a new session handler. Reusing this one would never save the next page's session.
        app('session')->forgetDrivers();

        $this->get($confirmationUrl)->assertOk()->assertViewIs('report.submitted');

        return Report::sole();
    }

    private function assertSessionsDoNotIdentify(Report $report): void
    {
        $sessions = DB::table('sessions')->get();

        $this->assertNotEmpty($sessions);

        foreach ($sessions as $session) {
            $this->assertNull($session->ip_address);
            $this->assertNull($session->user_agent);
            $this->assertStringNotContainsString($report->tracking_token, base64_decode($session->payload));
        }
    }

    public function test_a_session_does_not_link_a_visitor_to_their_report(): void
    {
        $report = $this->submitReportAndOpenConfirmation();

        $this->assertSessionsDoNotIdentify($report);
    }

    public function test_a_session_does_not_link_a_signed_in_staff_member_to_their_report(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $report = $this->submitReportAndOpenConfirmation();

        $this->assertSessionsDoNotIdentify($report);
        $this->assertDatabaseHas('sessions', ['user_id' => $user->id]);
    }
}
