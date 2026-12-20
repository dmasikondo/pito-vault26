<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Report;
use App\Notifications\ReportMessageReceivedNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

class NotificationController extends Controller
{
    /**
     * Open a notification from the bell list or its email: mark it read, then
     * go to the case it is about. A message notification opens the case on its
     * Messages tab. Unknown notifications, other people's, and cases that are
     * gone or no longer visible lead back to the dashboard.
     */
    public function show(Request $request, string $notification): RedirectResponse
    {
        $notification = $request->user()->notifications()->find($notification);

        if ($notification === null) {
            return redirect()->route('dashboard');
        }

        $notification->markAsRead();

        $report = $this->reportFor($notification);

        if ($report === null || $request->user()->cannot('view', $report)) {
            return redirect()->route('dashboard');
        }

        $caseUrl = route('staff.reports.show', $report);

        return redirect()->to($notification->type === ReportMessageReceivedNotification::class ? $caseUrl.'#messages' : $caseUrl);
    }

    /**
     * The case link is built from the stored report_uuid rather than a stored URL,
     * so notifications sent before a change to the case URLs still open the case.
     * A numeric report_id is still understood for notifications saved before
     * uuids were introduced.
     */
    private function reportFor(DatabaseNotification $notification): ?Report
    {
        return match (true) {
            isset($notification->data['report_uuid']) => Report::firstWhere('uuid', $notification->data['report_uuid']),
            isset($notification->data['report_id']) => Report::find($notification->data['report_id']),
            default => null,
        };
    }
}
