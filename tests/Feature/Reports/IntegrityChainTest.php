<?php

namespace Tests\Feature\Reports;

use App\Actions\Reports\StoreReportAttachment;
use App\Enums\IntegrityRecordTypeEnum;
use App\Enums\ReportStatusEnum;
use App\Enums\RoleEnum;
use App\Models\IntegritySeal;
use App\Models\Report;
use App\Models\ReportActivity;
use App\Models\User;
use App\Support\Integrity\IntegrityChain;
use App\Support\Integrity\IntegrityCheckResult;
use App\Support\Integrity\IntegrityProblem;
use App\Support\ReportEncrypter;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\TestCase;

class IntegrityChainTest extends TestCase
{
    use RefreshDatabase;

    private const PDF = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF";

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Storage::fake('local');
    }

    /**
     * A submitted report with one evidence file, a status change and a note: seals #1 to #4.
     */
    private function handledReport(): Report
    {
        $investigator = User::factory()->withRole(RoleEnum::INVESTIGATOR)->create();
        $report = Report::factory()->create(['body' => 'The tender was awarded before bids closed.']);
        app(StoreReportAttachment::class)->handle($report, UploadedFile::fake()->createWithContent('evidence.pdf', self::PDF));
        $report->transitionTo(ReportStatusEnum::RECEIVED, $investigator);
        $report->addNote('Called the procurement office.', $investigator);

        return $report;
    }

    private function chain(): IntegrityChain
    {
        return app(IntegrityChain::class);
    }

    /**
     * @return list<string>
     */
    private function messages(IntegrityCheckResult $result): array
    {
        return array_map(fn (IntegrityProblem $problem): string => $problem->message, $result->problems);
    }

    public function test_each_new_record_is_sealed_and_linked_to_the_seal_before_it(): void
    {
        $report = $this->handledReport();

        $seals = IntegritySeal::query()->orderBy('sequence')->get();

        $this->assertSame([1, 2, 3, 4], $seals->pluck('sequence')->all());
        $this->assertSame(
            [IntegrityRecordTypeEnum::REPORT, IntegrityRecordTypeEnum::ATTACHMENT, IntegrityRecordTypeEnum::ACTIVITY, IntegrityRecordTypeEnum::ACTIVITY],
            $seals->pluck('record_type')->all(),
        );
        $this->assertSame(IntegrityChain::GENESIS_HASH, $seals[0]->previous_hash);
        $this->assertSame($seals[0]->hash, $seals[1]->previous_hash);
        $this->assertSame($seals[2]->hash, $seals[3]->previous_hash);
        $this->assertSame([$report->id], $seals->pluck('report_id')->unique()->values()->all());
        $this->assertTrue($this->chain()->verify(checkFiles: true)->passed());
    }

    public function test_status_changes_reencryption_and_soft_deletion_do_not_break_the_seals(): void
    {
        $report = $this->handledReport();
        $encrypter = app(ReportEncrypter::class);

        $report->transitionTo(ReportStatusEnum::UNDER_REVIEW, User::factory()->withRole(RoleEnum::SUPERVISOR)->create());
        DB::table('reports')->where('id', $report->id)->update(['body' => $encrypter->encryptString('The tender was awarded before bids closed.')]);
        $report->delete();

        $result = $this->chain()->verify();

        $this->assertSame([], $this->messages($result));
        $this->assertSame(5, $result->sealsChecked);
    }

    public function test_a_report_changed_in_the_database_is_detected(): void
    {
        $report = $this->handledReport();

        DB::table('reports')->where('id', $report->id)->update([
            'body' => app(ReportEncrypter::class)->encryptString('Nothing happened.'),
        ]);

        $this->assertSame(['The report submission sealed in #1 has been changed since it was sealed.'], $this->messages($this->chain()->verify()));
    }

    public function test_a_deleted_activity_is_detected(): void
    {
        $report = $this->handledReport();

        ReportActivity::query()->where('report_id', $report->id)->latest('id')->first()->delete();

        $this->assertSame(['The case activity sealed in #4 has been deleted.'], $this->messages($this->chain()->verify()));
    }

    public function test_an_activity_added_outside_the_application_is_detected(): void
    {
        $report = $this->handledReport();

        $activityId = DB::table('report_activities')->insertGetId([
            'report_id' => $report->id,
            'type' => 'note_added',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame(["Case activity #{$activityId} has no seal, so it was added outside the application."], $this->messages($this->chain()->verify()));
    }

    public function test_an_altered_seal_breaks_its_own_hash_and_the_link_after_it(): void
    {
        $this->handledReport();

        DB::table('integrity_seals')->where('sequence', 2)->update(['hash' => str_repeat('a', 64)]);

        $this->assertSame([
            'Seal #2 has been altered.',
            'Seal #3 does not link to the seal before it.',
        ], $this->messages($this->chain()->verify()));
    }

    public function test_removed_seals_are_detected_in_the_middle_and_at_the_end_of_the_chain(): void
    {
        $this->handledReport();

        DB::table('integrity_seals')->whereIn('sequence', [2, 4])->delete();

        $this->assertSame([
            'Seal #2 is missing.',
            'Seal #3 does not link to the seal before it.',
            'The last seal does not match the recorded end of the chain, so seals may have been removed from the end.',
            'Evidence file #1 has no seal, so it was added outside the application.',
            'Case activity #2 has no seal, so it was added outside the application.',
        ], $this->messages($this->chain()->verify()));
    }

    public function test_a_replaced_evidence_file_is_detected_only_when_files_are_checked(): void
    {
        $report = $this->handledReport();
        $attachment = $report->attachments()->first();

        Storage::disk('local')->put($attachment->path, app(ReportEncrypter::class)->encryptString('a different file'));

        $this->assertTrue($this->chain()->verify()->passed());
        $this->assertSame(['The evidence file sealed in #2 is missing or does not match its fingerprint.'], $this->messages($this->chain()->verify(checkFiles: true)));
    }

    public function test_a_record_rolled_back_with_its_transaction_leaves_no_seal(): void
    {
        try {
            DB::transaction(function (): void {
                Report::factory()->create();

                throw new \RuntimeException('Upload failed.');
            });
        } catch (\RuntimeException) {
        }

        $this->assertDatabaseCount('integrity_seals', 0);
        $this->assertSame(0, (int) DB::table('integrity_chain_head')->value('sequence'));
        $this->assertTrue($this->chain()->verify()->passed());
    }

    public function test_existing_records_are_sealed_oldest_first_and_only_once(): void
    {
        $this->travelTo('2026-11-01 09:00');
        $older = Report::factory()->create();
        $this->travelTo('2026-11-03 09:00');
        $newer = Report::factory()->create();
        $this->travelTo('2026-11-02 09:00');
        $note = $older->addNote('Opened.', User::factory()->withRole(RoleEnum::INVESTIGATOR)->create());
        DB::table('integrity_seals')->delete();
        DB::table('integrity_chain_head')->update(['sequence' => 0, 'hash' => IntegrityChain::GENESIS_HASH]);

        $sealed = $this->chain()->sealExistingRecords();

        $this->assertSame(3, $sealed);
        $this->assertSame(0, $this->chain()->sealExistingRecords());
        $this->assertSame(
            [['report', $older->id], ['activity', $note->id], ['report', $newer->id]],
            IntegritySeal::query()->orderBy('sequence')->get()->map(fn (IntegritySeal $seal): array => [$seal->record_type->value, $seal->record_id])->all(),
        );
        $this->assertTrue($this->chain()->verify()->passed());
    }

    public function test_checking_one_report_ignores_problems_in_other_reports(): void
    {
        $report = $this->handledReport();
        $other = Report::factory()->create();

        DB::table('reports')->where('id', $other->id)->update(['subject' => app(ReportEncrypter::class)->encryptString('Changed subject')]);

        $this->assertTrue($this->chain()->verifyReport($report)->passed());
        $this->assertSame(['The report submission sealed in #5 has been changed since it was sealed.'], $this->messages($this->chain()->verifyReport($other)));
    }

    public function test_the_receipt_covers_the_submission_and_its_evidence_but_not_later_activity(): void
    {
        $report = $this->handledReport();

        $receipt = $this->chain()->receiptFor($report);

        $this->assertSame(2, $receipt->sequence);
        $this->assertMatchesRegularExpression('/^[0-9A-F]{4}(-[0-9A-F]{4}){3}$/', $receipt->receiptCode());
        $this->assertStringStartsWith(strtolower(str_replace('-', '', $receipt->receiptCode())), $receipt->hash);
    }

    public function test_seals_cannot_be_changed_or_deleted_through_the_application(): void
    {
        Report::factory()->create();
        $seal = IntegritySeal::query()->first();

        try {
            $seal->update(['content_hash' => str_repeat('b', 64)]);
            $this->fail('A seal was updated.');
        } catch (LogicException $exception) {
            $this->assertSame('Integrity seals cannot be changed.', $exception->getMessage());
        }

        $this->expectExceptionMessage('Integrity seals cannot be deleted.');

        $seal->delete();
    }

    public function test_each_finding_is_labelled_with_its_kind_and_record_type_without_changing_its_wording(): void
    {
        $report = $this->handledReport();
        DB::table('reports')->where('id', $report->id)->update(['body' => app(ReportEncrypter::class)->encryptString('Nothing happened.')]);
        // Insert before deleting, so the new row cannot reuse the deleted row's id.
        DB::table('report_activities')->insert(['report_id' => $report->id, 'type' => 'note_added', 'created_at' => now(), 'updated_at' => now()]);
        ReportActivity::query()->where('report_id', $report->id)->orderBy('id')->skip(1)->first()->delete();
        Storage::disk('local')->put($report->attachments()->first()->path, app(ReportEncrypter::class)->encryptString('a different file'));

        $labels = array_map(fn (IntegrityProblem $problem): array => [
            $problem->message,
            $problem->kind?->value,
            $problem->recordType?->value,
            $problem->sequence,
        ], $this->chain()->verify(checkFiles: true)->problems);

        $this->assertSame([
            ['The report submission sealed in #1 has been changed since it was sealed.', 'record_changed', 'report', 1],
            ['The evidence file sealed in #2 is missing or does not match its fingerprint.', 'file_mismatch', 'attachment', 2],
            ['The case activity sealed in #4 has been deleted.', 'record_deleted', 'activity', 4],
            ['Case activity #3 has no seal, so it was added outside the application.', 'record_unsealed', 'activity', null],
        ], $labels);
    }

    public function test_chain_findings_are_labelled_as_such(): void
    {
        $this->handledReport();
        DB::table('integrity_seals')->where('sequence', 2)->update(['hash' => str_repeat('a', 64)]);
        DB::table('integrity_seals')->where('sequence', 4)->delete();

        $kinds = array_map(fn (IntegrityProblem $problem): ?string => $problem->kind?->value, $this->chain()->verify()->problems);

        $this->assertSame(['seal_altered', 'link_broken', 'chain_end', 'record_unsealed'], $kinds);
    }
}
