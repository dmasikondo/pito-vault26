<?php

namespace Tests\Feature\Report;

use App\Enums\ReportStatusEnum;
use App\Models\Report;
use App\Models\ReportMessage;
use App\Models\User;
use App\Support\PublicFormLimits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReporterMessagesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function send(Report $report, array $overrides = [], bool $json = false): TestResponse
    {
        $data = [
            'token' => $report->tracking_token,
            'submission_id' => (string) Str::uuid(),
            'message' => 'The invoice was dated 3 March.',
            ...$overrides,
        ];

        return $this->post(route('report.track.message'), $data, $json ? ['Accept' => 'application/json'] : []);
    }

    private function track(Report $report): TestResponse
    {
        return $this->post(route('report.track.submit'), ['token' => $report->tracking_token]);
    }

    public function test_the_reporter_reads_a_question_without_seeing_who_asked(): void
    {
        $report = Report::factory()->create();
        $staff = User::factory()->create(['first_name' => 'Nomvula', 'last_name' => 'Zvobgo']);
        ReportMessage::factory()->for($report)->fromStaff($staff)->create(['body' => 'Which supplier was it?']);
        ReportMessage::factory()->create(['body' => 'A message about somebody else']);

        $this->track($report)
            ->assertOk()
            ->assertSee('Which supplier was it?')
            ->assertSee('Case handler')
            ->assertDontSee('Nomvula')
            ->assertDontSee('Zvobgo')
            ->assertDontSee('A message about somebody else')
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_the_reporter_can_write_first_and_the_message_is_encrypted(): void
    {
        $report = Report::factory()->create();

        $this->send($report)
            ->assertOk()
            ->assertViewIs('report.status')
            ->assertSee('Your message was sent.')
            ->assertSee('The invoice was dated 3 March.');

        $message = $report->messages()->sole();
        $this->assertTrue($message->from_reporter);
        $this->assertNull($message->user_id);
        $this->assertStringNotContainsString('invoice', DB::table('report_messages')->value('body'));
    }

    public function test_javascript_gets_only_the_outcome(): void
    {
        $report = Report::factory()->create();

        $this->send($report, json: true)->assertOk()->assertExactJson(['sent' => true]);
        $this->send($report, ['message' => ''], json: true)->assertUnprocessable()->assertJsonValidationErrors('message');
        $this->send($report, ['token' => 'AAAAAAAA-BBBBBBBB'], json: true)->assertNotFound();
    }

    public function test_files_sent_with_a_message_are_stored_encrypted_and_linked_to_it(): void
    {
        Storage::fake('local');
        $report = Report::factory()->create();

        $this->send($report, ['attachments' => [UploadedFile::fake()->image('photo.jpg')]])
            ->assertOk()
            ->assertSee('1 file sent');

        $attachment = $report->attachments()->sole();
        $this->assertSame($report->messages()->sole()->id, $attachment->report_message_id);
        Storage::disk('local')->assertExists($attachment->path);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function mistakes(): array
    {
        return [
            'no text' => [['message' => ''], 'Write a message before sending.'],
            'too long' => [['message' => str_repeat('a', 5001)], 'Your message can be at most 5000 characters.'],
            'not text' => [['message' => ['a']], 'must be a string'],
            'wrong file type' => [['attachments' => [UploadedFile::fake()->create('run.exe', 10)]], 'Each file must be a photo'],
            'no submission id' => [['submission_id' => ''], 'submission id'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('mistakes')]
    public function test_a_mistake_is_explained_and_nothing_is_saved(array $overrides, string $problem): void
    {
        $report = Report::factory()->create();

        $this->send($report, $overrides)->assertUnprocessable()->assertViewIs('report.status')->assertSee($problem);

        $this->assertDatabaseCount('report_messages', 0);
    }

    public function test_a_returned_message_stays_in_the_form_but_never_enters_the_session(): void
    {
        config(['session.driver' => 'database']);
        $report = Report::factory()->create();

        $this->send($report, ['message' => 'Something only the reporter knows', 'submission_id' => ''])
            ->assertUnprocessable()
            ->assertSee('Something only the reporter knows');
        app('session')->forgetDrivers();
        $this->send($report, ['message' => 'Something only the reporter knows', 'token' => 'AAAAAAAA-BBBBBBBB'])->assertRedirect();

        $sessions = DB::table('sessions')->pluck('payload')->map(fn (string $payload): string => base64_decode($payload));
        $this->assertNotEmpty($sessions);
        $this->assertStringNotContainsString('Something only', $sessions->implode(' '));
        $this->assertStringNotContainsString($report->tracking_token, $sessions->implode(' '));
    }

    public function test_sending_the_same_form_twice_saves_one_message(): void
    {
        $report = Report::factory()->create();
        $submissionId = (string) Str::uuid();

        $this->send($report, ['submission_id' => $submissionId])->assertOk();
        $this->send($report, ['submission_id' => strtoupper($submissionId)])->assertOk();

        $this->assertDatabaseCount('report_messages', 1);
    }

    public function test_a_wrong_token_saves_nothing(): void
    {
        $this->send(Report::factory()->create(), ['token' => 'AAAAAAAA-BBBBBBBB'])
            ->assertRedirect()
            ->assertSessionHasErrors('token');

        $this->assertDatabaseCount('report_messages', 0);
    }

    #[DataProvider('finishedStatuses')]
    public function test_a_finished_case_can_be_read_but_takes_no_messages(ReportStatusEnum $status): void
    {
        $report = Report::factory()->withStatus($status)->create();
        ReportMessage::factory()->for($report)->create(['body' => 'Sent while it was open']);

        $this->track($report)
            ->assertSee('Sent while it was open')
            ->assertSee('This case is finished')
            ->assertDontSee('name="message"', escape: false);

        $this->send($report, ['message' => 'Too late'])->assertConflict()->assertSee('your message was not sent')->assertSee('Too late');
        $this->assertDatabaseCount('report_messages', 1);
    }

    /**
     * @return array<string, array{ReportStatusEnum}>
     */
    public static function finishedStatuses(): array
    {
        return ['resolved' => [ReportStatusEnum::RESOLVED], 'closed' => [ReportStatusEnum::CLOSED]];
    }

    public function test_messages_are_limited_per_report(): void
    {
        config(['pitovault.limits.messages_per_hour' => 2]);
        $report = Report::factory()->create();

        $this->send($report)->assertOk();
        $this->send($report, ['message' => ''])->assertUnprocessable();
        $this->send($report)->assertOk();
        $this->send($report, ['message' => 'One too many'])
            ->assertTooManyRequests()
            ->assertSee('Try again in about 60 minutes')
            ->assertSee('One too many');

        $this->send(Report::factory()->create())->assertOk();
        $this->assertSame(2, $report->messages()->count());
    }

    public function test_guessing_tokens_here_counts_but_mistakes_do_not(): void
    {
        config(['pitovault.limits.shared_wrong_tokens' => 2]);
        $report = Report::factory()->create();

        foreach (range(1, 3) as $attempt) {
            $this->send($report, ['message' => ''])->assertUnprocessable();
        }

        $this->send($report, ['token' => 'AAAAAAAA-BBBBBBBB']);
        $this->send($report, ['token' => 'AAAAAAAA-BBBBBBBB']);
        $this->send($report)->assertRedirect(route('report.track'))->assertSessionHasErrors('token');

        // Someone already on their own tracking page is not affected by other people's guesses.
        $this->send($report, ['proof' => PublicFormLimits::proofFor($report->tracking_token)])->assertOk();
        $this->send($report, ['token' => 'CCCCCCCC-DDDDDDDD', 'proof' => PublicFormLimits::proofFor($report->tracking_token)])
            ->assertRedirect(route('report.track'));
    }

    public function test_opening_the_message_address_directly_shows_the_token_form(): void
    {
        $this->get('/report/track/messages')->assertOk()->assertViewIs('report.track');
    }
}
