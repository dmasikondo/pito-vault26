<?php

namespace App\Support\Integrity;

use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Throwable;

/**
 * Reads how the automatic integrity check is scheduled from the application's
 * real schedule (routes/console.php), the same way `schedule:list` does, so
 * the page never states a time the scheduler is not using. Read-only.
 */
class IntegrityMonitoring
{
    public const COMMAND = 'pitovault:verify-integrity';

    /**
     * The scheduled automatic check, or null when none is scheduled or the
     * schedule could not be read.
     *
     * @return array{expression: string, description: string, next_run: CarbonImmutable, emails: bool, timezone: string}|null
     */
    public function schedule(): ?array
    {
        try {
            app(ConsoleKernel::class)->bootstrap();

            /** @var Event|null $event */
            $event = collect(app(Schedule::class)->events())
                ->first(fn (Event $event): bool => str_contains((string) $event->command, self::COMMAND));

            if ($event === null) {
                return null;
            }

            $timezone = (string) ($event->timezone ?: config('app.timezone'));
            $nextRun = CarbonImmutable::instance($event->nextRunDate())->setTimezone($timezone);

            return [
                'expression' => $event->expression,
                'description' => $this->describe($event->expression),
                'next_run' => $nextRun,
                'emails' => str_contains((string) $event->command, '--notify'),
                'timezone' => $timezone,
            ];
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    /**
     * "Every day at 06:00" for a daily cron expression, otherwise the expression itself.
     */
    private function describe(string $expression): string
    {
        if (preg_match('/^(\d{1,2}) (\d{1,2}) \* \* \*$/', $expression, $parts) === 1) {
            return __('Every day at :time', ['time' => sprintf('%02d:%02d', (int) $parts[2], (int) $parts[1])]);
        }

        return __('On the schedule :expression', ['expression' => $expression]);
    }
}
