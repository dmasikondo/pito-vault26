<?php

namespace App\Actions\Reports;

use App\Models\Report;
use App\Models\ReportMessage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Adds a message to the conversation between a reporter and the staff
 * handling their case. Both methods return null when the case was finished
 * in the meantime, because finished cases take no new messages.
 */
class SendReportMessage
{
    public function __construct(
        public StoreReportAttachment $storeAttachment,
        public NotifyReporterMessage $notifyReporterMessage,
    ) {}

    public function fromStaff(Report $report, User $author, string $body): ?ReportMessage
    {
        return $this->save($report, [
            'user_id' => $author->id,
            'from_reporter' => false,
            'body' => $body,
            'submission_id' => (string) Str::uuid(),
        ]);
    }

    /**
     * The submission id comes from the form. Sending the same one again, for
     * example by refreshing the page, returns the message already saved.
     *
     * @param  array<int, UploadedFile>  $files
     */
    public function fromReporter(Report $report, string $body, string $submissionId, array $files = []): ?ReportMessage
    {
        $message = $this->save($report, [
            'user_id' => null,
            'from_reporter' => true,
            'body' => $body,
            'submission_id' => Str::lower($submissionId),
        ], $files);

        if ($message?->wasRecentlyCreated) {
            // The message is safely stored; a problem telling staff must not look like a failure to the reporter.
            rescue(fn () => $this->notifyReporterMessage->handle($message->report));
        }

        return $message;
    }

    /**
     * @param  array{user_id: ?int, from_reporter: bool, body: string, submission_id: string}  $attributes
     * @param  array<int, UploadedFile>  $files
     */
    private function save(Report $report, array $attributes, array $files = []): ?ReportMessage
    {
        $storedPaths = [];

        try {
            return DB::transaction(function () use ($report, $attributes, $files, &$storedPaths): ?ReportMessage {
                $current = Report::query()->whereKey($report->getKey())->lockForUpdate()->firstOrFail();

                $alreadySent = $current->messages()->firstWhere('submission_id', $attributes['submission_id']);

                if ($alreadySent !== null || ! $current->isOpen()) {
                    return $alreadySent;
                }

                $message = $current->messages()->create($attributes);

                foreach ($files as $file) {
                    $storedPaths[] = $this->storeAttachment->handle($current, $file, $message)->path;
                }

                return $message;
            });
        } catch (Throwable $exception) {
            Storage::disk(config('pitovault.attachments.disk'))->delete($storedPaths);

            throw $exception;
        }
    }
}
