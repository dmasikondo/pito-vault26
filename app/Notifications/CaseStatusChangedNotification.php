<?php

namespace App\Notifications;

use App\Enums\ReportStatusEnum;
use App\Models\Report;
use App\Models\ReportActivity;
use App\Notifications\Concerns\DeliversInAppImmediately;
use App\Notifications\Concerns\SendsPushNotifications;
use App\Notifications\Contracts\HasPushText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the assignee and their supervisor that a case moved to another status.
 *
 * Never includes the report's subject, description, tracking token or the
 * reason given in the case log: only the case reference, category and the
 * statuses involved.
 */
class CaseStatusChangedNotification extends Notification implements HasPushText, ShouldQueue
{
    use DeliversInAppImmediately, Queueable, SendsPushNotifications;

    public function __construct(
        public Report $report,
        public ReportActivity $activity,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->withPush($notifiable, ['database', 'mail']);
    }

    public static function pushText(array $data): string
    {
        return 'A case you are following has changed status.';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Case {$this->report->reference} is now {$this->toLabel()}")
            ->greeting('Hello '.$notifiable->first_name.',')
            ->line($this->message())
            ->action('Open the case', route('staff.notifications.show', $this->id))
            ->line('Sign in to read the details. They are not included in this email to keep the report confidential.');
    }

    /**
     * The link is not stored: it is built from report_uuid when the notification
     * is opened, so stored notifications survive changes to the case URLs.
     *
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
        $from = ReportStatusEnum::tryFrom((string) $this->activity->from_value)?->label() ?? 'an earlier status';
        $by = $this->activity->user?->full_name;

        return "Case {$this->report->reference} ({$this->report->category->label()}) moved from {$from} to {$this->toLabel()}"
            .($by ? " by {$by}." : '.');
    }

    private function toLabel(): string
    {
        return ReportStatusEnum::tryFrom((string) $this->activity->to_value)?->label() ?? 'a new status';
    }
}
