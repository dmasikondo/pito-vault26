<?php

namespace App\Support\Integrity;

use App\Actions\Reports\ReadReportAttachment;
use App\Enums\IntegrityProblemKindEnum;
use App\Enums\IntegrityRecordTypeEnum;
use App\Models\IntegritySeal;
use App\Models\Report;
use App\Models\ReportActivity;
use App\Models\ReportAttachment;
use App\Models\ReportMessage;
use App\Support\ReportEncrypter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

/**
 * A blockchain-inspired, tamper-evident record of every report submission,
 * evidence file, case activity and message with the reporter.
 *
 * Each record gets a seal holding a fingerprint of its content and the hash
 * of the seal before it. Changing or deleting a sealed record changes its
 * fingerprint; changing, removing or reordering a seal breaks the links
 * after it. Content fingerprints are HMAC-SHA256 under a key derived from
 * the report encryption key, so a short field such as the category cannot
 * be guessed from its fingerprint and nobody without the key can forge one.
 *
 * Someone with full database access and the key could still rebuild the
 * whole chain, which is why the latest seal is also sent outside the
 * database (see VerifyIntegrity) and reporters keep a receipt code.
 */
class IntegrityChain
{
    public const GENESIS_HASH = '0000000000000000000000000000000000000000000000000000000000000000';

    private const HEAD_TABLE = 'integrity_chain_head';

    private const DATE_FORMAT = 'Y-m-d H:i:s';

    public function __construct(public ReportEncrypter $encrypter) {}

    /**
     * Append a seal for a newly created record. Runs in the caller's
     * transaction when there is one, so a rolled-back record leaves no seal.
     */
    public function seal(Model $record): IntegritySeal
    {
        return DB::transaction(function () use ($record): IntegritySeal {
            $head = DB::table(self::HEAD_TABLE)->where('id', 1)->lockForUpdate()->first()
                ?? throw new RuntimeException('The integrity chain head is missing. Run the migrations.');

            $type = IntegrityRecordTypeEnum::forModel($record);

            $seal = new IntegritySeal([
                'sequence' => (int) $head->sequence + 1,
                'record_type' => $type,
                'record_id' => $record->getKey(),
                'report_id' => $this->reportIdOf($record),
                'content_hash' => $this->contentHash($record),
                'previous_hash' => $head->hash,
                'sealed_at' => Date::now()->format(self::DATE_FORMAT),
            ]);
            $seal->hash = $this->hashFor($seal);
            $seal->save();

            DB::table(self::HEAD_TABLE)->where('id', 1)->update([
                'sequence' => $seal->sequence,
                'hash' => $seal->hash,
                'updated_at' => $seal->sealed_at,
            ]);

            return $seal;
        });
    }

    /**
     * Seal records that existed before the chain did, oldest first. Records
     * that already have a seal are skipped, so it is safe to run again. On a
     * new install this runs before the tables of later record types exist.
     */
    public function sealExistingRecords(): int
    {
        $pending = collect(IntegrityRecordTypeEnum::cases())
            ->filter(fn (IntegrityRecordTypeEnum $type): bool => Schema::hasTable((new ($type->modelClass()))->getTable()))
            ->flatMap(fn (IntegrityRecordTypeEnum $type, int $typeOrder) => $this->unsealedQuery($type)
                ->toBase()
                ->get(['id', 'created_at'])
                ->map(fn (object $row): array => ['type' => $type, 'type_order' => $typeOrder, 'id' => (int) $row->id, 'created_at' => (string) $row->created_at]))
            ->sortBy([['created_at', 'asc'], ['type_order', 'asc'], ['id', 'asc']])
            ->values();

        foreach ($pending as $record) {
            $this->seal($this->query($record['type'])->findOrFail($record['id']));
        }

        return $pending->count();
    }

