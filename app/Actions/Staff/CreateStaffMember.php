<?php

namespace App\Actions\Staff;

use App\Enums\RoleEnum;
use App\Models\StaffActivity;
use App\Models\User;
use App\Notifications\StaffInvitationNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class CreateStaffMember
{
    /**
     * Create a backend staff account with a single role and email the new
     * staff member a link to set their own password.
     *
     * Authorization and validation are the caller's responsibility.
     *
     * Only supervisors and investigators keep a department; it is dropped for
     * administrators. Only investigators keep a supervisor.
     *
     * @param  array{first_name: string, last_name: string, email: string, department_id?: int|string|null, supervisor_id?: int|string|null}  $attributes
     */
    public function handle(array $attributes, RoleEnum $role): User
    {
        $user = DB::transaction(function () use ($attributes, $role) {
            $user = User::create([
                'first_name' => $attributes['first_name'],
                'last_name' => $attributes['last_name'],
                'email' => $attributes['email'],
                'department_id' => $role->requiresDepartment() ? ($attributes['department_id'] ?? null) : null,
                'supervisor_id' => $role === RoleEnum::INVESTIGATOR ? (($attributes['supervisor_id'] ?? null) ?: null) : null,
                // Unusable random password until the invitation is accepted.
                'password' => Str::password(64),
                'is_active' => true,
            ]);

            $user->assignRole($role->value);

            return $user;
        });

        $this->sendInvitation($user);

        return $user;
    }

    /**
     * Send a fresh set-password link to someone who has not used their
     * invitation yet, and note it in the account history. The account itself
     * is not touched, and a new link replaces any earlier one.
     *
     * Authorization is the caller's responsibility.
     */
    public function resendInvitation(User $user, User $actor): void
    {
        $this->sendInvitation($user);

        StaffActivity::create([
            'user_id' => $user->id,
            'actor_id' => $actor->id,
            'field' => 'invitation',
            'from_value' => null,
            'to_value' => 'Sent again',
        ]);
    }

    public function sendInvitation(User $user, bool $afterEmailChange = false): void
    {
        $roleLabel = $user->roles()->first()?->label ?? 'Staff';

        $user->notify(new StaffInvitationNotification(Password::createToken($user), $roleLabel, $afterEmailChange));
    }
}
