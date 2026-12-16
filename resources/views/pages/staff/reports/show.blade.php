<?php

use App\Actions\Reports\SendReportMessage;
use App\Enums\ReportActivityTypeEnum;
use App\Enums\ReportStatusEnum;
use App\Models\Report;
use App\Models\ReportActivity;
use App\Models\ReportMessage;
use App\Models\User;
use App\Notifications\ReportMessageReceivedNotification;
use App\Support\Integrity\IntegrityChain;
use App\Support\Integrity\IntegrityCheckResult;
use Carbon\CarbonInterface;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Report')] class extends Component {
    public Report $report;

    public ?string $assigneeId = null;

    public bool $includeSameDepartment = false;

    public string $assignmentReason = '';

    public string $priority = '2';

    public string $statusReason = '';

    public string $note = '';

    public string $message = '';

    /** The newest case log entry of any kind this page has shown. */
    #[Locked]
    public int $seenActivityId = 0;

    /** The newest status, assignment or priority change this page has shown. */
    #[Locked]
    public int $seenChangeId = 0;

    /** The newest message this page has shown. */
    #[Locked]
    public int $seenMessageId = 0;

    /** A change made by someone else, announced at the top of the page. */
    #[Locked]
    public ?int $updateBannerActivityId = null;

    #[Locked]
    public ?int $updateBannerMessageId = null;

    /**
     * Log entries that change how the case is handled. Acting on a page that
     * has not shown the latest of these could repeat or undo someone's work.
     */
    private const CASE_CHANGE_TYPES = [
        ReportActivityTypeEnum::STATUS_CHANGED,
        ReportActivityTypeEnum::ASSIGNED,
        ReportActivityTypeEnum::PRIORITY_CHANGED,
    ];

    public function mount(Report $report): void
    {
        $this->authorize('view', $report);

        $this->markReceivedOnFirstOpen($report);

        $this->report = $report;
        $this->syncFormState();
        $this->markCaseSeen();
    }

    /**
     * Polled while the page is visible: when anyone has added to the case log or
     * the messages since the page last showed them, reload and announce it.
     */
    public function checkForUpdates(): void
    {
        if ($this->latestActivityId() <= $this->seenActivityId && $this->latestMessageId() <= $this->seenMessageId) {
            $this->skipRender();

            return;
        }

        if ($this->leaveIfNoLongerVisible()) {
            return;
        }

        $previouslySeenId = $this->seenActivityId;
        $previouslySeenMessageId = $this->seenMessageId;
        $this->refreshReport();

        $newestByOthers = $this->activities
            ->filter(fn ($activity): bool => $activity->id > $previouslySeenId && $activity->user_id !== Auth::id())
            ->sortByDesc('id')
            ->first();

        if ($newestByOthers !== null) {
            $this->updateBannerActivityId = $newestByOthers->id;
            $this->updateBannerMessageId = null;
        }

        $newestMessageByOthers = $this->conversation
            ->filter(fn (ReportMessage $message): bool => $message->id > $previouslySeenMessageId && ($message->from_reporter || $message->user_id !== Auth::id()))
            ->last();

        if ($newestMessageByOthers !== null) {
            $this->updateBannerMessageId = $newestMessageByOthers->id;
        }
    }

    public function dismissUpdateBanner(): void
    {
        $this->updateBannerActivityId = null;
        $this->updateBannerMessageId = null;
    }

    /**
     * Stop an action taken on an out-of-date page: if the status, assignee or
     * priority changed since the page last showed them, reload the case and
     * tell the user what changed instead of acting.
     */
    private function caseChangedSinceViewed(): bool
    {
        if ($this->latestActivityId(self::CASE_CHANGE_TYPES) <= $this->seenChangeId) {
            return false;
        }

        $this->announceChangeAndReload();

        return true;
    }

    private function announceChangeAndReload(): void
    {
        if ($this->leaveIfNoLongerVisible()) {
            return;
        }

        $this->refreshReport();

        $latestChange = $this->activities->firstWhere('id', $this->seenChangeId);
        $this->updateBannerActivityId = $latestChange?->id;
        $this->updateBannerMessageId = null;

        Flux::toast(
            variant: 'warning',
            text: $latestChange
                ? __('This case was just updated by :name (:change). Check it and try again.', [
                    'name' => $this->actorName($latestChange),
                    'change' => trim($latestChange->type->label().' '.($this->activitySummaries[$latestChange->id] ?? '')),
                ])
                : __('This case was just updated. Check it and try again.'),
        );
    }

    /**
     * Send the user back to the list when the case is no longer theirs to see,
     * e.g. after it was reassigned outside their team.
     */
    private function leaveIfNoLongerVisible(): bool
    {
        if (Auth::user()->can('view', $this->report)) {
            return false;
        }

        Flux::toast(variant: 'warning', text: __('This case was reassigned and is no longer available to you.'));
        $this->redirectRoute('staff.reports.index', navigate: true);

        return true;
    }

    /**
     * @param  array<int, ReportActivityTypeEnum>|null  $types
     */
    private function latestActivityId(?array $types = null): int
    {
        return (int) $this->report->activities()
            ->reorder()
            ->when($types, fn ($query, array $types) => $query->whereIn('type', $types))
            ->max('id');
    }

    private function latestMessageId(): int
    {
        return (int) $this->report->messages()->reorder()->max('id');
    }

    private function actorName(ReportActivity $activity): string
    {
        if ($activity->is_automatic) {
            return __('the system');
        }

        return $activity->user?->full_name ?? __('a former staff member');
    }

    /**
     * The first time someone who can act on a new report opens it, move it to
     * Received so the reporter's tracking page shows that staff have it.
     */
    private function markReceivedOnFirstOpen(Report $report): void
    {
        if ($report->status !== ReportStatusEnum::SUBMITTED) {
            return;
        }

        if (! Auth::user()->can('changeStatus', [$report, ReportStatusEnum::RECEIVED])) {
            return;
        }

        $report->transitionTo(ReportStatusEnum::RECEIVED, Auth::user(), __('Marked as received when first opened.'));
    }

    /**
     * Move the case to another status, recording why. A reason is required to
     * resolve or close a case, so every finished case has a recorded outcome.
     */
    public function changeStatus(string $status): void
    {
        $target = ReportStatusEnum::tryFrom($status);

        abort_if($target === null, 422);

        if ($this->caseChangedSinceViewed()) {
            return;
        }

        // A repeated click queued behind the first one finds the case already moved.
        if ($this->report->status === $target) {
            return;
        }

        $this->authorize('changeStatus', [$this->report, $target]);

        $validated = $this->validate([
            'statusReason' => [Rule::requiredIf($this->finishesCase($target)), 'nullable', 'string', 'max:2000'],
        ], [
            'statusReason.required' => __('Explain the outcome before marking the case :status.', ['status' => strtolower($target->label())]),
        ]);

        try {
            $this->report->transitionTo($target, Auth::user(), $validated['statusReason'] ?: null);
        } catch (\InvalidArgumentException) {
            // Someone else moved the case between the check above and saving.
            $this->announceChangeAndReload();

            return;
        }

        $this->statusReason = '';
        $this->refreshReport();

        Flux::toast(variant: 'success', text: __('Status changed to :status.', ['status' => $target->label()]));
    }

    /**
     * Notifications for the new assignee and their supervisor are sent by the
     * CaseUpdated listener.
     */
    public function assign(): void
    {
        $this->authorize('assign', $this->report);

        if ($this->caseChangedSinceViewed()) {
            return;
        }

        $validated = $this->validate([
            'assigneeId' => [
                'nullable',
                Rule::in($this->assignableStaff->pluck('id')->map(fn (int $id): string => (string) $id)->all()),
            ],
        ], [
            'assigneeId.in' => __('Choose an active investigator or supervisor.'),
        ]);

        $assignee = filled($validated['assigneeId']) ? User::find($validated['assigneeId']) : null;
        $needsReason = $assignee !== null
            && $this->isSameDepartment($assignee)
            && $assignee->id !== $this->report->assigned_to;

        if ($needsReason) {
            $this->validate([
                'assignmentReason' => ['required', 'string', 'max:2000'],
            ], [
                'assignmentReason.required' => __('Explain why someone from the same department must handle this case.'),
            ]);
        }

        $this->report->assignTo($assignee, Auth::user(), $needsReason ? trim($this->assignmentReason) : null);

        $this->includeSameDepartment = false;
        $this->assignmentReason = '';
        unset($this->assignableStaff, $this->selectedAssignee, $this->hiddenSameDepartmentCount);
        $this->refreshReport();

        Flux::toast(
            variant: 'success',
            text: $assignee ? __('Case assigned to :name.', ['name' => $assignee->full_name]) : __('Case unassigned.'),
        );

        // A team supervisor who hands the case back to the unassigned pool no longer sees it.
        if (Auth::user()->cannot('view', $this->report)) {
            $this->redirectRoute('staff.reports.index', navigate: true);
        }
    }

    public function updatePriority(): void
    {
        $this->authorize('changePriority', $this->report);

        if ($this->caseChangedSinceViewed()) {
            return;
        }

        $validated = $this->validate([
            'priority' => ['required', Rule::in(array_map('strval', Report::PRIORITIES))],
        ]);

        $this->report->changePriority((int) $validated['priority'], Auth::user());
        $this->refreshReport();

        Flux::toast(variant: 'success', text: __('Priority updated.'));
    }

    /**
     * Save the priority as soon as a new one is chosen.
     */
    public function updatedPriority(): void
    {
        $this->updatePriority();
    }

    /**
     * The assigned investigator's first note on a received case starts the review.
     */
    #[Computed]
    public function firstNoteStartsReview(): bool
    {
        return $this->report->status === ReportStatusEnum::RECEIVED
            && $this->report->isAssignedTo(Auth::user())
            && Auth::user()->can('changeStatus', [$this->report, ReportStatusEnum::UNDER_REVIEW]);
    }

    #[Computed]
    public function statusChangedAt(): CarbonInterface
    {
        return $this->report->statusChangedAt();
    }

    /**
     * What the current status means for the person viewing the case.
     */
    #[Computed]
    public function statusGuidance(): string
    {
        if ($this->report->status !== ReportStatusEnum::RECEIVED) {
            return __($this->report->status->staffDescription());
        }

        if ($this->report->isAssignedTo(Auth::user())) {
            return __('Assigned to you and ready for review.');
        }

        if ($this->report->assignee === null) {
            return __('Opened by staff. Assign an investigator to begin the review.');
        }

        return __('Opened by staff. Waiting for :name to begin the review.', ['name' => $this->report->assignee->full_name]);
    }

    /**
     * Why some workflow steps are not offered to the current user, if any are hidden.
     */
    #[Computed]
    public function statusActionsHint(): ?string
    {
        $hiddenTransitions = array_filter(
            $this->report->status->allowedTransitions(),
            fn (ReportStatusEnum $target): bool => ! in_array($target, $this->availableTransitions, true),
        );

        if ($hiddenTransitions === []) {
            return null;
        }

        if (! $this->report->isAssignedTo(Auth::user())) {
            return __('Only the assigned investigator or their supervisor can change the status.');
        }

        return $this->report->status->isActive()
            ? __('Only a supervisor can close this case.')
            : __('Only a supervisor can reopen this case.');
    }

    /**
     * Whether a different assignee is selected than the one saved.
     */
    #[Computed]
    public function assignmentChanged(): bool
    {
        return (string) ($this->assigneeId ?? '') !== (string) ($this->report->assigned_to ?? '');
    }

    public function addNote(): void
    {
        $this->authorize('addNote', $this->report);

        $validated = $this->validate([
            'note' => ['required', 'string', 'max:5000'],
        ]);

        $movedToReview = $this->firstNoteStartsReview;

        $this->report->addNote($validated['note'], Auth::user());

        if ($movedToReview) {
            $this->report->transitionTo(ReportStatusEnum::UNDER_REVIEW, Auth::user(), __('Moved to under review when the first note was added.'));
        }

        $this->note = '';
        $this->refreshReport();

        Flux::toast(variant: 'success', text: $movedToReview ? __('Note added. The case is now under review.') : __('Note added.'));
    }

    /**
     * Write to the reporter, who reads it on the tracking page. This doesn't
     * change the case status.
     */
    public function sendMessage(SendReportMessage $sendMessage): void
    {
        if ($this->caseChangedSinceViewed()) {
            return;
        }

        $this->authorize('sendMessage', $this->report);

        $validated = $this->validate([
            'message' => ['required', 'string', 'max:'.ReportMessage::MAX_LENGTH],
        ], [
            'message.required' => __('Write a message before sending.'),
        ]);

        if ($sendMessage->fromStaff($this->report, Auth::user(), $validated['message']) === null) {
            // Someone finished the case between the check above and saving.
            $this->announceChangeAndReload();

            return;
        }

        $this->message = '';
        $this->refreshReport();

        Flux::toast(variant: 'success', text: __('Message sent. The reporter will see it when they next track their report.'));
    }

    /**
     * Statuses the current user may move this case to.
     *
     * @return array<int, ReportStatusEnum>
     */
    #[Computed]
    public function availableTransitions(): array
    {
        return array_values(array_filter(
            $this->report->status->allowedTransitions(),
            fn (ReportStatusEnum $target): bool => Auth::user()->can('changeStatus', [$this->report, $target]),
        ));
    }

    /**
     * Whether any status the user may choose needs a reason, so the
     * reason field is only labelled required when it can be.
     */
    #[Computed]
    public function statusReasonRequired(): bool
    {
        return collect($this->availableTransitions)->contains(fn (ReportStatusEnum $target): bool => $this->finishesCase($target));
    }

    /**
     * Resolving or closing a case finishes it and needs a recorded reason.
     */
    private function finishesCase(ReportStatusEnum $target): bool
    {
        return in_array($target, [ReportStatusEnum::RESOLVED, ReportStatusEnum::CLOSED], true);
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function assignableStaff(): Collection
    {
        return User::query()
            ->assignableToCases()
            ->tap(fn ($query) => $this->limitToOwnTeam($query))
            ->with(['roles', 'department'])
            ->when($this->report->department_id !== null && ! $this->includeSameDepartment, fn ($query) => $query->where(fn ($query) => $query
                ->outsideDepartment($this->report->department_id)
                // Keep the current assignee so an existing assignment still shows.
                ->when($this->report->assigned_to, fn ($query, int $assigneeId) => $query->orWhere('users.id', $assigneeId))))
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();
    }

    /**
     * How many case handlers from this case's department are left out of the list.
     */
    #[Computed]
    public function hiddenSameDepartmentCount(): int
    {
        if ($this->report->department_id === null || $this->includeSameDepartment) {
            return 0;
        }

        return User::query()
            ->assignableToCases()
            ->tap(fn ($query) => $this->limitToOwnTeam($query))
            ->where('department_id', $this->report->department_id)
            ->when($this->report->assigned_to, fn ($query, int $assigneeId) => $query->whereKeyNot($assigneeId))
            ->count();
    }

    /**
     * The person chosen in the assignment box. A current assignee who can no
     * longer be given cases, e.g. after deactivation, is still shown.
     */
    #[Computed]
    public function selectedAssignee(): ?User
    {
        if (blank($this->assigneeId)) {
            return null;
        }

        return $this->assignableStaff->firstWhere('id', (int) $this->assigneeId)
            ?? ((int) $this->assigneeId === $this->report->assigned_to ? $this->report->assignee : null);
    }

    /**
     * Whether the selected assignee works in this case's department and
     * was not already assigned, so a reason must be given.
     */
    #[Computed]
    public function selectedNeedsReason(): bool
    {
        $assignee = $this->assignableStaff->firstWhere('id', (int) $this->assigneeId);

        return $assignee !== null
            && $this->isSameDepartment($assignee)
            && $assignee->id !== $this->report->assigned_to;
    }

    public function updatedIncludeSameDepartment(): void
    {
        unset($this->assignableStaff, $this->selectedAssignee, $this->hiddenSameDepartmentCount);

        if (filled($this->assigneeId) && ! $this->assignableStaff->contains('id', (int) $this->assigneeId)) {
            $this->assigneeId = $this->report->assigned_to ? (string) $this->report->assigned_to : null;
            $this->assignmentReason = '';
        }
    }

    /**
     * Supervisors assign only within their own team (or to themselves).
     * Admins and superadmins may assign anyone. The current assignee is
     * always kept so an existing assignment still shows.
     */
    private function limitToOwnTeam($query): void
    {
        $user = Auth::user();

        if ($user->isAdmin()) {
            return;
        }

        $query->where(fn ($query) => $query
            ->where('users.id', $user->id)
            ->orWhere('supervisor_id', $user->id)
            ->when($this->report->assigned_to, fn ($query, int $assigneeId) => $query->orWhere('users.id', $assigneeId)));
    }

    private function isSameDepartment(User $staff): bool
    {
        return $this->report->department_id !== null
            && $staff->department_id === $this->report->department_id;
    }

    /**
     * Whether the report, its evidence and its activity log still match their seals.
     */
    #[Computed]
    public function integrity(): IntegrityCheckResult
    {
        return app(IntegrityChain::class)->verifyReport($this->report);
    }

    /**
     * The receipt code the reporter was given, so staff can compare it if the reporter quotes theirs.
     */
    #[Computed]
    public function receiptCode(): ?string
    {
        return app(IntegrityChain::class)->receiptFor($this->report)?->receiptCode();
    }

    /**
     * @return Collection<int, App\Models\ReportActivity>
     */
    #[Computed]
    public function activities(): Collection
    {
        return $this->report->activities()->with('user')->get();
    }

    /**
     * @return Collection<int, ReportMessage>
     */
    #[Computed]
    public function conversation(): Collection
    {
        return $this->report->messages()->with('user')->get();
    }

    /**
     * Human-readable summary for each log entry, keyed by activity id.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function activitySummaries(): array
    {
        $staffIds = $this->activities
            ->where('type', ReportActivityTypeEnum::ASSIGNED)
            ->pluck('to_value')
            ->filter()
            ->unique();

        $staffNames = User::whereIn('id', $staffIds)->get()
            ->mapWithKeys(fn (User $user) => [$user->id => $user->full_name]);

        return $this->activities->mapWithKeys(fn ($activity) => [
            $activity->id => match ($activity->type) {
                ReportActivityTypeEnum::STATUS_CHANGED => __(':from → :to', [
                    'from' => ReportStatusEnum::tryFrom((string) $activity->from_value)?->label() ?? '—',
                    'to' => ReportStatusEnum::tryFrom((string) $activity->to_value)?->label() ?? '—',
                ]),
                ReportActivityTypeEnum::ASSIGNED => $activity->to_value
                    ? __('Assigned to :name', ['name' => $staffNames[(int) $activity->to_value] ?? __('former staff member')])
                    : __('Unassigned'),
                ReportActivityTypeEnum::PRIORITY_CHANGED => __(':from → :to', [
                    'from' => Report::labelForPriority((int) $activity->from_value),
                    'to' => Report::labelForPriority((int) $activity->to_value),
                ]),
                ReportActivityTypeEnum::NOTE_ADDED => '',
            },
        ])->all();
    }

    private function refreshReport(): void
    {
        $this->report->refresh();
        $this->syncFormState();

        unset(
            $this->availableTransitions,
            $this->statusReasonRequired,
            $this->firstNoteStartsReview,
            $this->statusChangedAt,
            $this->statusGuidance,
            $this->statusActionsHint,
            $this->assignmentChanged,
            $this->selectedAssignee,
            $this->activities,
            $this->activitySummaries,
            $this->conversation,
            $this->updateBanner,
        );

        $this->markCaseSeen();
    }

    private function syncFormState(): void
    {
        $this->assigneeId = $this->report->assigned_to ? (string) $this->report->assigned_to : null;
        $this->priority = (string) $this->report->priority;
    }

    /**
     * Remember the newest log entries this page now shows, so later actions
     * and polls can tell whether the case changed in the meantime.
     */
    private function markCaseSeen(): void
    {
        $this->seenActivityId = $this->latestActivityId();
        $this->seenChangeId = $this->latestActivityId(self::CASE_CHANGE_TYPES);
        $this->seenMessageId = $this->latestMessageId();

        // Read here, so the next message from the reporter sends a new notice.
        Auth::user()->unreadNotifications()
            ->where('type', ReportMessageReceivedNotification::class)
            ->where('data', 'like', "%{$this->report->uuid}%")
            ->update(['read_at' => now()]);
    }

    /**
     * The change announced at the top of the page, if any.
     *
     * @return array{name: string, ago: string, change: string}|null
     */
    #[Computed]
    public function updateBanner(): ?array
    {
        $message = $this->updateBannerMessageId
            ? $this->conversation->firstWhere('id', $this->updateBannerMessageId)
            : null;

        if ($message !== null) {
            return [
                'name' => $message->from_reporter ? __('the reporter') : ($message->user?->full_name ?? __('a former staff member')),
                'ago' => $message->created_at->diffForHumans(),
                'change' => __('New message'),
            ];
        }

        $activity = $this->updateBannerActivityId
            ? $this->activities->firstWhere('id', $this->updateBannerActivityId)
            : null;

        if ($activity === null) {
            return null;
        }

        return [
            'name' => $this->actorName($activity),
            'ago' => $activity->created_at->diffForHumans(),
            'change' => trim($activity->type->label().' '.($this->activitySummaries[$activity->id] ?? '')),
        ];
    }
}; ?>

