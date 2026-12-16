<?php

namespace App\Actions\Reports;

use App\Enums\RoleEnum;
use App\Models\Report;
use App\Models\User;
use App\Notifications\ReportMessageReceivedNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Tells the assignee and their supervisor that the reporter wrote to them, or
 * administrators when nobody active is assigned. Someone who has not yet seen
 * an earlier message on the case is not told again, so a run of messages
 * sends one email.
 */
class NotifyReporterMessage
{
    public function handle(Report $report): void
    {
        $recipients = $this->caseHandlers($report)
            ->whenEmpty(fn (): Collection => $this->administrators())
            ->reject(fn (User $user): bool => $user->unreadNotifications()
                ->where('type', ReportMessageReceivedNotification::class)
                ->where('data', 'like', "%{$report->uuid}%")
                ->exists());

        Notification::send($recipients, new ReportMessageReceivedNotification($report));
    }

    /**
     * @return Collection<int, User>
     */
    private function caseHandlers(Report $report): Collection
    {
        $assignee = $report->assignee;

        return collect([$assignee, $assignee?->supervisor])
            ->filter(fn (?User $user): bool => $user !== null && $user->is_active)
            ->values();
    }

    /**
     * @return Collection<int, User>
     */
    private function administrators(): Collection
    {
        return User::query()
            ->active()
            ->whereHas('roles', fn ($roles) => $roles->whereIn('name', [RoleEnum::SUPERADMIN->value, RoleEnum::ADMIN->value]))
            ->get()
            ->toBase();
    }
}
