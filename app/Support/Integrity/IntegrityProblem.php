<?php

namespace App\Support\Integrity;

use App\Enums\IntegrityProblemKindEnum;
use App\Enums\IntegrityRecordTypeEnum;

/**
 * One thing an integrity check found wrong. Messages name seals and record
 * numbers only, never report content. The kind and record type label the
 * finding so it can be counted and filtered; they are null when a finding is
 * about the chain as a whole rather than one kind of record.
 */
final readonly class IntegrityProblem
{
    public function __construct(
        public string $message,
        public ?int $sequence = null,
        public ?int $reportId = null,
        public ?IntegrityProblemKindEnum $kind = null,
        public ?IntegrityRecordTypeEnum $recordType = null,
    ) {}
}
