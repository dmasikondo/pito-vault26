<?php

namespace App\Actions\Staff;

use App\Models\StaffActivity;
use App\Models\User;
use App\Notifications\StaffSignInResetNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class ResetStaffSignIn
{
    /**
     * Let someone who lost their phone or passkey start again: remove every
     * second sign-in step, end their access and email a set-password link.
     * A null actor means the reset was run on the server.
     *
     * Authorization is the caller's responsibility.
     */
    public function handle(User $target, ?User $actor = null): void
    {
        $hadSecondFactor = $target->hasSecondFactor();

        DB::transaction(function () use ($target, $actor, $hadSecondFactor): void {
            $target->forceFill([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
            ])->save();

            $target->passkeys()->delete();
            $target->unsetRelation('passkeys');

            $this->revokeAccess($target);

            StaffActivity::create([
                'user_id' => $target->id,
                'actor_id' => $actor?->id,
                'field' => 'sign_in',
                'from_value' => $hadSecondFactor ? 'Set up' : 'Not set up',
                'to_value' => $actor === null ? 'Reset on the server' : 'Reset',
            ]);
        });

        $target->notify(new StaffSignInResetNotification(Password::createToken($target)));
    }

    /**
     * Replace the password with an unusable one and end every session.
     */
    public function revokeAccess(User $user): void
    {
        $user->forceFill([
            'password' => Str::password(64),
            'remember_token' => Str::random(60),
        ])->save();

        $this->endSessions($user);
    }

    /**
     * Sign the person out on every device where sessions are kept in the database.
     * With other session drivers EnsureUserIsActive or the changed password does it on their next request.
     */
    public function endSessions(User $user): void
    {
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->delete();
        }
    }
}