<div class="flex flex-col gap-6" wire:poll.20s.visible="checkForUpdates">
    @if ($this->updateBanner)
        <flux:callout icon="arrow-path" color="sky">
            <flux:callout.text>
                {{ __('Updated by :name :ago: :change', $this->updateBanner) }}
            </flux:callout.text>
            <x-slot name="controls">
                <flux:button icon="x-mark" variant="ghost" size="sm" wire:click="dismissUpdateBanner" :aria-label="__('Dismiss')" />
            </x-slot>
        </flux:callout>
    @endif

    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <flux:link :href="route('staff.reports.index')" wire:navigate class="text-sm">
                ← {{ __('Back to reports') }}
            </flux:link>
            <flux:heading size="xl" level="1" class="mt-2">{{ $report->subject }}</flux:heading>
            <div class="mt-2 flex flex-wrap items-center gap-2">
                <span class="font-mono text-sm text-zinc-500">{{ $report->reference }}</span>
                <flux:badge size="sm" :color="$report->status->color()">{{ $report->status->label() }}</flux:badge>
                <flux:badge size="sm" :color="$report->priorityColor()">{{ __(':priority priority', ['priority' => $report->priorityLabel()]) }}</flux:badge>
                <flux:badge size="sm">{{ $report->category->label() }}</flux:badge>
                @if ($report->needsReply())
                    <flux:badge size="sm" color="amber" icon="chat-bubble-left-right">{{ __('Reply needed') }}</flux:badge>
                @endif
                @if ($report->isStale())
                    <flux:badge size="sm" color="amber" icon="clock">
                        {{ __('No update in :days days', ['days' => (int) $this->statusChangedAt->diffInDays(now())]) }}
                    </flux:badge>
                @endif
            </div>
            <flux:text size="sm" class="mt-2">
                @if ($report->assignee)
                    {{ __('Assigned to') }} <x-staff.user-link :user="$report->assignee" />@if ($report->isAssignedTo(auth()->user())) {{ __('(me)') }}@endif
                @else
                    <span class="text-zinc-400">{{ __('Unassigned') }}</span>
                @endif
            </flux:text>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- ── Report content & activity ─────────────────────────────── --}}
        <div class="flex flex-col gap-6 lg:col-span-2">
            <flux:card>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <flux:heading size="lg">{{ __('Report details') }}</flux:heading>
                    @if ($this->integrity->passed())
                        <flux:tooltip :content="__('The report, its evidence and its activity log match their seals in the tamper-evident chain. Reporter receipt code: :code', ['code' => $this->receiptCode ?? '—'])">
                            <flux:badge size="sm" color="green" icon="check-badge" data-integrity="passed">{{ __('Sealed · unchanged') }}</flux:badge>
                        </flux:tooltip>
                    @else
                        <flux:badge size="sm" color="red" icon="exclamation-triangle" data-integrity="failed">{{ __('Seal check failed') }}</flux:badge>
                    @endif
                </div>

                @unless ($this->integrity->passed())
                    <flux:callout variant="danger" icon="exclamation-triangle" class="mt-4">
                        <flux:callout.heading>{{ __('This case does not match its seals') }}</flux:callout.heading>
                        <flux:callout.text>
                            <ul class="list-disc ps-4">
                                @foreach ($this->integrity->problems as $problem)
                                    <li>{{ $problem->message }}</li>
                                @endforeach
                            </ul>
                        </flux:callout.text>
                    </flux:callout>
                @endunless

                <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-zinc-500">{{ __('Received') }}</dt>
                        <dd>{{ $report->created_at->format('j M Y, H:i') }}</dd>
                    </div>
                    <div>
                        <dt class="text-zinc-500">{{ __('Incident date') }}</dt>
                        <dd>{{ $report->incident_date ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-zinc-500">{{ __('Department') }}</dt>
                        <dd>{{ $report->department?->name ?? __('Not specified') }}</dd>
                    </div>
                    <div>
                        <dt class="text-zinc-500">{{ __('Specific place') }}</dt>
                        <dd>{{ $report->incident_location ?: '—' }}</dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-zinc-500">{{ __('Person or office involved') }}</dt>
                        <dd>{{ $report->organisation_involved ?: '—' }}</dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-zinc-500">{{ __('Reporter contact (optional)') }}</dt>
                        <dd>{{ $report->contact_hint ?: __('None provided — reporter is fully anonymous.') }}</dd>
                    </div>
                </dl>

                <flux:separator class="my-4" />

                <div class="whitespace-pre-line text-sm leading-relaxed text-zinc-800 dark:text-zinc-200">{{ $report->body }}</div>
            </flux:card>

            <flux:card>
                <flux:heading size="lg">{{ __('Evidence') }}</flux:heading>
                <flux:text class="mt-1">{{ __('Files are stored encrypted. Photo metadata was removed on upload.') }}</flux:text>

                @if ($report->attachments->isEmpty())
                    <flux:text class="mt-4">{{ __('No files were attached.') }}</flux:text>
                @else
                    <ul class="mt-4 divide-y divide-zinc-200 dark:divide-zinc-700">
                        @foreach ($report->attachments as $attachment)
                            <li wire:key="attachment-{{ $attachment->id }}" class="flex flex-wrap items-center justify-between gap-3 py-3">
                                <div class="flex min-w-0 items-center gap-3">
                                    <flux:icon :name="$attachment->isImage() ? 'photo' : 'document-text'" class="size-5 shrink-0 text-zinc-400" />
                                    <div class="min-w-0">
                                        <p class="text-sm font-medium">{{ __('Evidence :number', ['number' => $loop->iteration]) }}</p>
                                        <p class="font-mono text-xs text-zinc-500" title="{{ __('SHA-256 fingerprint') }}">
                                            {{ strtoupper($attachment->extension()) }} · {{ $attachment->humanSize() }} · {{ substr($attachment->sha256, 0, 12) }}…
                                        </p>
                                        @if ($attachment->report_message_id)
                                            <p class="text-xs text-zinc-500">{{ __('Sent with a message on :date', ['date' => $attachment->created_at->format('j M Y')]) }}</p>
                                        @endif
                                    </div>
                                </div>
                                <flux:button
                                    size="sm"
                                    icon="arrow-down-tray"
                                    :href="route('staff.reports.attachments.show', [$report, $attachment])"
                                >
                                    {{ __('Download') }}
                                </flux:button>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </flux:card>

            {{-- Blue edge and an eye badge, so it is never mistaken for the internal case log below. --}}
            <flux:card id="messages" class="scroll-mt-6 border-l-4! border-l-brand-500!">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <flux:heading size="lg">{{ __('Messages with the reporter') }}</flux:heading>
                    <flux:badge size="sm" color="sky" icon="eye">{{ __('The reporter will see this') }}</flux:badge>
                </div>
                <flux:text class="mt-1">{{ __('The reporter reads messages with their tracking token. They are never told your name, and can\'t be alerted, so a reply may take time.') }}</flux:text>

                @if ($this->conversation->isEmpty())
                    <flux:text class="mt-4">{{ __('No messages yet.') }}</flux:text>
                @else
                    <ol class="mt-4 flex max-h-96 flex-col gap-4 overflow-y-auto pr-1" tabindex="0" aria-label="{{ __('Messages') }}" x-data x-init="$el.scrollTop = $el.scrollHeight">
                        @foreach ($this->conversation as $item)
                            <li wire:key="message-{{ $item->id }}" @class(['flex', 'justify-end' => ! $item->from_reporter])>
                                <div @class([
                                    'max-w-[85%] rounded-2xl px-4 py-3',
                                    'bg-zinc-100 dark:bg-zinc-700' => $item->from_reporter,
                                    'bg-brand-50 dark:bg-brand-950/50' => ! $item->from_reporter,
                                ])>
                                    <div class="text-xs font-semibold">
                                        @if ($item->from_reporter)
                                            {{ __('Reporter') }}
                                        @else
                                            <x-staff.user-link :user="$item->user" :fallback="__('Former staff member')" />
                                        @endif
                                    </div>
                                    <p class="mt-1 whitespace-pre-line break-words text-sm text-zinc-800 dark:text-zinc-100">{{ $item->body }}</p>
                                    @foreach ($report->attachments as $attachment)
                                        @if ($attachment->report_message_id === $item->id)
                                            <flux:link :href="route('staff.reports.attachments.show', [$report, $attachment])" class="mt-2 flex items-center gap-1 text-xs">
                                                <flux:icon.paper-clip variant="micro" class="size-4" />
                                                {{ __('Download evidence :number', ['number' => $loop->iteration]) }}
                                            </flux:link>
                                        @endif
                                    @endforeach
                                    <time class="mt-1 block text-xs text-zinc-500 dark:text-zinc-400" datetime="{{ $item->created_at->toIso8601String() }}">{{ $item->created_at->format('j M Y, H:i') }}</time>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @endif

                @can('sendMessage', $report)
                    <div class="mt-4 flex flex-col gap-3">
                        <flux:textarea
                            wire:model="message"
                            :label="__('Write to the reporter')"
                            :description="__('Never ask who they are. Don\'t include names, internal findings or anything you would keep in the case log.')"
                            rows="3"
                            maxlength="{{ App\Models\ReportMessage::MAX_LENGTH }}"
                            :placeholder="__('Ask for a detail, or tell them what happens next…')"
                        />
                        <div>
                            <flux:button
                                variant="primary"
                                size="sm"
                                icon="paper-airplane"
                                wire:click="sendMessage"
                                wire:confirm="{{ __('Send this to the reporter? They will be able to read it, and it can\'t be changed or deleted.') }}"
                            >{{ __('Send to reporter') }}</flux:button>
                        </div>
                    </div>
                @else
                    <flux:text class="mt-4">{{ __('This case is finished, so no more messages can be sent. Reopen the case to write to the reporter.') }}</flux:text>
                @endcan
            </flux:card>

            <flux:card>
                <flux:heading size="lg">{{ __('Case log') }}</flux:heading>
                <flux:text class="mt-1">{{ __('Internal only — never shown to the reporter.') }}</flux:text>

                @can('addNote', $report)
                    <form
                        wire:submit="addNote"
                        x-data
                        x-on:keydown.ctrl.enter.prevent="$wire.addNote()"
                        x-on:keydown.meta.enter.prevent="$wire.addNote()"
                        class="mt-4 flex flex-col gap-3"
                    >
                        <flux:textarea
                            wire:model="note"
                            :label="__('Add a note')"
                            :description="$this->firstNoteStartsReview ? __('Your first note will move this case to Under Review.') : null"
                            rows="3"
                            maxlength="5000"
                            :placeholder="__('Findings, interview summaries, next steps…')"
                        />
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <flux:button type="submit" variant="primary" size="sm">{{ __('Add note') }}</flux:button>
                            <flux:text size="sm">
                                {{ __('Ctrl+Enter to add') }} · <span x-text="($wire.note ?? '').length">0</span> / 5000
                            </flux:text>
                        </div>
                    </form>
                @endcan

                <ol class="mt-6 flex flex-col gap-4">
                    @forelse ($this->activities as $activity)
                        <li wire:key="activity-{{ $activity->id }}" class="flex gap-3">
                            <flux:icon :name="$activity->type->icon()" variant="mini" class="mt-0.5 shrink-0 text-zinc-400" />
                            <div class="min-w-0 flex-1">
                                <div class="text-sm">
                                    @if ($activity->is_automatic)
                                        <span class="font-medium">{{ __('System') }}</span>
                                    @else
                                        <x-staff.user-link :user="$activity->user" :fallback="__('Former staff member')" class="font-medium" />
                                    @endif
                                    <span class="text-zinc-500">· {{ $activity->type->label() }}</span>
                                    @if ($this->activitySummaries[$activity->id] ?? '')
                                        <span class="text-zinc-500">· {{ $this->activitySummaries[$activity->id] }}</span>
                                    @endif
                                </div>
                                @if ($activity->body)
                                    <p class="mt-1 whitespace-pre-line text-sm text-zinc-700 dark:text-zinc-300">{{ $activity->body }}</p>
                                @endif
                                <time class="text-xs text-zinc-500" datetime="{{ $activity->created_at->toIso8601String() }}">
                                    {{ $activity->created_at->format('j M Y, H:i') }}
                                </time>
                            </div>
                        </li>
                    @empty
                        <flux:text>{{ __('No activity yet.') }}</flux:text>
                    @endforelse
                </ol>
            </flux:card>
        </div>

        {{-- ── Case management sidebar ───────────────────────────────── --}}
        <div class="flex flex-col gap-6 lg:sticky lg:top-6 lg:max-h-[calc(100vh-3rem)] lg:self-start lg:overflow-y-auto">
            <flux:card>
                <flux:heading size="lg">{{ __('Status') }}</flux:heading>

                <div class="mt-3 flex flex-col gap-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <flux:badge size="sm" :color="$report->status->color()">{{ $report->status->label() }}</flux:badge>
                        <flux:text size="sm" title="{{ $this->statusChangedAt->format('j M Y, H:i') }}">
                            {{ __('Since :date (:ago)', ['date' => $this->statusChangedAt->format('j M Y'), 'ago' => $this->statusChangedAt->diffForHumans()]) }}
                        </flux:text>
                    </div>
                    <flux:text size="sm">{{ $this->statusGuidance }}</flux:text>
                </div>

                @if (count($this->availableTransitions) > 0)
                    <div class="mt-4 flex flex-col gap-3">
                        <flux:textarea
                            wire:model="statusReason"
                            :label="$this->statusReasonRequired ? __('Reason (required to resolve or close)') : __('Reason (optional, recorded in the case log)')"
                            rows="2"
                        />
                        <div class="flex flex-wrap gap-2" wire:loading.class="pointer-events-none opacity-60" wire:target="changeStatus">
                            @foreach ($this->availableTransitions as $transition)
                                <flux:button
                                    wire:key="transition-{{ $transition->value }}"
                                    wire:click="changeStatus('{{ $transition->value }}')"
                                    :wire:confirm="$transition === App\Enums\ReportStatusEnum::CLOSED ? __('Close this case? The reporter will see it as closed.') : null"
                                    size="sm"
                                    :variant="$transition === App\Enums\ReportStatusEnum::CLOSED ? 'danger' : 'primary'"
                                >
                                    @if ($report->status->isActive())
                                        {{ __('Move to :status', ['status' => $transition->label()]) }}
                                    @else
                                        {{ __('Reopen as :status', ['status' => $transition->label()]) }}
                                    @endif
                                </flux:button>
                            @endforeach
                        </div>
                        @if ($this->statusActionsHint)
                            <flux:text size="sm">{{ $this->statusActionsHint }}</flux:text>
                        @endif
                    </div>
                @else
                    <flux:text size="sm" class="mt-4">{{ $this->statusActionsHint ?? __('No status changes available to you.') }}</flux:text>
                @endif
            </flux:card>

            <flux:card>
                <flux:heading size="lg">{{ __('Assignment') }}</flux:heading>

                @can('assign', $report)
                    <form wire:submit="assign" class="mt-4 flex flex-col gap-3">
                        <x-staff.assignee-picker
                            :staff="$this->assignableStaff"
                            :selected="$this->selectedAssignee"
                            :report-department-id="$report->department_id"
                        />

                        @if ($report->department_id !== null && ($this->hiddenSameDepartmentCount > 0 || $includeSameDepartment))
                            <flux:checkbox
                                wire:model.live="includeSameDepartment"
                                :label="__('Show staff from :department', ['department' => $report->department?->name])"
                                :description="$includeSameDepartment
                                    ? __('Assigning one of them requires a reason, recorded in the case log.')
                                    : trans_choice(':count person is hidden because this case is about their department.|:count people are hidden because this case is about their department.', $this->hiddenSameDepartmentCount, ['count' => $this->hiddenSameDepartmentCount])"
                            />
                        @endif

                        @if ($this->selectedNeedsReason)
                            <flux:textarea
                                wire:model="assignmentReason"
                                :label="__('Reason for assigning someone from the same department')"
                                rows="3"
                                required
                            />
                        @endif
                        <div>
                            <flux:button type="submit" size="sm" :disabled="! $this->assignmentChanged">{{ __('Save assignment') }}</flux:button>
                        </div>
                    </form>
                @else
                    <flux:text class="mt-2"><x-staff.user-link :user="$report->assignee" :fallback="__('Unassigned')" />@if ($report->isAssignedTo(auth()->user())) {{ __('(me)') }}@endif</flux:text>
                @endcan
            </flux:card>

            <flux:card>
                <flux:heading size="lg">{{ __('Priority') }}</flux:heading>

                @can('changePriority', $report)
                    <div class="mt-4">
                        <flux:select wire:model.live="priority" :aria-label="__('Priority')">
                            @foreach (App\Models\Report::PRIORITIES as $priorityOption)
                                <flux:select.option wire:key="priority-{{ $priorityOption }}" :value="$priorityOption">
                                    {{ App\Models\Report::labelForPriority($priorityOption) }}
                                </flux:select.option>
                            @endforeach
                        </flux:select>
                    </div>
                @else
                    <flux:text class="mt-2">{{ $report->priorityLabel() }}</flux:text>
                @endcan
            </flux:card>
        </div>
    </div>
</div>
