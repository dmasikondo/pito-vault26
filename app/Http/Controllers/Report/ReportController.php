<?php

namespace App\Http\Controllers\Report;

use App\Actions\Reports\AutoAssignReport;
use App\Actions\Reports\SendReportMessage;
use App\Actions\Reports\StoreReportAttachment;
use App\Enums\ReportCategoryEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreReportRequest;
use App\Models\Department;
use App\Models\Report;
use App\Models\ReportMessage;
use App\Support\Integrity\IntegrityChain;
use App\Support\PublicFormLimits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class ReportController extends Controller
{
    /**
     * Show the anonymous submission form.
     */
    public function create(): View
    {
        return view('report.create', [
            'departments' => Department::ordered()->get(['id', 'name']),
        ]);
    }

    /**
     * Store a new report.
     *
     * Tracking token is auto-generated in Report::booted().
     * No user identity is attached. The report is then auto-assigned or
     * flagged to admins (see AutoAssignReport). JSON requests (the form's upload-progress
     * submit) receive the confirmation URL instead of a redirect.
     */
    public function store(StoreReportRequest $request, StoreReportAttachment $storeAttachment, AutoAssignReport $autoAssignReport): RedirectResponse|JsonResponse
    {
        $category = ReportCategoryEnum::from($request->validated('category'));
        $storedPaths = [];

        try {
            $report = DB::transaction(function () use ($request, $category, $storeAttachment, &$storedPaths): Report {
                $report = Report::create([
                    ...$request->safe()->except(['attachments', 'incident_year', 'incident_month', 'incident_ongoing']),
                    'incident_date' => $request->incidentDate(),
                    'priority' => $category->defaultPriority(),
                ]);

                foreach ($request->file('attachments', []) as $file) {
                    $storedPaths[] = $storeAttachment->handle($report, $file)->path;
                }

                return $report;
            });
        } catch (Throwable $exception) {
            Storage::disk(config('pitovault.attachments.disk'))->delete($storedPaths);

            throw $exception;
        }

        // The report is safely stored; a problem assigning it must not fail the reporter's submission.
        rescue(fn () => $autoAssignReport->handle($report));

        // Signed, so the limit on wrong tokens never hides a reporter's own token from them.
        $confirmationUrl = url(URL::signedRoute('report.submitted', ['token' => $report->tracking_token], absolute: false));

        if ($request->expectsJson()) {
            return response()->json(['redirect' => $confirmationUrl]);
        }

        return redirect()->to($confirmationUrl);
    }

    /**
     * Confirmation page shown immediately after submission.
     * Displays the tracking token and the receipt seal, and asks the
     * reporter to save both.
     */
    public function submitted(string $token, IntegrityChain $chain): View
    {
        // We look up the report so the page can show category / subject preview.
        // We never show body content on this page to minimise re-exposure risk.
        $report = Report::where('tracking_token', $token)->firstOrFail();

        return view('report.submitted', [
            'report' => $report,
            'receipt' => $chain->receiptFor($report),
        ]);
    }

    /**
     * Show the token-entry page for tracking a report.
     */
    public function trackForm(): View
    {
        return view('report.track');
    }

    /**
     * Look up a report by tracking token and show its status and messages.
     */
    public function track(Request $request): Response|RedirectResponse|JsonResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
        ]);

        $report = $this->findByToken($request);

        return $report === null ? $this->unknownToken($request) : $this->statusPage($report, messageSent: $request->boolean('sent'));
    }

    /**
     * Save a message from the reporter. The status page is shown directly, not
     * through a redirect, because a redirect would have to carry the token in the
     * address or the session. For the same reason validation is done by hand:
     * Laravel's own would put the typed message in the session unencrypted.
     * JSON requests (the form with JavaScript on) receive only the outcome.
     */
    public function message(Request $request, SendReportMessage $sendMessage): Response|RedirectResponse|JsonResponse
    {
        $report = $this->findByToken($request);

        if ($report === null) {
            return $this->unknownToken($request);
        }

        $validator = Validator::make($request->all(), [
            'message' => ['required', 'string', 'max:'.ReportMessage::MAX_LENGTH],
            'submission_id' => ['required', 'uuid'],
            ...StoreReportRequest::attachmentRules(),
        ], [
            ...(new StoreReportRequest)->messages(),
            'message.required' => __('Write a message before sending.'),
            'message.max' => __('Your message can be at most :max characters.'),
        ]);

        if ($validator->fails()) {
            return $this->messageRefused($request, $report, $validator->errors(), 422);
        }

        $limitKey = 'report-message:'.$report->id;

        if (RateLimiter::tooManyAttempts($limitKey, max(1, (int) config('pitovault.limits.messages_per_hour')))) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($limitKey) / 60));

            return $this->messageRefused($request, $report, new MessageBag([
                'message' => "Too many messages have been sent about this report. Your message has not been sent. Try again in about {$minutes} ".str('minute')->plural($minutes).'.',
            ]), 429);
        }

        $message = $sendMessage->fromReporter(
            $report,
            $request->input('message'),
            $request->input('submission_id'),
            $request->file('attachments', []),
        );

        if ($message === null) {
            return $this->messageRefused($request, $report->refresh(), new MessageBag([
                'message' => __('This case has just been finished, so your message was not sent. If you have something to add, submit a new report.'),
            ]), 409);
        }

        if ($message->wasRecentlyCreated) {
            RateLimiter::hit($limitKey, 3600);
        }

        // A fresh id lets the page send another message without reloading.
        return $request->expectsJson()
            ? response()->json(['sent' => true, 'submission_id' => (string) Str::uuid()])
            : $this->statusPage($report, messageSent: true);
    }

    /**
     * Polled by an open tracking page so new messages appear without reloading.
     * Only answers a page that already showed this report: the proof it holds
     * shows the token was entered correctly, so this can't be used to guess tokens.
     */
    public function latestMessages(Request $request): JsonResponse
    {
        $report = PublicFormLimits::hasValidProof($request) ? $this->findByToken($request) : null;

        if ($report === null) {
            return response()->json(['errors' => ['token' => [__('Your report could not be found.')]]], 404)
                ->header('Cache-Control', 'no-store, private');
        }

        $latestId = (int) $report->messages()->reorder()->max('id');
        $data = ['latest_id' => $latestId, 'open' => $report->isOpen()];

        if ($latestId > $request->integer('after')) {
            $data['html'] = Blade::render('<x-report.message-list :messages="$messages" />', [
                'messages' => $report->messages()->withCount('attachments')->get(),
            ]);
        }

        return response()->json($data)->header('Cache-Control', 'no-store, private');
    }

    private function findByToken(Request $request): ?Report
    {
        $token = $request->input('token');

        return is_string($token)
            ? Report::firstWhere('tracking_token', strtoupper(trim($token)))
            : null;
    }

    private function unknownToken(Request $request): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['errors' => ['message' => [__('Your report could not be found, so your message was not sent.')]]], 404);
        }

        // Only the token is kept to refill the form, never a message typed with it.
        return redirect()->back(fallback: route('report.track'))
            ->withInput($request->only('token'))
            ->withErrors(['token' => __('No report found with that tracking token. Please check and try again.')]);
    }

    private function messageRefused(Request $request, Report $report, MessageBag $errors, int $status): Response|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['errors' => $errors->toArray()], $status);
        }

        $draft = $request->input('message');

        return $this->statusPage($report, $errors, is_string($draft) ? $draft : '', $status);
    }

    /**
     * Not stored by the browser, so pressing Back after leaving does not bring
     * the conversation up again.
     */
    private function statusPage(Report $report, ?MessageBag $errors = null, string $draft = '', int $status = 200, bool $messageSent = false): Response
    {
        $chain = app(IntegrityChain::class);

        $view = view('report.status', [
            'report' => $report,
            'receipt' => $chain->receiptFor($report),
            'integrity' => $chain->verifyReport($report),
            'messages' => $report->messages()->withCount('attachments')->get(),
            'draft' => $draft,
            'messageSent' => $messageSent,
        ])->withErrors($errors ?? []);

        return response($view, $status)->header('Cache-Control', 'no-store, private');
    }
}
