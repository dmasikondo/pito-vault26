<?php

namespace App\Console\Commands;

use App\Actions\Staff\ResetStaffSignIn;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('pitovault:reset-sign-in {email : The staff member\'s email address} {--force : Do not ask for confirmation}')]
#[Description('Remove a staff member\'s authenticator app and passkeys, and email them a set-password link')]
class ResetSignIn extends Command
{
    /**
     * Execute the console command. Meant for a super administrator nobody
     * else can reset; other accounts are reset from the staff area.
     */
    public function handle(ResetStaffSignIn $resetStaffSignIn): int
    {
        $user = User::firstWhere('email', $this->argument('email'));

        if ($user === null) {
            $this->error('No staff account uses that email address.');

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm("Reset sign-in for {$user->full_name}? They will be signed out, and their password, authenticator app and passkeys will stop working.")) {
            $this->info('Nothing was changed.');

            return self::FAILURE;
        }

        $resetStaffSignIn->handle($user);

        $this->info("Sign-in reset. A set-password link was sent to {$user->email}.");

        return self::SUCCESS;
    }
}