    /**
     * Check every seal in order, every sealed record, and that no record is
     * missing a seal. With $checkFiles, evidence files are also decrypted
     * and compared with their fingerprints, which is much slower.
     */
    public function verify(bool $checkFiles = false): IntegrityCheckResult
    {
        $problems = [];
        $expectedSequence = 1;
        $previousHash = self::GENESIS_HASH;
        $latestSeal = null;
        $checked = 0;

        foreach (IntegritySeal::query()->orderBy('sequence')->lazy(500)->chunk(500) as $chunk) {
            $seals = $chunk->values()->collect();
            $records = $this->recordsFor($seals);

            foreach ($seals as $seal) {
                if ($seal->sequence !== $expectedSequence) {
                    $problems[] = new IntegrityProblem($seal->sequence - 1 === $expectedSequence
                        ? "Seal #{$expectedSequence} is missing."
                        : "Seals #{$expectedSequence} to #".($seal->sequence - 1).' are missing.', $seal->sequence, kind: IntegrityProblemKindEnum::SEALS_MISSING);
                }

                if ($seal->previous_hash !== $previousHash) {
                    $problems[] = new IntegrityProblem("Seal #{$seal->sequence} does not link to the seal before it.", $seal->sequence, $seal->report_id, IntegrityProblemKindEnum::LINK_BROKEN, $seal->record_type);
                }

                array_push($problems, ...$this->checkSeal($seal, $records[$seal->record_type->value][$seal->record_id] ?? null, $checkFiles));

                $expectedSequence = $seal->sequence + 1;
                $previousHash = $seal->hash;
                $latestSeal = $seal;
                $checked++;
            }
        }

        $head = DB::table(self::HEAD_TABLE)->where('id', 1)->first();

        if ($head === null || (int) $head->sequence !== ($latestSeal?->sequence ?? 0) || $head->hash !== ($latestSeal?->hash ?? self::GENESIS_HASH)) {
            $problems[] = new IntegrityProblem('The last seal does not match the recorded end of the chain, so seals may have been removed from the end.', kind: IntegrityProblemKindEnum::CHAIN_END);
        }

        foreach (IntegrityRecordTypeEnum::cases() as $type) {
            foreach ($this->unsealedQuery($type)->toBase()->get(['id', $type === IntegrityRecordTypeEnum::REPORT ? 'id as report_id' : 'report_id']) as $row) {
                $problems[] = new IntegrityProblem("{$type->label()} #{$row->id} has no seal, so it was added outside the application.", reportId: (int) $row->report_id, kind: IntegrityProblemKindEnum::RECORD_UNSEALED, recordType: $type);
            }
        }

        return new IntegrityCheckResult($problems, $checked, $latestSeal);
    }

    /**
     * Check one report: its submission, evidence and activity are all
     * sealed, unchanged, and linked into the chain. Messages are included.
     */
    public function verifyReport(Report $report): IntegrityCheckResult
    {
        $seals = IntegritySeal::query()->where('report_id', $report->id)->orderBy('sequence')->get();
        $neighbours = IntegritySeal::query()
            ->whereIn('sequence', $seals->pluck('sequence')->map(fn (int $sequence): int => $sequence - 1))
            ->pluck('hash', 'sequence');
        $records = $this->recordsFor($seals);
        $problems = [];

        foreach ($seals as $seal) {
            $expectedPrevious = $seal->sequence === 1 ? self::GENESIS_HASH : ($neighbours[$seal->sequence - 1] ?? null);

            if ($seal->previous_hash !== $expectedPrevious) {
                $problems[] = new IntegrityProblem("Seal #{$seal->sequence} does not link to the seal before it.", $seal->sequence, $report->id, IntegrityProblemKindEnum::LINK_BROKEN, $seal->record_type);
            }

            array_push($problems, ...$this->checkSeal($seal, $records[$seal->record_type->value][$seal->record_id] ?? null, checkFiles: false));
        }

        $sealedIds = $seals->groupBy(fn (IntegritySeal $seal): string => $seal->record_type->value)
            ->map(fn ($group) => $group->pluck('record_id')->all());

        $unsealed = [
            IntegrityRecordTypeEnum::REPORT->value => in_array($report->id, $sealedIds[IntegrityRecordTypeEnum::REPORT->value] ?? [], true) ? [] : [$report->id],
            IntegrityRecordTypeEnum::ATTACHMENT->value => $report->attachments()->whereNotIn('id', $sealedIds[IntegrityRecordTypeEnum::ATTACHMENT->value] ?? [])->pluck('id')->all(),
            IntegrityRecordTypeEnum::ACTIVITY->value => $report->activities()->reorder()->whereNotIn('id', $sealedIds[IntegrityRecordTypeEnum::ACTIVITY->value] ?? [])->pluck('id')->all(),
            IntegrityRecordTypeEnum::MESSAGE->value => $report->messages()->whereNotIn('id', $sealedIds[IntegrityRecordTypeEnum::MESSAGE->value] ?? [])->pluck('id')->all(),
        ];

        foreach ($unsealed as $type => $ids) {
            foreach ($ids as $id) {
                $problems[] = new IntegrityProblem(IntegrityRecordTypeEnum::from($type)->label()." #{$id} has no seal, so it was added outside the application.", reportId: $report->id, kind: IntegrityProblemKindEnum::RECORD_UNSEALED, recordType: IntegrityRecordTypeEnum::from($type));
            }
        }

        return new IntegrityCheckResult($problems, $seals->count(), $seals->last());
    }

