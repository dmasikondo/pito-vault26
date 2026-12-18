<?php

namespace App\Support\Integrity;

use App\Models\User;
use Throwable;

/**
 * Runs the existing IntegrityChain::verify() and keeps its outcome in the
 * history, timing it, and noting a run that fails to complete instead of
 * leaving the last good result looking current. It adds no checks of its
 * own: verification stays entirely in IntegrityChain.
 */
class IntegrityCheckRunner
{
    public function __construct(
        private readonly IntegrityChain $chain,
        private readonly IntegrityCheckHistory $history,
    ) {}

    /**
     * @return array{result: IntegrityCheckResult, check: array<string, mixed>}
     *
     * @throws Throwable when the check could not complete (after noting it in the history)
     */
    public function run(
        bool $checkFiles,
        ?User $checkedBy,
        string $source,
        bool $notified = false,
        int $notifiedCount = 0,
    ): array {
        $startedAt = hrtime(true);

        try {
            $result = $this->chain->verify(checkFiles: $checkFiles);
        } catch (Throwable $exception) {
            $this->history->recordFailure($exception, $checkFiles, $checkedBy, $this->elapsedMs($startedAt), $source);

            throw $exception;
        }

        $check = $this->history->record($result, $checkFiles, $checkedBy, $this->elapsedMs($startedAt), $source, $notified, $notifiedCount);

        return ['result' => $result, 'check' => $check];
    }

    private function elapsedMs(int $startedAt): int
    {
        return (int) round((hrtime(true) - $startedAt) / 1_000_000);
    }
}
