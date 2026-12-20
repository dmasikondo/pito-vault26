<?php

namespace App\Enums;

/**
 * What kind of discrepancy an integrity check found. Each value matches one
 * check that IntegrityChain already makes; this only names it, so findings
 * can be counted and filtered.
 */
enum IntegrityProblemKindEnum: string
{
    /** A record's content no longer matches the fingerprint in its seal. */
    case RECORD_CHANGED = 'record_changed';

    /** A sealed record no longer exists. */
    case RECORD_DELETED = 'record_deleted';

    /** A record exists that was never sealed. */
    case RECORD_UNSEALED = 'record_unsealed';

    /** An evidence file is missing or its bytes do not match its fingerprint (file checks only). */
    case FILE_MISMATCH = 'file_mismatch';

    /** A seal's own hash does not match its contents. */
    case SEAL_ALTERED = 'seal_altered';

    /** A seal does not link to the seal before it. */
    case LINK_BROKEN = 'link_broken';

    /** One or more seal numbers are missing from the sequence. */
    case SEALS_MISSING = 'seals_missing';

    /** The last seal does not match the recorded end of the chain. */
    case CHAIN_END = 'chain_end';

    public function label(): string
    {
        return match ($this) {
            self::RECORD_CHANGED => __('Changed since sealed'),
            self::RECORD_DELETED => __('Missing record'),
            self::RECORD_UNSEALED => __('Unexpected record'),
            self::FILE_MISMATCH => __('Evidence file mismatch'),
            self::SEAL_ALTERED => __('Seal altered'),
            self::LINK_BROKEN => __('Broken link'),
            self::SEALS_MISSING => __('Seals missing'),
            self::CHAIN_END => __('End of chain mismatch'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::RECORD_CHANGED => __('The record exists, but its content no longer matches the fingerprint stored in its seal.'),
            self::RECORD_DELETED => __('The seal exists, but the record it protects can no longer be found.'),
            self::RECORD_UNSEALED => __('A record exists that was never sealed, so it was not added through PitoVault.'),
            self::FILE_MISMATCH => __('The stored evidence file is missing or its contents differ from the file that was uploaded.'),
            self::SEAL_ALTERED => __('The seal itself has been edited: its hash no longer matches what it records.'),
            self::LINK_BROKEN => __('The seal does not point to the seal before it, so the chain was broken at this point.'),
            self::SEALS_MISSING => __('Seal numbers are missing from the sequence, so seals were removed.'),
            self::CHAIN_END => __('The newest seal does not match the recorded end of the chain, so seals may have been removed from the end.'),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::RECORD_CHANGED => 'pencil-square',
            self::RECORD_DELETED => 'trash',
            self::RECORD_UNSEALED => 'document-plus',
            self::FILE_MISMATCH => 'paper-clip',
            self::SEAL_ALTERED, self::LINK_BROKEN => 'link-slash',
            self::SEALS_MISSING, self::CHAIN_END => 'queue-list',
        };
    }
}