    /**
     * The seal a reporter keeps as a receipt: the last one written when the
     * report was submitted, so it covers the report and every evidence file sent
     * with it. Files sent later with a message must not change the receipt.
     */
    public function receiptFor(Report $report): ?IntegritySeal
    {
        return IntegritySeal::query()
            ->where('report_id', $report->id)
            ->where(fn (Builder $query) => $query
                ->where('record_type', IntegrityRecordTypeEnum::REPORT)
                ->orWhere(fn (Builder $query) => $query
                    ->where('record_type', IntegrityRecordTypeEnum::ATTACHMENT)
                    ->whereNotIn('record_id', $report->attachments()->reorder()->whereNotNull('report_message_id')->select('id'))))
            ->orderByDesc('sequence')
            ->first();
    }

    /**
     * The hash a seal must have: covers its position, what it seals, the
     * content fingerprint, when it was sealed and the seal before it.
     */
    public function hashFor(IntegritySeal $seal): string
    {
        return hash('sha256', implode('|', [
            $seal->sequence,
            $seal->record_type->value,
            $seal->record_id,
            $seal->report_id ?? '',
            $seal->content_hash,
            $seal->sealed_at->format(self::DATE_FORMAT),
            $seal->previous_hash,
        ]));
    }

    /**
     * Keyed fingerprint of the parts of a record that must never change.
     * Decrypted values are used, so re-encrypting data leaves seals intact.
     * A report's status, priority and assignee are left out because they
     * change during handling; each change is sealed as a case activity.
     */
    public function contentHash(Model $record): string
    {
        $content = match (true) {
            $record instanceof Report => [
                'uuid' => $record->uuid,
                'reference' => $record->reference,
                'tracking_token' => $record->tracking_token,
                'category' => $record->category->value,
                'department_id' => $this->nullableInt($record->department_id),
                'subject' => $record->subject,
                'body' => $record->body,
                'incident_date' => $record->incident_date,
                'incident_location' => $record->incident_location,
                'organisation_involved' => $record->organisation_involved,
                'contact_hint' => $record->contact_hint,
                'created_at' => $record->created_at?->format(self::DATE_FORMAT),
            ],
            $record instanceof ReportAttachment => [
                'report_id' => (int) $record->report_id,
                'path' => $record->path,
                'mime_type' => $record->mime_type,
                'size' => (int) $record->size,
                'sha256' => $record->sha256,
                'created_at' => $record->created_at?->format(self::DATE_FORMAT),
                // Only when set, so files sealed before messages existed keep their fingerprint.
                ...($record->report_message_id === null ? [] : ['report_message_id' => (int) $record->report_message_id]),
            ],
            $record instanceof ReportMessage => [
                'report_id' => (int) $record->report_id,
                'user_id' => $this->nullableInt($record->user_id),
                'from_reporter' => (bool) $record->from_reporter,
                'body' => $record->body,
                'created_at' => $record->created_at?->format(self::DATE_FORMAT),
            ],
            $record instanceof ReportActivity => [
                'report_id' => (int) $record->report_id,
                'user_id' => $this->nullableInt($record->user_id),
                'is_automatic' => (bool) $record->is_automatic,
                'type' => $record->type->value,
                'from_value' => $this->nullableString($record->from_value),
                'to_value' => $this->nullableString($record->to_value),
                'body' => $record->body,
                'created_at' => $record->created_at?->format(self::DATE_FORMAT),
            ],
        };

        return hash_hmac('sha256', json_encode($content, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $this->sealKey());
    }

    /**
     * @return list<IntegrityProblem>
     */
    private function checkSeal(IntegritySeal $seal, ?Model $record, bool $checkFiles): array
    {
        $problems = [];
        $label = $seal->record_type->label();

        if (! hash_equals($seal->hash, $this->hashFor($seal))) {
            $problems[] = new IntegrityProblem("Seal #{$seal->sequence} has been altered.", $seal->sequence, $seal->report_id, IntegrityProblemKindEnum::SEAL_ALTERED, $seal->record_type);
        }

        if ($record === null) {
            $problems[] = new IntegrityProblem("The {$this->lower($label)} sealed in #{$seal->sequence} has been deleted.", $seal->sequence, $seal->report_id, IntegrityProblemKindEnum::RECORD_DELETED, $seal->record_type);

            return $problems;
        }

        if (! hash_equals($seal->content_hash, $this->contentHash($record))) {
            $problems[] = new IntegrityProblem("The {$this->lower($label)} sealed in #{$seal->sequence} has been changed since it was sealed.", $seal->sequence, $seal->report_id, IntegrityProblemKindEnum::RECORD_CHANGED, $seal->record_type);
        }

        if ($checkFiles && $record instanceof ReportAttachment) {
            try {
                $matches = hash_equals($record->sha256, hash('sha256', app(ReadReportAttachment::class)->handle($record)));
            } catch (Throwable) {
                $matches = false;
            }

            if (! $matches) {
                $problems[] = new IntegrityProblem("The evidence file sealed in #{$seal->sequence} is missing or does not match its fingerprint.", $seal->sequence, $seal->report_id, IntegrityProblemKindEnum::FILE_MISMATCH, $seal->record_type);
            }
        }

        return $problems;
    }

    /**
     * The sealed records for a batch of seals, keyed by type and id.
     *
     * @param  SupportCollection<int, IntegritySeal>  $seals
     * @return array<string, Collection<int, Model>>
     */
    private function recordsFor(SupportCollection $seals): array
    {
        return $seals->groupBy(fn (IntegritySeal $seal): string => $seal->record_type->value)
            ->map(fn ($group, string $type) => $this->query(IntegrityRecordTypeEnum::from($type))
                ->whereIn('id', $group->pluck('record_id'))
                ->get()
                ->keyBy('id'))
            ->all();
    }

    /**
     * Records of a type, including soft-deleted reports: deleting a report
     * from the lists must not look like tampering.
     *
     * @return Builder<Model>
     */
    private function query(IntegrityRecordTypeEnum $type): Builder
    {
        $query = $type->modelClass()::query();

        return $type === IntegrityRecordTypeEnum::REPORT ? $query->withTrashed() : $query;
    }

    /**
     * @return Builder<Model>
     */
    private function unsealedQuery(IntegrityRecordTypeEnum $type): Builder
    {
        $query = $this->query($type);
        $table = $query->getModel()->getTable();

        return $query->whereNotExists(fn ($seals) => $seals->select(DB::raw(1))
            ->from('integrity_seals')
            ->where('integrity_seals.record_type', $type->value)
            ->whereColumn('integrity_seals.record_id', "{$table}.id"));
    }

    private function reportIdOf(Model $record): int
    {
        return (int) ($record instanceof Report ? $record->getKey() : $record->getAttribute('report_id'));
    }

    private function sealKey(): string
    {
        return hash_hkdf('sha256', $this->encrypter->getKey(), 32, 'pitovault-integrity-seal');
    }

    private function nullableInt(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }

    private function nullableString(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }

    private function lower(string $label): string
    {
        return mb_strtolower($label);
    }
}
