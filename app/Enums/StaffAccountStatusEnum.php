<?php

namespace App\Enums;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Where a staff account stands: still waiting for its first sign-in after
 * the invitation, in use, or switched off by an administrator.
 */
enum StaffAccountStatusEnum: string
{
    case ACTIVE = 'active';
    case INVITED = 'invited';
    case DEACTIVATED = 'deactivated';

    public static function for(User $user): self
    {
        return match (true) {
            ! $user->is_active => self::DEACTIVATED,
            $user->last_login_at === null => self::INVITED,
            default => self::ACTIVE,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => __('Active'),
            self::INVITED => __('Invitation pending'),
            self::DEACTIVATED => __('Deactivated'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::ACTIVE => 'green',
            self::INVITED => 'sky',
            self::DEACTIVATED => 'zinc',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::ACTIVE => 'check-circle',
            self::INVITED => 'envelope',
            self::DEACTIVATED => 'no-symbol',
        };
    }

    /**
     * Shown when no account has this status.
     */
    public function emptyMessage(): string
    {
        return match ($this) {
            self::ACTIVE => __('No active staff match these filters.'),
            self::INVITED => __('No invitations are waiting to be accepted.'),
            self::DEACTIVATED => __('No deactivated accounts match these filters.'),
        };
    }

    /**
     * Narrow a users query to accounts with this status.
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function apply(Builder $query): Builder
    {
        return match ($this) {
            self::ACTIVE => $query->where('is_active', true)->whereNotNull('last_login_at'),
            self::INVITED => $query->where('is_active', true)->whereNull('last_login_at'),
            self::DEACTIVATED => $query->where('is_active', false),
        };
    }
}
