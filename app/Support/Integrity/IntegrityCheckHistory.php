<?php

namespace App\Support\Integrity;

use App\Models\Report;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Date;
use Throwable;

/**
 * Keeps the outcome of integrity checks, whether run by the daily schedule,
 * from the command line or from the Integrity page:
 *
 * - the latest completed check in full, with every finding, so
 *   administrators can see what was found;
 * - a short log of recent runs (newest first, capped), including runs that
 *   failed to complete, so the page never shows a healthy state after a
 *   check that did not finish.
 *
 * Only outcomes are stored: no report content, and nothing here changes a
 * sealed record or the chain.
 *
 * @phpstan-type StoredProblem array{message: string, case_reference: ?string, report_uuid: ?string, sequence?: ?int, kind?: ?string, record_type?: ?string}
 * @phpstan-type StoredCheck array{checked_at: string, checked_by: ?string, files_checked: bool, seals_checked: int, latest_sequence: ?int, latest_hash: ?string, problems: list<StoredProblem>, duration_ms?: ?int, source?: string, notified?: bool}
 * @phpstan-type LoggedRun array{checked_at: string, checked_by: ?string, source: string, files_checked: bool, outcome: 'passed'|'failed'|'error', seals_checked: ?int, problems: ?int, duration_ms: ?int, notified: bool, notified_count: int, error: ?string}
 */
class IntegrityCheckHistory
{
    public const SETTING_KEY = 'last_integrity_check';

    public const LOG_KEY = 'integrity_check_log';

    /** Runs kept in the log. */
    public const LOG_LIMIT = 100;

    /** Where a check was started. */
    public const SOURCE_PAGE = 'page';

    public const SOURCE_COMMAND = 'command';

    /**
     * Save a completed check's outcome as the latest one and add it to the
     * log. A null user means it ran automatically or from the command line.
     *
     * @return StoredCheck
     */
    public function record(
        IntegrityCheckResult $result,
        bool $filesChecked,
        ?User $checkedBy = null,
        ?int $durationMs = null,
        string $source = self::SOURCE_PAGE,
        bool $notified = false,
        int $notifiedCount = 0,
    ): array {
        $references = Report::withTrashed()
            ->whereIn('id', array_filter(array_map(fn (IntegrityProblem $problem): ?int => $problem->reportId, $result->problems)))
            ->get(['id', 'uuid', 'reference'])
            ->keyBy('id');

        $check = [
            'checked_at' => Date::now()->toIso8601String(),
            'checked_by' => $checkedBy?->full_name,
            'files_checked' => $filesChecked,
            'seals_checked' => $result->sealsChecked,
            'latest_sequence' => $result->latestSeal?->sequence,
            'latest_hash' => $result->latestSeal?->hash,
            'duration_ms' => $durationMs,
            'source' => $source,
            'notified' => $notified,
            'problems' => array_map(fn (IntegrityProblem $problem): array => [
                'message' => $problem->message,
                'case_reference' => $references->get($problem->reportId)?->reference,
                'report_uuid' => $references->get($problem->reportId)?->uuid,
                'sequence' => $problem->sequence,
                'kind' => $problem->kind?->value,
                'record_type' => $problem->recordType?->value,
            ], $result->problems),
        ];

        Setting::put(self::SETTING_KEY, $check);

        $this->log([
            'checked_at' => $check['checked_at'],
            'checked_by' => $check['checked_by'],
            'source' => $source,
            'files_checked' => $filesChecked,
            'outcome' => $result->passed() ? 'passed' : 'failed',
            'seals_checked' => $result->sealsChecked,
            'problems' => count($result->problems),
            'duration_ms' => $durationMs,
            'notified' => $notified,
            'notified_count' => $notifiedCount,
            'error' => null,
        ]);

        return $check;
    }

    /**
     * Note a check that could not complete. The latest completed check is
     * kept as it was; the page shows that this run failed.
     */
    public function recordFailure(Throwable $exception, bool $filesChecked, ?User $checkedBy = null, ?int $durationMs = null, string $source = self::SOURCE_PAGE): void
    {
        $this->log([
            'checked_at' => Date::now()->toIso8601String(),
            'checked_by' => $checkedBy?->full_name,
            'source' => $source,
            'files_checked' => $filesChecked,
            'outcome' => 'error',
            'seals_checked' => null,
            'problems' => null,
            'duration_ms' => $durationMs,
            'notified' => false,
            'notified_count' => 0,
            // The exception's class only: messages can carry paths or query details.
            'error' => class_basename($exception),
        ]);
    }

    /**
     * @return StoredCheck|null
     */
    public function latest(): ?array
    {
        return Setting::get(self::SETTING_KEY);
    }

    /**
     * Recent runs, newest first.
     *
     * @return list<LoggedRun>
     */
    public function runs(): array
    {
        return Setting::get(self::LOG_KEY) ?? [];
    }

    /**
     * One problem as a line of text, prefixed with its case reference.
     *
     * @param  StoredProblem  $problem
     */
    public static function describe(array $problem): string
    {
        return $problem['case_reference'] !== null
            ? "Case {$problem['case_reference']}: {$problem['message']}"
            : $problem['message'];
    }

    /**
     * @param  LoggedRun  $run
     */
    private function log(array $run): void
    {
        Setting::put(self::LOG_KEY, array_slice([$run, ...$this->runs()], 0, self::LOG_LIMIT));
    }
}
