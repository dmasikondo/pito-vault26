<?php

namespace App\Console\Commands;

use App\Enums\RoleEnum;
use App\Models\User;
use App\Notifications\IntegrityCheckNotification;
use App\Support\Integrity\IntegrityCheckHistory;
use App\Support\Integrity\IntegrityCheckRunner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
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
     * result is also shown on the staff Integrity page, and a run that
     * fails to complete is noted there before the error is reported.
     */
    public function handle(IntegrityCheckRunner $runner): int
    {
        $filesChecked = (bool) $this->option('files');
        $admins = $this->option('notify')
            ? User::query()
                ->active()
                ->whereHas('roles', fn ($roles) => $roles->whereIn('name', [RoleEnum::SUPERADMIN->value, RoleEnum::ADMIN->value]))
                ->get()
            : new Collection;

        ['result' => $result, 'check' => $check] = $runner->run(
            checkFiles: $filesChecked,
            checkedBy: null,
            source: IntegrityCheckHistory::SOURCE_COMMAND,
            notified: (bool) $this->option('notify'),
            notifiedCount: $admins->count(),
        );
        $problems = array_map(IntegrityCheckHistory::describe(...), $check['problems']);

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
