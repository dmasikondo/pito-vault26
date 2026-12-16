<?php

namespace Tests\Feature\Report;

use App\Enums\ReportCategoryEnum;
use App\Enums\ReportStatusEnum;
use App\Models\Department;
use App\Models\Report;
use App\Support\ReportEncrypter;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReportSubmissionTest extends TestCase
{
    use RefreshDatabase;

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'category' => ReportCategoryEnum::CORRUPTION->value,
            'subject' => 'Minister accepted cash bribes from contractor',
            'body' => str_repeat('Full detail about the incident. ', 10),
        ], $overrides);
    }

    // ── Submission form ───────────────────────────────────────────────────────

    public function test_submission_form_is_accessible_without_auth(): void
    {
        $this->get(route('report.create'))
            ->assertOk()
            ->assertSee('Submit a report');
    }

    public function test_submission_form_marks_the_submit_nav_item_as_current_and_shows_a_page_heading(): void
    {
        $html = $this->get(route('report.create'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<h1[^>]*>Submit a report<\/h1>/', $html);
        $this->assertMatchesRegularExpression($this->currentSubmitLinkPattern(), $html);
    }

    public function test_the_submit_nav_item_is_not_current_on_other_pages(): void
    {
        $html = $this->get(route('report.track'))->assertOk()->getContent();

        $this->assertDoesNotMatchRegularExpression($this->currentSubmitLinkPattern(), $html);
    }

    private function currentSubmitLinkPattern(): string
    {
        return '/href="'.preg_quote(route('report.create'), '/').'"\s+aria-current="page"/';
    }

    public function test_submission_form_has_a_quick_exit_to_the_configured_site(): void
    {
        config(['pitovault.quick_exit_url' => 'https://weather.example.test']);

        $this->get(route('report.create'))
            ->assertOk()
            ->assertSee('href="https://weather.example.test"', escape: false)
            ->assertSee('Quick exit');
    }

    public function test_submission_form_checks_for_identifying_details_in_the_browser(): void
    {
        $this->get(route('report.create'))
            ->assertOk()
            ->assertSee('data-identity-warning', escape: false)
            ->assertSee('identityPatterns', escape: false);
    }

    public function test_valid_report_is_stored_and_redirects_to_confirmation(): void
    {
        $response = $this->post(route('report.store'), $this->validPayload());

        $report = Report::first();
        $this->assertNotNull($report);

        $response->assertRedirect(url(URL::signedRoute('report.submitted', $report->tracking_token, absolute: false)));
    }

    public function test_tracking_token_is_auto_generated_in_expected_format(): void
    {
        $this->post(route('report.store'), $this->validPayload());

        $token = Report::first()->tracking_token;

        // Format: XXXXXXXX-XXXXXXXX (two 8-char uppercase alphanumeric segments)
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{8}-[A-Z0-9]{8}$/', $token);
    }

    public function test_report_defaults_to_submitted_status_and_medium_priority(): void
    {
        $this->post(route('report.store'), $this->validPayload());

        $report = Report::first();
        $this->assertEquals(ReportStatusEnum::SUBMITTED, $report->status);
        $this->assertEquals(2, $report->priority);
    }

    public function test_optional_fields_are_stored_when_provided(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-18 12:00'));

        $payload = $this->validPayload([
            'incident_year' => '2026',
            'incident_month' => '1',
            'incident_location' => 'Harare CBD',
            'organisation_involved' => 'Ministry of Finance',
            'contact_hint' => 'signal:anon123',
        ]);

        $this->post(route('report.store'), $payload);

        $report = Report::first();
        $this->assertEquals('January 2026', $report->incident_date);
        $this->assertEquals('Harare CBD', $report->incident_location);
        $this->assertEquals('Ministry of Finance', $report->organisation_involved);
        $this->assertEquals('signal:anon123', $report->contact_hint);
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: ?string}>
     */
    public static function incidentDateChoices(): array
    {
        return [
            'year only' => [['incident_year' => '2025'], '2025'],
            'earlier than the listed years' => [['incident_year' => 'earlier'], 'Before 2017'],
            'ongoing with a month and year' => [['incident_year' => '2026', 'incident_month' => '3', 'incident_ongoing' => '1'], 'March 2026 (ongoing)'],
            'ongoing with no date' => [['incident_ongoing' => '1'], 'Ongoing'],
            'nothing chosen' => [[], null],
        ];
    }

    /**
     * @param  array<string, string>  $choice
     */
    #[DataProvider('incidentDateChoices')]
    public function test_the_incident_date_is_stored_as_a_month_and_year_text(array $choice, ?string $expected): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-18 12:00'));

        $this->post(route('report.store'), $this->validPayload($choice))->assertSessionHasNoErrors();

        $this->assertSame($expected, Report::first()->incident_date);
    }

    public function test_an_incident_month_needs_a_year_and_cannot_be_in_the_future(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-18 12:00'));

        $this->post(route('report.store'), $this->validPayload(['incident_month' => '3']))
            ->assertSessionHasErrors(['incident_month' => 'Choose a year before choosing a month.']);

        $this->post(route('report.store'), $this->validPayload(['incident_year' => 'earlier', 'incident_month' => '3']))
            ->assertSessionHasErrors('incident_month');

        $this->post(route('report.store'), $this->validPayload(['incident_year' => '2026', 'incident_month' => '12']))
            ->assertSessionHasErrors(['incident_month' => "The incident date can't be in the future."]);

        $this->post(route('report.store'), $this->validPayload(['incident_year' => '2015']))
            ->assertSessionHasErrors('incident_year');

        $this->assertDatabaseCount('reports', 0);
    }

    public function test_the_form_links_the_whistleblower_policy_only_when_one_is_configured(): void
    {
        $this->get(route('report.create'))->assertDontSee('Whistleblower Policy');

        config(['pitovault.policy_url' => 'https://example.org/policy']);

        $this->get(route('report.create'))
            ->assertSee('href="https://example.org/policy"', false)
            ->assertSee('Whistleblower Policy');
    }

    public function test_the_form_and_tracking_page_show_an_outside_contact_only_when_one_is_configured(): void
    {
        $report = Report::factory()->create();
        $track = fn () => $this->post(route('report.track.submit'), ['token' => $report->tracking_token]);

        $this->get(route('report.create'))->assertDontSee('data-outside-contact', false);
        $track()->assertDontSee('data-outside-contact', false);

        config(['pitovault.outside_contact' => 'Anti-Corruption Commission <hotline> 0800 123 456']);

        $this->get(route('report.create'))
            ->assertSee('Prefer to report outside the organisation?')
            ->assertSee('Anti-Corruption Commission &lt;hotline&gt; 0800 123 456', false);
        $track()->assertSee('Anti-Corruption Commission &lt;hotline&gt; 0800 123 456', false);
    }

    public function test_report_has_no_user_association(): void
    {
        $this->post(route('report.store'), $this->validPayload());

        $this->assertNull(Report::first()->assigned_to);
    }

    // ── Validation ────────────────────────────────────────────────────────────

    public function test_category_is_required(): void
    {
        $this->post(route('report.store'), $this->validPayload(['category' => '']))
            ->assertSessionHasErrors('category');
    }

    public function test_category_must_be_valid_enum_value(): void
    {
        $this->post(route('report.store'), $this->validPayload(['category' => 'invalid_category']))
            ->assertSessionHasErrors('category');
    }

    public function test_subject_is_required(): void
    {
        $this->post(route('report.store'), $this->validPayload(['subject' => '']))
            ->assertSessionHasErrors('subject');
    }

    public function test_subject_must_be_at_least_10_characters(): void
    {
        $this->post(route('report.store'), $this->validPayload(['subject' => 'Too short']))
            ->assertSessionHasErrors('subject');
    }

    public function test_subject_max_length_is_200(): void
    {
        $this->post(route('report.store'), $this->validPayload(['subject' => str_repeat('a', 201)]))
            ->assertSessionHasErrors('subject');
    }

    public function test_body_is_required(): void
    {
        $this->post(route('report.store'), $this->validPayload(['body' => '']))
            ->assertSessionHasErrors('body');
    }

    public function test_body_must_be_at_least_50_characters(): void
    {
        $this->post(route('report.store'), $this->validPayload(['body' => 'Too short body']))
            ->assertSessionHasErrors('body');
    }

    // ── Categories and departments ───────────────────────────────────────────

    public function test_sexual_harassment_reports_start_at_high_priority(): void
    {
        $this->post(route('report.store'), $this->validPayload([
            'category' => ReportCategoryEnum::SEXUAL_HARASSMENT->value,
        ]))->assertRedirect();

        $report = Report::first();
        $this->assertEquals(ReportCategoryEnum::SEXUAL_HARASSMENT, $report->category);
        $this->assertEquals(3, $report->priority);
    }

    public function test_form_lists_departments_alphabetically(): void
    {
        Department::factory()->create(['name' => 'Security']);
        Department::factory()->create(['name' => 'Applied Arts']);
        Department::factory()->create(['name' => 'Exams']);

        $this->get(route('report.create'))
            ->assertOk()
            ->assertSeeInOrder(['Applied Arts', 'Exams', 'Security']);
    }

    public function test_selected_department_is_stored(): void
    {
        $department = Department::factory()->create();

        $this->post(route('report.store'), $this->validPayload(['department_id' => $department->id]));

        $this->assertTrue(Report::first()->department->is($department));
    }

    public function test_department_must_exist(): void
    {
        $this->post(route('report.store'), $this->validPayload(['department_id' => 999]))
            ->assertSessionHasErrors('department_id');
    }

    // ── Encryption at rest ────────────────────────────────────────────────────

    public function test_report_content_is_encrypted_in_the_database(): void
    {
        $this->post(route('report.store'), $this->validPayload(['contact_hint' => 'signal:anon123']));

        $raw = DB::table('reports')->first();

        $this->assertNotSame('Minister accepted cash bribes from contractor', $raw->subject);
        $this->assertStringNotContainsString('anon123', $raw->contact_hint);
        $this->assertSame(
            'Minister accepted cash bribes from contractor',
            app(ReportEncrypter::class)->decryptString($raw->subject),
        );
    }

    // ── Attachments ───────────────────────────────────────────────────────────

    public function test_attachments_are_stored_encrypted_with_a_fingerprint(): void
    {
        Storage::fake('local');
        $pdf = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF";

        $this->post(route('report.store'), $this->validPayload([
            'attachments' => [
                UploadedFile::fake()->createWithContent('my-name-report.pdf', $pdf),
                UploadedFile::fake()->image('photo.png', 40, 40),
            ],
        ]))->assertRedirect();

        $attachments = Report::first()->attachments;
        $this->assertCount(2, $attachments);

        $stored = Storage::disk('local')->get($attachments[0]->path);
        $this->assertStringNotContainsString('%PDF', $stored);
        $this->assertSame($pdf, app(ReportEncrypter::class)->decryptString($stored));
        $this->assertSame(hash('sha256', $pdf), $attachments[0]->sha256);
        $this->assertSame('application/pdf', $attachments[0]->mime_type);
        $this->assertStringNotContainsString('my-name-report', $attachments[0]->path);
        $this->assertSame('image/png', $attachments[1]->mime_type);
    }

    public function test_photo_metadata_is_removed(): void
    {
        Storage::fake('local');

        $this->post(route('report.store'), $this->validPayload([
            'attachments' => [UploadedFile::fake()->createWithContent('photo.jpg', $this->jpegWithExif())],
        ]))->assertRedirect();

        $attachment = Report::first()->attachments->first();
        $clean = app(ReportEncrypter::class)->decryptString(Storage::disk('local')->get($attachment->path));

        $this->assertStringStartsWith("\xFF\xD8", $clean);
        $this->assertStringNotContainsString('Exif', $clean);
        $this->assertStringNotContainsString('SECRET-GPS-MARKER', $clean);
        $this->assertSame(hash('sha256', $clean), $attachment->sha256);
    }

    public function test_more_than_two_attachments_are_rejected(): void
    {
        Storage::fake('local');

        $this->post(route('report.store'), $this->validPayload([
            'attachments' => [
                UploadedFile::fake()->image('a.jpg'),
                UploadedFile::fake()->image('b.jpg'),
                UploadedFile::fake()->image('c.jpg'),
            ],
        ]))->assertSessionHasErrors('attachments');

        $this->assertDatabaseCount('reports', 0);
    }

    public function test_attachments_larger_than_two_megabytes_are_rejected(): void
    {
        Storage::fake('local');

        $this->post(route('report.store'), $this->validPayload([
            'attachments' => [UploadedFile::fake()->image('big.jpg')->size(2049)],
        ]))->assertSessionHasErrors('attachments.0');

        $this->assertDatabaseCount('reports', 0);
    }

    public function test_json_submission_returns_the_confirmation_url(): void
    {
        Storage::fake('local');

        $response = $this->postJson(route('report.store'), $this->validPayload([
            'attachments' => [UploadedFile::fake()->image('photo.png', 40, 40)],
        ]));

        $report = Report::first();
        $response->assertOk()
            ->assertExactJson(['redirect' => url(URL::signedRoute('report.submitted', $report->tracking_token, absolute: false))]);
        $this->assertCount(1, $report->attachments);
    }

    public function test_json_submission_with_an_oversized_attachment_returns_validation_errors(): void
    {
        Storage::fake('local');

        $this->postJson(route('report.store'), $this->validPayload([
            'attachments' => [UploadedFile::fake()->image('big.jpg')->size(2049)],
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors('attachments.0');

        $this->assertDatabaseCount('reports', 0);
    }

    public function test_unsupported_file_types_are_rejected(): void
    {
        Storage::fake('local');

        $this->post(route('report.store'), $this->validPayload([
            'attachments' => [
                UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            ],
        ]))->assertSessionHasErrors('attachments.0');

        $this->assertDatabaseCount('reports', 0);
    }

    /**
     * A small JPEG with an EXIF (APP1) segment carrying a recognisable marker.
     */
    private function jpegWithExif(): string
    {
        $image = imagecreatetruecolor(20, 20);
        ob_start();
        imagejpeg($image);
        $jpeg = ob_get_clean();

        $payload = "Exif\x00\x00MM\x00\x2A\x00\x00\x00\x08\x00\x00\x00\x00\x00\x00SECRET-GPS-MARKER";
        $segment = "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;

        return substr($jpeg, 0, 2).$segment.substr($jpeg, 2);
    }

    // ── Confirmation page ─────────────────────────────────────────────────────

    public function test_confirmation_page_shows_tracking_token(): void
    {
        $this->post(route('report.store'), $this->validPayload());

        $token = Report::first()->tracking_token;

        $this->get(route('report.submitted', $token))
            ->assertOk()
            ->assertSee($token);
    }

    public function test_confirmation_page_404s_for_unknown_token(): void
    {
        $this->get(route('report.submitted', 'XXXXXXXX-XXXXXXXX'))
            ->assertNotFound();
    }
}
