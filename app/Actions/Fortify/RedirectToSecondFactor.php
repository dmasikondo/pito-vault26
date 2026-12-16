<?php

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Fortify;

class RedirectToSecondFactor extends RedirectIfTwoFactorAuthenticatable
{
    /**
     * After the password is verified, ask for the authenticator app code.
     * An account protected only by a passkey has no code to ask for, so its
     * password is refused: otherwise the password alone would open it.
     *
     * @param  Request  $request
     * @param  callable  $next
     * @return mixed
     */
    public function handle($request, $next)
    {
        /** @var User $user */
        $user = $this->validateCredentials($request);

        if ($user->hasEnabledTwoFactorAuthentication()) {
            return $this->twoFactorChallengeResponse($request, $user);
        }

        if (User::secondFactorRequired() && $user->hasPasskeysEnabled()) {
            throw ValidationException::withMessages([
                Fortify::username() => [__('This account uses a passkey. Choose "Sign in with a passkey".')],
            ]);
        }

        // The password was typed a moment ago, so setting up a second step
        // straight after signing in does not ask for it again.
        if ($user->needsSecondFactor()) {
            $request->session()->passwordConfirmed();
        }

        return $next($request);
    }
}
