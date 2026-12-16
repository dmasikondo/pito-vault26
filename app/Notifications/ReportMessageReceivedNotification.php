<?php

namespace App\Notifications;

use App\Models\Report;
use App\Notifications\Concerns\DeliversInAppImmediately;
use App\Notifications\Concerns\SendsPushNotifications;
use App\Notifications\Contracts\HasPushText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the people handling a case that the reporter wrote to them. Never
 * includes the message itself: only the case reference and category.
 */
class ReportMessageReceivedNotification extends Notification implements HasPushText, ShouldQueue
{
    use DeliversInAppImmediately, Queueable, SendsPushNotifications;

    public function __construct(public Report $report) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->withPush($notifiable, ['database', 'mail']);
    }

    public static function pushText(array $data): string
    {
        return 'You have a new message about a case.';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("New message on case {$this->report->reference}")
            ->greeting('Hello '.$notifiable->first_name.',')
            ->line($this->message())
            ->action('Open the case', route('staff.notifications.show', $this->id))
            ->line('Sign in to read it. The message is not included in this email to keep the report confidential.');
    }

    /**
     * @return array{report_uuid: string, message: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'report_uuid' => $this->report->uuid,
            'message' => $this->message(),
        ];
    }

    private function message(): string
    {
        return "The reporter sent a message on case {$this->report->reference} ({$this->report->category->label()}).";
    }
}
