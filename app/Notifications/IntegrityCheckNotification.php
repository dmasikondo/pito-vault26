<?php

namespace App\Notifications;

use App\Notifications\Concerns\DeliversInAppImmediately;
use App\Notifications\Concerns\SendsPushNotifications;
use App\Notifications\Contracts\HasPushText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The daily integrity check result for administrators.
 *
 * A passing check carries the latest seal's hash. Kept in admins' inboxes,
 * these emails are a record outside the database: if the chain were ever
 * rebuilt to hide a change, an emailed hash would no longer be in it.
 *
 * Never includes report content, only seal numbers and case references.
 */
class IntegrityCheckNotification extends Notification implements HasPushText, ShouldQueue
{
    use DeliversInAppImmediately, Queueable, SendsPushNotifications;

    /** Problems listed in the email; the rest are counted. */
    private const LISTED_PROBLEMS = 10;

    /**
     * @param  list<string>  $problems
     */
    public function __construct(
        public int $sealsChecked,
        public ?int $latestSequence,
        public ?string $latestHash,
        public array $problems,
    ) {}

    public function passed(): bool
    {
        return $this->problems === [];
    }

    /**
     * A failure is also kept in the in-app notifications so it cannot be missed.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->passed() ? ['mail'] : $this->withPush($notifiable, ['mail', 'database']);
    }

    public static function pushText(array $data): string
    {
        return 'The integrity check found a problem.';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->greeting('Hello '.$notifiable->first_name.',');

        if ($this->passed()) {
            $mail->subject("Integrity check passed ({$this->sealsChecked} records sealed)")
                ->line("All {$this->sealsChecked} seals were checked. No sealed report, evidence file or case activity has been changed or deleted.");
        } else {
            $mail->error()
                ->subject('Integrity check FAILED: '.count($this->problems).' problem(s) found')
                ->line('The daily integrity check found signs that records were changed, deleted or added outside the application:');

            foreach (array_slice($this->problems, 0, self::LISTED_PROBLEMS) as $problem) {
                $mail->line("- {$problem}");
            }

            if (count($this->problems) > self::LISTED_PROBLEMS) {
                $mail->line('…and '.(count($this->problems) - self::LISTED_PROBLEMS).' more.');
            }

            $mail->line('Run `php artisan pitovault:verify-integrity` on the server for the full list.');
        }

        if ($this->latestHash !== null) {
            $mail->line("Latest seal: #{$this->latestSequence}")
                ->line("Seal hash: {$this->latestHash}")
                ->line('Keep this email. It is an outside record of the chain: if the database were rewritten to hide a change, this hash would no longer match.');
        }

        return $mail;
    }

    /**
     * @return array{message: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'message' => 'The integrity check found '.count($this->problems).' problem(s): '.($this->problems[0] ?? ''),
        ];
    }
}
