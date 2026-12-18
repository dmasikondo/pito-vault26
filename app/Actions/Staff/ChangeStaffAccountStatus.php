<?php

namespace App\Actions\Staff;

use App\Models\StaffActivity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ChangeStaffAccountStatus
{
    public function __construct(private ResetStaffSignIn $resetStaffSignIn) {}

    /**
     * Stop the account from signing in and end its open sessions. Reports,
     * case history and the account itself are kept, so it can be reactivated.
     *
     * Authorization is the caller's responsibility.
     */
    public function deactivate(User $target, User $actor): void
    {
        if (! $target->is_active) {
            return;
        }

        DB::transaction(function () use ($target, $actor): void {
            $target->deactivate();
            $this->resetStaffSignIn->endSessions($target);
            $this->record($target, $actor, from: 'Active', to: 'Deactivated');
        });
    }

    /**
     * Let the account sign in again with its existing password and second step.
     *
     * Authorization is the caller's responsibility.
     */
    public function reactivate(User $target, User $actor): void
    {
        if ($target->is_active) {
            return;
        }

        DB::transaction(function () use ($target, $actor): void {
            $target->activate();
            $this->record($target, $actor, from: 'Deactivated', to: 'Active');
        });
    }

    private function record(User $target, User $actor, string $from, string $to): void
    {
        StaffActivity::create([
            'user_id' => $target->id,
            'actor_id' => $actor->id,
            'field' => 'status',
            'from_value' => $from,
            'to_value' => $to,
        ]);
    }
}
