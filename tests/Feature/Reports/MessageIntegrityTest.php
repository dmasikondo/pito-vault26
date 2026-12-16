<?php

namespace Tests\Feature\Reports;

use App\Actions\Reports\SendReportMessage;
use App\Enums\IntegrityRecordTypeEnum;
use App\Models\IntegritySeal;
use App\Models\Report;
use App\Models\ReportAttachment;
use App\Models\ReportMessage;
use App\Support\Integrity\IntegrityChain;
use App\Support\ReportEncrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class MessageIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private function assertProblem(string $expected, Report $report): void
    {
        foreach ([app(IntegrityChain::class)->verify(), app(IntegrityChain::class)->verifyReport($report)] as $result) {
            $this->assertStringContainsString($expected, collect($result->problems)->pluck('message')->implode("\n"));
        }
    }

    public function test_messages_are_sealed(): void
    {
        $message = ReportMessage::factory()->create();

        $this->assertDatabaseHas('integrity_seals', ['record_type' => 'message', 'record_id' => $message->id, 'report_id' => $message->report_id]);
        $this->assertTrue(app(IntegrityChain::class)->verify()->passed());
        $this->assertTrue(app(IntegrityChain::class)->verifyReport($message->report)->passed());
    }

    public function test_a_changed_deleted_or_inserted_message_is_detected(): void
    {
        [$changed, $deleted] = ReportMessage::factory()->count(2)->create();
        $other = Report::factory()->create();

        DB::table('report_messages')->where('id', $changed->id)->update(['body' => app(ReportEncrypter::class)->encryptString('Different words')]);
        DB::table('report_messages')->where('id', $deleted->id)->delete();
        ReportMessage::withoutEvents(fn () => ReportMessage::factory()->for($other)->create());

        $this->assertProblem('The message sealed in #', $changed->report);
        $this->assertProblem('has been changed since it was sealed', $changed->report);
        $this->assertProblem('has been deleted', $deleted->report);
        $this->assertProblem('has no seal', $other);
    }

    public function test_a_file_sent_later_does_not_change_the_receipt_code(): void
    {
        Storage::fake('local');
        $report = Report::factory()->create();
        ReportAttachment::factory()->for($report)->create();
        $chain = app(IntegrityChain::class);
        $receipt = $chain->receiptFor($report)->receiptCode();

        app(SendReportMessage::class)->fromReporter($report, 'More evidence', (string) Str::uuid(), [UploadedFile::fake()->image('a.png')]);

        $this->assertSame(2, $report->attachments()->count());
        $this->assertSame($receipt, $chain->receiptFor($report)->receiptCode());
        $this->assertTrue($chain->verify(checkFiles: false)->passed());
    }

    public function test_files_sealed_before_messages_existed_keep_their_fingerprint(): void
    {
        $attachment = ReportAttachment::factory()->create();

        // The fingerprint as it was calculated before report_message_id was added.
        $content = [
            'report_id' => $attachment->report_id,
            'path' => $attachment->path,
            'mime_type' => $attachment->mime_type,
            'size' => $attachment->size,
            'sha256' => $attachment->sha256,
            'created_at' => $attachment->created_at->format('Y-m-d H:i:s'),
        ];
        $key = hash_hkdf('sha256', app(ReportEncrypter::class)->getKey(), 32, 'pitovault-integrity-seal');
        $seal = IntegritySeal::firstWhere('record_type', IntegrityRecordTypeEnum::ATTACHMENT);

        $this->assertSame(hash_hmac('sha256', json_encode($content, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $key), $seal->content_hash);
    }

    public function test_moving_a_file_to_another_message_is_detected(): void
    {
        $attachment = ReportAttachment::factory()->create();
        $message = ReportMessage::factory()->for($attachment->report)->create();

        DB::table('report_attachments')->update(['report_message_id' => $message->id]);

        $this->assertProblem('The evidence file sealed in #', $attachment->report);
    }

    public function test_existing_records_can_be_sealed_before_the_messages_table_exists(): void
    {
        Schema::table('report_attachments', fn ($table) => $table->dropConstrainedForeignId('report_message_id'));
        Schema::drop('report_messages');

        $this->assertSame(0, app(IntegrityChain::class)->sealExistingRecords());
    }
}
