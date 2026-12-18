<?php

namespace App\Actions\Staff;

use App\Enums\RoleEnum;
use App\Models\StaffActivity;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ChangeInvestigatorTeam
{
    /**
     * Put an investigator in a supervisor's team, move them to another team,
     * or (with a null supervisor) take them out of their team, and record the
     * change in their account history. Their cases stay assigned to them, so
     * the team figures follow them.
     *
     * Authorization is the caller's responsibility.
     *
     * @throws ValidationException when the investigator or supervisor is not eligible
     */
    public function handle(User $investigator, ?User $supervisor, User $actor, string $errorKey = 'supervisor'): void
    {
        $investigator->loadMissing(['roles', 'supervisor']);

        if (! $investigator->is_active || ! $investigator->isInvestigator()) {
            throw ValidationException::withMessages([$errorKey => __('Only active investigators can be placed in a team.')]);
        }

        if ($supervisor !== null && (! $supervisor->is_active || ! $supervisor->hasRole(RoleEnum::SUPERVISOR))) {
            throw ValidationException::withMessages([$errorKey => __('Choose an active supervisor.')]);
        }

        if ($supervisor?->id === $investigator->supervisor_id) {
            throw ValidationException::withMessages([$errorKey => $supervisor === null
                ? __(':name is not in a team.', ['name' => $investigator->full_name])
                : __(':investigator is already in :supervisor\'s team.', ['investigator' => $investigator->full_name, 'supervisor' => $supervisor->full_name]),
            ]);
        }

        $previousSupervisor = $investigator->supervisor;

        DB::transaction(function () use ($investigator, $supervisor, $actor, $previousSupervisor): void {
            $investigator->update(['supervisor_id' => $supervisor?->id]);
            $investigator->setRelation('supervisor', $supervisor);

            StaffActivity::create([
                'user_id' => $investigator->id,
                'actor_id' => $actor->id,
                'field' => 'supervisor',
                'from_value' => $previousSupervisor?->full_name,
                'to_value' => $supervisor?->full_name,
            ]);
        });
    }
}
