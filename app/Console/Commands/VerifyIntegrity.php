<?php

namespace App\Console\Commands;

use App\Enums\RoleEnum;
use App\Models\User;
use App\Notifications\IntegrityCheckNotification;
use App\Support\Integrity\IntegrityChain;
use App\Support\Integrity\IntegrityCheckHistory;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

#[Signature('pitovault:verify-integrity
    {--files : Also decrypt every evidence file and compare it with its fingerprint (slow)}
    {--notify : Email the result to administrators}')]
#[Description('Check the tamper-evident chain of reports, evidence and case activity')]
class VerifyIntegrity extends Command
{
    /**
     * Execute the console command. Exits with a failure code when any
     * problem is found, so a scheduler or monitor can react to it. The
     * result is also shown on the staff Integrity page.
     */
    public function handle(IntegrityChain $chain, IntegrityCheckHistory $history): int
    {
        $filesChecked = (bool) $this->option('files');
        $result = $chain->verify(checkFiles: $filesChecked);
        $problems = array_map(IntegrityCheckHistory::describe(...), $history->record($result, $filesChecked)['problems']);

        if ($result->passed()) {
            $this->info("All {$result->sealsChecked} seals check out. Every sealed record is unchanged.");
        } else {
            $this->error(count($problems).' integrity problem(s) found:');

            foreach ($problems as $problem) {
                $this->line(" - {$problem}");
            }
        }

        if ($result->latestSeal !== null) {
            $this->line("Latest seal: #{$result->latestSeal->sequence} {$result->latestSeal->hash}");
        }

        if ($this->option('notify')) {
            $admins = User::query()
                ->active()
                ->whereHas('roles', fn ($roles) => $roles->whereIn('name', [RoleEnum::SUPERADMIN->value, RoleEnum::ADMIN->value]))
                ->get();

            Notification::send($admins, new IntegrityCheckNotification(
                sealsChecked: $result->sealsChecked,
                latestSequence: $result->latestSeal?->sequence,
                latestHash: $result->latestSeal?->hash,
                problems: $problems,
            ));
        }

        return $result->passed() ? self::SUCCESS : self::FAILURE;
    }
}
