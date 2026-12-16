<?php

namespace App\Enums;

use App\Models\Report;
use Illuminate\Database\Eloquent\Builder;

/**
 * The headline views of a caseload, shown as clickable count tiles on the
 * reports list and on staff profiles.
 */
enum CaseScopeEnum: string
{
    case OPEN = 'open';
    case REPLY_NEEDED = 'reply';
    case HIGH_PRIORITY = 'high';
    case STALE = 'stale';
    case FINISHED = 'finished';
    case ALL = 'all';

    public function label(): string
    {
        return match ($this) {
            self::OPEN => __('Open'),
            self::REPLY_NEEDED => __('Reply needed'),
            self::HIGH_PRIORITY => __('High priority'),
            self::STALE => __('No update in :days days', ['days' => self::staleDays()]),
            self::FINISHED => __('Resolved or closed'),
            self::ALL => __('All'),
        };
    }

    /**
     * Shown when the view holds no cases.
     */
    public function emptyMessage(): string
    {
        return match ($this) {
            self::OPEN => __('No open cases.'),
            self::REPLY_NEEDED => __('No reporters are waiting for a reply.'),
            self::HIGH_PRIORITY => __('No open high priority cases.'),
            self::STALE => __('No open cases have gone :days days without a status change.', ['days' => self::staleDays()]),
            self::FINISHED => __('No resolved or closed cases.'),
            self::ALL => __('No cases to show.'),
        };
    }

    /**
     * Colour for a non-zero count, drawing the eye to cases that need attention.
     */
    public function alertColor(): ?string
    {
        return match ($this) {
            self::HIGH_PRIORITY => 'red',
            self::STALE, self::REPLY_NEEDED => 'amber',
            default => null,
        };
    }

    /**
     * Narrow a reports query to this view.
     *
     * @param  Builder<Report>  $query
     * @return Builder<Report>
     */
    public function apply(Builder $query): Builder
    {
        return match ($this) {
            self::OPEN => $query->open(),
            self::REPLY_NEEDED => $query->replyNeeded(),
            self::HIGH_PRIORITY => $query->open()->highPriority(),
            self::STALE => $query->stale(),
            self::FINISHED => $query->closed(),
            self::ALL => $query,
        };
    }

    private static function staleDays(): int
    {
        return (int) config('pitovault.stale_case_days');
    }
}
