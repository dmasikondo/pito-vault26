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

    /** Where "Back to reports" leads: the list as the user left it, filters included. */
    #[Locked]
    public string $backUrl = '';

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
        $this->backUrl = $this->listUrlFrom((string) request()->headers->get('referer'));
    }

    /**
     * The reports list address the user came from, so going back keeps their
     * filters. Any other address gives the plain list.
     */
    private function listUrlFrom(string $referer): string
    {
        $list = route('staff.reports.index');

        return $referer === $list || str_starts_with($referer, $list.'?') ? $referer : $list;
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

        if ($this->seenMessageId > $previouslySeenMessageId) {
            $this->dispatch('conversation-updated');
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
        $this->dispatch('conversation-updated');

        Flux::toast(variant: 'success', text: __('Message sent. The reporter will see it on their tracking page.'));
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
     * When the case last reached each status, for the status stepper.
     *
     * @return array<string, CarbonInterface>
     */
    #[Computed]
    public function statusTimeline(): array
    {
        return $this->report->statusTimeline();
    }

    /**
     * The case log grouped by the day each entry was made, newest day first.
     *
     * @return array<int, array{label: string, date: string, activities: Collection<int, ReportActivity>}>
     */
    #[Computed]
    public function caseLogDays(): array
    {
        return $this->activities
            ->groupBy(fn (ReportActivity $activity): string => $activity->created_at->toDateString())
            ->map(function (Collection $activities, string $date): array {
                $day = $activities->first()->created_at;

                return [
                    'label' => match (true) {
                        $day->isToday() => __('Today'),
                        $day->isYesterday() => __('Yesterday'),
                        default => $day->format('l j M Y'),
                    },
                    'date' => $date,
                    'activities' => $activities,
                ];
            })
            ->values()
            ->all();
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

<div
    class="flex flex-col gap-6"
    wire:poll.10s.visible="checkForUpdates"
    x-data="{
        tabs: ['overview', 'evidence', 'messages', 'log'],
        tab: 'overview',
        init() {
            this.fromHash();
        },
        fromHash() {
            const name = window.location.hash.slice(1);

            if (this.tabs.includes(name)) {
                this.show(name);
            }
        },
        show(name) {
            this.tab = name;
            history.replaceState(history.state, '', '#' + name);

            if (name === 'messages') {
                this.$nextTick(() => window.dispatchEvent(new CustomEvent('conversation-updated')));
            }
        },
        step(event, direction) {
            const next = this.tabs[(this.tabs.indexOf(this.tab) + direction + this.tabs.length) % this.tabs.length];

            this.show(next);
            this.$nextTick(() => document.getElementById('tab-' + next)?.focus());
        },
        focusEditor(name, id) {
            this.show(name);
            this.$nextTick(() => document.getElementById(id)?.focus());
        },
        typing(event) {
            const target = event.target;

            return target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName);
        },
        shortcut(event) {
            if (event.ctrlKey || event.metaKey || event.altKey || this.typing(event) || document.querySelector('dialog[open]')) {
                return;
            }

            if (['1', '2', '3', '4'].includes(event.key)) {
                event.preventDefault();
                this.show(this.tabs[Number(event.key) - 1]);
            } else if (event.key === 'm' && document.getElementById('staff-message')) {
                event.preventDefault();
                this.focusEditor('messages', 'staff-message');
            } else if (event.key === 'n' && document.getElementById('case-note')) {
                event.preventDefault();
                this.focusEditor('log', 'case-note');
            } else if (event.key === '?') {
                event.preventDefault();
                $flux.modal('case-shortcuts').show();
            } else if (event.key === 'Escape' && (document.activeElement === document.body || document.activeElement === null)) {
                event.preventDefault();
                Livewire.navigate(@js($backUrl ?: route('staff.reports.index')));
            }
        },
    }"
    x-on:hashchange.window="fromHash()"
    x-on:keydown.window="shortcut($event)"
>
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

    {{-- ── Header ───────────────────────────────────────────────────── --}}
    <header class="flex flex-col gap-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <flux:link :href="$backUrl ?: route('staff.reports.index')" wire:navigate class="text-sm" data-back-to-list>
                ← {{ __('Back to reports') }}
            </flux:link>

            <flux:modal.trigger name="case-shortcuts">
                <flux:button size="sm" variant="ghost" icon="command-line" class="hidden sm:inline-flex">
                    {{ __('Shortcuts') }}
                    <kbd class="ms-1 rounded border border-zinc-300 px-1 font-mono text-xs text-zinc-500 dark:border-zinc-600">?</kbd>
                </flux:button>
            </flux:modal.trigger>
        </div>

        <div class="min-w-0">
            <flux:heading size="xl" level="1">{{ $report->subject }}</flux:heading>
            <div class="mt-2 flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center gap-1" x-data="{ copied: false }">
                    <span class="font-mono text-sm text-zinc-500 dark:text-zinc-400">{{ $report->reference }}</span>
                    <button
                        type="button"
                        class="inline-flex items-center rounded p-0.5 text-zinc-400 hover:bg-zinc-100 hover:text-zinc-700 focus-visible:outline-2 focus-visible:outline-brand-600 dark:hover:bg-zinc-800 dark:hover:text-zinc-200"
                        x-on:click="navigator.clipboard.writeText(@js($report->reference)).then(() => { copied = true; setTimeout(() => copied = false, 2000) })"
                        x-bind:aria-label="copied ? @js(__('Reference copied')) : @js(__('Copy the case reference'))"
                        title="{{ __('Copy the case reference') }}"
                    >
                        <span x-show="! copied"><flux:icon.clipboard-document variant="micro" class="size-4" /></span>
                        <span x-show="copied" x-cloak class="text-green-600"><flux:icon.check variant="micro" class="size-4" /></span>
                    </button>
                    <span x-show="copied" class="text-xs text-green-700 dark:text-green-400" role="status">{{ __('Copied') }}</span>
                </span>

                <flux:badge size="sm" :color="$report->priorityColor()">{{ __(':priority priority', ['priority' => $report->priorityLabel()]) }}</flux:badge>

                @if ($this->integrity->passed())
                    <flux:tooltip :content="__('The report, its evidence and its activity log match their seals in the tamper-evident chain. Reporter receipt code: :code', ['code' => $this->receiptCode ?? '—'])">
                        <flux:badge size="sm" color="green" icon="check-badge" data-integrity="passed">{{ __('Sealed · unchanged') }}</flux:badge>
                    </flux:tooltip>
                @else
                    <flux:badge size="sm" color="red" icon="exclamation-triangle" data-integrity="failed">{{ __('Seal check failed') }}</flux:badge>
                @endif

                @if ($report->needsReply())
                    <flux:badge size="sm" color="amber" icon="chat-bubble-left-right">{{ __('Reply needed') }}</flux:badge>
                @endif
                @if ($report->isStale())
                    <flux:badge size="sm" color="amber" icon="clock">
                        {{ __('No update in :days days', ['days' => (int) $this->statusChangedAt->diffInDays(now())]) }}
                    </flux:badge>
                @endif
            </div>
        </div>

        <div class="rounded-xl border border-zinc-200 bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900">
            <x-staff.status-stepper :status="$report->status" :timeline="$this->statusTimeline" />
        </div>

        <a href="#case-properties" class="inline-flex items-center gap-1.5 self-start text-sm font-medium text-brand-700 hover:underline lg:hidden dark:text-brand-300">
            <flux:icon.adjustments-horizontal variant="micro" class="size-4" />
            {{ __('Status, next step and assignment') }}
            <flux:icon.arrow-down variant="micro" class="size-4" />
        </a>
    </header>

    @unless ($this->integrity->passed())
        <flux:callout variant="danger" icon="exclamation-triangle">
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

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- ── Case information, in tabs ─────────────────────────────── --}}
        <div class="flex min-w-0 flex-col gap-4 lg:col-span-2">
            <div role="tablist" aria-label="{{ __('Case information') }}" class="-mx-1 flex gap-1 overflow-x-auto border-b border-zinc-200 px-1 dark:border-zinc-700">
                @foreach ([
                    'overview' => ['label' => __('Overview'), 'count' => null, 'icon' => 'document-text'],
                    'evidence' => ['label' => __('Evidence'), 'count' => $report->attachments->count(), 'icon' => 'paper-clip'],
                    'messages' => ['label' => __('Messages'), 'count' => $this->conversation->count(), 'icon' => 'chat-bubble-left-right'],
                    'log' => ['label' => __('Case log'), 'count' => $this->activities->count(), 'icon' => 'clipboard-document-list'],
                ] as $name => $tabInfo)
                    <button
                        type="button"
                        role="tab"
                        wire:ignore.self
                        id="tab-{{ $name }}"
                        aria-controls="panel-{{ $name }}"
                        x-bind:aria-selected="(tab === '{{ $name }}').toString()"
                        x-bind:tabindex="tab === '{{ $name }}' ? 0 : -1"
                        x-on:click="show('{{ $name }}')"
                        x-on:keydown.arrow-right.prevent="step($event, 1)"
                        x-on:keydown.arrow-left.prevent="step($event, -1)"
                        x-bind:class="tab === '{{ $name }}'
                            ? 'border-brand-600 font-medium text-zinc-900 dark:border-brand-400 dark:text-white'
                            : 'border-transparent text-zinc-600 hover:border-zinc-300 hover:text-zinc-900 dark:text-zinc-400 dark:hover:border-zinc-600 dark:hover:text-white'"
                        class="-mb-px flex shrink-0 items-center gap-2 border-b-2 px-3 py-2 text-sm whitespace-nowrap transition focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand-600"
                    >
                        <flux:icon :name="$tabInfo['icon']" variant="micro" class="size-4" />
                        {{ $tabInfo['label'] }}
                        @if ($tabInfo['count'] !== null)
                            <span class="rounded-full bg-zinc-100 px-1.5 py-0.5 text-xs font-medium tabular-nums text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">{{ $tabInfo['count'] }}</span>
                        @endif
                        @if ($name === 'messages' && $report->needsReply())
                            <span class="size-2 rounded-full bg-amber-500" title="{{ __('Reply needed') }}"><span class="sr-only">{{ __('Reply needed') }}</span></span>
                        @endif
                    </button>
                @endforeach
            </div>

            {{-- Overview --}}
            <section id="panel-overview" role="tabpanel" wire:ignore.self aria-labelledby="tab-overview" x-show="tab === 'overview'" tabindex="0" class="focus-visible:outline-2 focus-visible:outline-brand-600">
                <flux:card>
                    <flux:heading size="lg">{{ __('Report details') }}</flux:heading>

                    <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
                        <div>
                            <dt class="text-zinc-500"><x-detail-label icon="inbox-arrow-down">{{ __('Received') }}</x-detail-label></dt>
                            <dd><x-timestamp :at="$report->created_at" /></dd>
                        </div>
                        <div>
                            <dt class="text-zinc-500"><x-detail-label icon="calendar-days">{{ __('Incident date') }}</x-detail-label></dt>
                            <dd>{{ $report->incident_date ?: '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-zinc-500"><x-detail-label icon="building-office-2">{{ __('Department') }}</x-detail-label></dt>
                            <dd>{{ $report->department?->name ?? __('Not specified') }}</dd>
                        </div>
                        <div>
                            <dt class="text-zinc-500"><x-detail-label icon="map-pin">{{ __('Specific place') }}</x-detail-label></dt>
                            <dd>{{ $report->incident_location ?: '—' }}</dd>
                        </div>
                        <div class="sm:col-span-2">
                            <dt class="text-zinc-500"><x-detail-label icon="user-circle">{{ __('Person or office involved') }}</x-detail-label></dt>
                            <dd>{{ $report->organisation_involved ?: '—' }}</dd>
                        </div>
                        <div class="sm:col-span-2">
                            <dt class="text-zinc-500"><x-detail-label :icon="$report->contact_hint ? 'chat-bubble-oval-left-ellipsis' : 'shield-check'">{{ __('Reporter contact (optional)') }}</x-detail-label></dt>
                            <dd>{{ $report->contact_hint ?: __('None provided — reporter is fully anonymous.') }}</dd>
                        </div>
                    </dl>

                    <flux:separator class="my-4" />

                    <x-staff.translatable-text :text="$report->body" class="mt-2 max-w-prose text-sm leading-relaxed text-zinc-800 dark:text-zinc-200">
                        <x-slot:heading>
                            <h3 class="text-xs font-semibold tracking-wider text-zinc-500 uppercase dark:text-zinc-400"><x-detail-label icon="document-text">{{ __('Full description') }}</x-detail-label></h3>
                        </x-slot:heading>
                    </x-staff.translatable-text>
                </flux:card>
            </section>

            {{-- Evidence --}}
            <section id="panel-evidence" role="tabpanel" wire:ignore.self aria-labelledby="tab-evidence" x-show="tab === 'evidence'" tabindex="0" class="focus-visible:outline-2 focus-visible:outline-brand-600">
                <flux:card>
                    <flux:heading size="lg">{{ __('Evidence') }}</flux:heading>
                    <flux:text class="mt-1">{{ __('Files are stored encrypted. Photo metadata was removed on upload.') }}</flux:text>

                    @if ($report->attachments->isEmpty())
                        <div class="mt-4 flex flex-col items-center gap-2 rounded-xl border border-dashed border-zinc-200 px-4 py-8 text-center dark:border-zinc-700">
                            <flux:icon.paper-clip class="size-7 text-zinc-300 dark:text-zinc-600" />
                            <p class="text-sm font-medium text-zinc-700 dark:text-zinc-300">{{ __('No files were attached.') }}</p>
                            <flux:text size="sm">{{ __('Files the reporter sends later with a message will appear here too.') }}</flux:text>
                        </div>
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
                                    <div class="flex gap-2">
                                        <x-staff.evidence-preview-button :report="$report" :attachment="$attachment" :number="$loop->iteration" />
                                        <flux:button
                                            size="sm"
                                            icon="arrow-down-tray"
                                            :href="route('staff.reports.attachments.show', [$report, $attachment])"
                                        >
                                            {{ __('Download') }}
                                        </flux:button>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </flux:card>
            </section>

            {{-- Messages: blue edge and an eye badge, so it is never mistaken for the internal case log. --}}
            <section id="panel-messages" role="tabpanel" wire:ignore.self aria-labelledby="tab-messages" x-show="tab === 'messages'" tabindex="0" class="focus-visible:outline-2 focus-visible:outline-brand-600">
                <flux:card class="border-l-4! border-l-brand-500!">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <flux:heading size="lg">{{ __('Messages with the reporter') }}</flux:heading>
                        <flux:badge size="sm" color="sky" icon="eye">{{ __('The reporter will see this') }}</flux:badge>
                    </div>
                    <flux:text class="mt-1">{{ __('The reporter reads messages with their tracking token. They are never told your name, and can\'t be alerted, so a reply may take time.') }}</flux:text>

                    @if ($this->conversation->isEmpty())
                        <div class="mt-4 flex flex-col items-center gap-2 rounded-xl border border-dashed border-zinc-200 px-4 py-8 text-center dark:border-zinc-700">
                            <flux:icon.chat-bubble-left-right class="size-7 text-zinc-300 dark:text-zinc-600" />
                            <p class="text-sm font-medium text-zinc-700 dark:text-zinc-300">{{ __('No messages yet.') }}</p>
                            <flux:text size="sm">{{ $report->isOpen() ? __('Ask the reporter for a detail, or tell them what happens next. They read it with their tracking token.') : __('No messages were exchanged on this case.') }}</flux:text>
                        </div>
                    @else
                        <ol class="mt-4 flex max-h-96 flex-col gap-4 overflow-y-auto pr-1" tabindex="0" aria-label="{{ __('Messages') }}" x-data x-init="$el.scrollTop = $el.scrollHeight" x-on:conversation-updated.window="$nextTick(() => $el.scrollTop = $el.scrollHeight)">
                            @foreach ($this->conversation as $item)
                                <li wire:key="message-{{ $item->id }}" @class(['flex', 'justify-end' => ! $item->from_reporter])>
                                    <div @class([
                                        'max-w-[85%] rounded-2xl px-4 py-3',
                                        'bg-zinc-100 dark:bg-zinc-700' => $item->from_reporter,
                                        'bg-brand-50 dark:bg-brand-950/50' => ! $item->from_reporter,
                                    ])>
                                        @if ($item->from_reporter)
                                            <x-staff.translatable-text :text="$item->body" class="mt-1 text-sm text-zinc-800 dark:text-zinc-100">
                                                <x-slot:heading>
                                                    <div class="text-xs font-semibold">{{ __('Reporter') }}</div>
                                                </x-slot:heading>
                                            </x-staff.translatable-text>
                                        @else
                                            <div class="text-xs font-semibold">
                                                <x-staff.user-link :user="$item->user" :fallback="__('Former staff member')" />
                                            </div>
                                            <x-formatted-text :text="$item->body" class="mt-1 text-sm text-zinc-800 dark:text-zinc-100" />
                                        @endif
                                        @foreach ($report->attachments as $attachment)
                                            @if ($attachment->report_message_id === $item->id)
                                                <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs">
                                                    <span class="flex items-center gap-1 font-medium">
                                                        <flux:icon.paper-clip variant="micro" class="size-4" />
                                                        {{ __('Evidence :number', ['number' => $loop->iteration]) }}
                                                    </span>
                                                    <x-staff.evidence-preview-button :report="$report" :attachment="$attachment" :number="$loop->iteration" link />
                                                    <flux:link :href="route('staff.reports.attachments.show', [$report, $attachment])">{{ __('Download') }}</flux:link>
                                                </div>
                                            @endif
                                        @endforeach
                                        <x-timestamp :at="$item->created_at" class="mt-1 block text-xs text-zinc-500 dark:text-zinc-400" />
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    @endif

                    @can('sendMessage', $report)
                        <div class="mt-4 flex flex-col gap-3">
                            <x-rich-text
                                id="staff-message"
                                wire:model="message"
                                :label="__('Write to the reporter')"
                                :description="__('Never ask who they are. Don\'t include names, internal findings or anything you would keep in the case log.')"
                                rows="3"
                                :maxlength="App\Models\ReportMessage::MAX_LENGTH"
                                :placeholder="__('Ask for a detail, or tell them what happens next…')"
                            />
                            <div>
                                <flux:modal.trigger name="confirm-send-message">
                                    <flux:button variant="primary" size="sm" icon="paper-airplane">{{ __('Send to reporter') }}</flux:button>
                                </flux:modal.trigger>
                            </div>
                        </div>

                        <flux:modal name="confirm-send-message" class="md:w-96">
                            <div class="space-y-6">
                                <div>
                                    <flux:heading size="lg">{{ __('Send this to the reporter?') }}</flux:heading>
                                    <flux:text class="mt-2">{{ __('They will be able to read it, and it can\'t be changed or deleted.') }}</flux:text>
                                </div>
                                <div class="flex justify-end gap-2">
                                    <flux:modal.close>
                                        <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                                    </flux:modal.close>
                                    <flux:button
                                        variant="primary"
                                        icon="paper-airplane"
                                        wire:click="sendMessage"
                                        x-on:click="$flux.modal('confirm-send-message').close()"
                                    >{{ __('Send') }}</flux:button>
                                </div>
                            </div>
                        </flux:modal>
                    @else
                        <flux:text class="mt-4">{{ __('This case is finished, so no more messages can be sent. Reopen the case to write to the reporter.') }}</flux:text>
                    @endcan
                </flux:card>
            </section>

            {{-- Case log: the internal audit trail --}}
            <section id="panel-log" role="tabpanel" wire:ignore.self aria-labelledby="tab-log" x-show="tab === 'log'" tabindex="0" class="focus-visible:outline-2 focus-visible:outline-brand-600" x-data="{ logFilter: 'all' }">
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
                            <x-rich-text
                                id="case-note"
                                wire:model="note"
                                :label="__('Add a note')"
                                :description="$this->firstNoteStartsReview ? __('Your first note will move this case to Under Review.') : null"
                                rows="3"
                                maxlength="5000"
                                :counter="false"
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

                    @if ($this->activities->isNotEmpty())
                        <div class="mt-6 flex flex-wrap items-center gap-1.5" role="group" aria-label="{{ __('Show entries of one kind') }}">
                            @foreach ([
                                'all' => __('All'),
                                App\Enums\ReportActivityTypeEnum::NOTE_ADDED->value => __('Notes'),
                                App\Enums\ReportActivityTypeEnum::STATUS_CHANGED->value => __('Status'),
                                App\Enums\ReportActivityTypeEnum::ASSIGNED->value => __('Assignment'),
                                App\Enums\ReportActivityTypeEnum::PRIORITY_CHANGED->value => __('Priority'),
                            ] as $filterValue => $filterLabel)
                                <button
                                    type="button"
                                    wire:ignore.self
                                    x-on:click="logFilter = '{{ $filterValue }}'"
                                    x-bind:aria-pressed="(logFilter === '{{ $filterValue }}').toString()"
                                    x-bind:class="logFilter === '{{ $filterValue }}'
                                        ? 'border-brand-600 bg-brand-50 text-brand-800 dark:border-brand-400 dark:bg-brand-950/40 dark:text-brand-200'
                                        : 'border-zinc-200 text-zinc-600 hover:border-zinc-300 dark:border-zinc-700 dark:text-zinc-300 dark:hover:border-zinc-500'"
                                    class="rounded-full border px-2.5 py-0.5 text-xs font-medium transition focus-visible:outline-2 focus-visible:outline-brand-600"
                                >{{ $filterLabel }}</button>
                            @endforeach
                        </div>
                    @endif

                    <div class="mt-4 flex flex-col gap-6">
                        @forelse ($this->caseLogDays as $day)
                            <section wire:key="log-day-{{ $day['date'] }}" aria-label="{{ $day['label'] }}" data-log-day="{{ $day['date'] }}">
                                <h3 class="mb-3 text-xs font-semibold tracking-wider text-zinc-500 uppercase dark:text-zinc-400">{{ $day['label'] }}</h3>
                                <ol class="relative flex flex-col gap-4 border-s border-zinc-200 ps-6 dark:border-zinc-700">
                                    @foreach ($day['activities'] as $activity)
                                        <li
                                            wire:key="activity-{{ $activity->id }}"
                                            wire:ignore.self
                                            class="relative"
                                            data-type="{{ $activity->type->value }}"
                                            x-show="logFilter === 'all' || logFilter === '{{ $activity->type->value }}'"
                                        >
                                            <span class="absolute -start-[2.15rem] top-0 flex size-6 items-center justify-center rounded-full bg-white ring-1 ring-zinc-200 dark:bg-zinc-900 dark:ring-zinc-700">
                                                <flux:icon :name="$activity->type->icon()" variant="micro" class="size-3.5 text-zinc-500" />
                                            </span>
                                            <div class="min-w-0">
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
                                                    <x-formatted-text :text="$activity->body" class="mt-1 text-sm text-zinc-700 dark:text-zinc-300" />
                                                @endif
                                                <x-timestamp :at="$activity->created_at" class="text-xs text-zinc-500" />
                                            </div>
                                        </li>
                                    @endforeach
                                </ol>
                            </section>
                        @empty
                            <div class="flex flex-col items-center gap-2 rounded-xl border border-dashed border-zinc-200 px-4 py-8 text-center dark:border-zinc-700">
                                <flux:icon.clipboard-document-list class="size-7 text-zinc-300 dark:text-zinc-600" />
                                <p class="text-sm font-medium text-zinc-700 dark:text-zinc-300">{{ __('No activity yet.') }}</p>
                                <flux:text size="sm">{{ __('Notes, status changes, assignments and priority changes will be listed here.') }}</flux:text>
                            </div>
                        @endforelse
                    </div>

                    <div @class([
                        'mt-6 flex items-center gap-2 rounded-lg px-3 py-2 text-xs',
                        'bg-green-50 text-green-800 dark:bg-green-950/30 dark:text-green-300' => $this->integrity->passed(),
                        'bg-red-50 text-red-800 dark:bg-red-950/30 dark:text-red-300' => ! $this->integrity->passed(),
                    ])>
                        <flux:icon :name="$this->integrity->passed() ? 'check-badge' : 'exclamation-triangle'" variant="micro" class="size-4 shrink-0" />
                        @if ($this->integrity->passed())
                            {{ __('Seals checked when this page loaded: every entry in this log, the report and its evidence match their seals.') }}
                        @else
                            {{ __('Seals checked when this page loaded: this case does not match its seals. See the warning at the top of the page.') }}
                        @endif
                    </div>
                </flux:card>
            </section>
        </div>

        {{-- ── Properties and the next step ─────────────────────────── --}}
        <aside id="case-properties" class="flex scroll-mt-6 flex-col gap-6 lg:sticky lg:top-6 lg:max-h-[calc(100vh-3rem)] lg:self-start lg:overflow-y-auto" aria-label="{{ __('Case properties and actions') }}">
            <flux:card class="p-0!">
                {{-- Next step --}}
                <div class="flex flex-col gap-3 p-4">
                    <h2 class="text-xs font-semibold tracking-wider text-zinc-500 uppercase dark:text-zinc-400">{{ __('Next step') }}</h2>

                    <div class="flex flex-col gap-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <flux:badge size="sm" :color="$report->status->color()">{{ $report->status->label() }}</flux:badge>
                            <flux:text size="sm" title="{{ $this->statusChangedAt->format('j M Y, H:i') }}">
                                {{ __('Since :date (:ago)', ['date' => $this->statusChangedAt->format('j M Y'), 'ago' => $this->statusChangedAt->diffForHumans()]) }}
                            </flux:text>
                        </div>
                        <flux:text size="sm">{{ $this->statusGuidance }}</flux:text>
                    </div>

                    @if (count($this->availableTransitions) > 0)
                        <flux:textarea
                            wire:model="statusReason"
                            :label="$this->statusReasonRequired ? __('Reason (required to resolve or close)') : __('Reason (optional, recorded in the case log)')"
                            rows="2"
                        />
                        <div class="flex flex-wrap gap-2" wire:loading.class="pointer-events-none opacity-60" wire:target="changeStatus">
                            @foreach ($this->availableTransitions as $transition)
                                @if ($transition === App\Enums\ReportStatusEnum::CLOSED)
                                    <flux:modal.trigger name="confirm-close-case" wire:key="transition-{{ $transition->value }}">
                                        <flux:button size="sm" variant="danger" icon="x-circle">{{ __('Close case') }}</flux:button>
                                    </flux:modal.trigger>
                                @else
                                    <flux:button
                                        wire:key="transition-{{ $transition->value }}"
                                        wire:click="changeStatus('{{ $transition->value }}')"
                                        size="sm"
                                        variant="primary"
                                    >
                                        @if ($report->status->isActive())
                                            {{ __('Move to :status', ['status' => $transition->label()]) }}
                                        @else
                                            {{ __('Reopen as :status', ['status' => $transition->label()]) }}
                                        @endif
                                    </flux:button>
                                @endif
                            @endforeach
                        </div>
                        @if ($this->statusActionsHint)
                            <flux:text size="sm">{{ $this->statusActionsHint }}</flux:text>
                        @endif

                        @if (in_array(App\Enums\ReportStatusEnum::CLOSED, $this->availableTransitions, strict: true))
                            <flux:modal name="confirm-close-case" class="md:w-96">
                                <div class="space-y-6">
                                    <div>
                                        <flux:heading size="lg">{{ __('Close this case?') }}</flux:heading>
                                        <flux:text class="mt-2">{{ __('Close this case? The reporter will see it as closed.') }}</flux:text>
                                        <flux:text class="mt-2">{{ __('The reason you gave above is recorded in the case log. A supervisor can reopen the case later.') }}</flux:text>
                                    </div>
                                    <div class="flex justify-end gap-2">
                                        <flux:modal.close>
                                            <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                                        </flux:modal.close>
                                        <flux:button
                                            variant="danger"
                                            icon="x-circle"
                                            wire:click="changeStatus('{{ App\Enums\ReportStatusEnum::CLOSED->value }}')"
                                            x-on:click="$flux.modal('confirm-close-case').close()"
                                        >{{ __('Close case') }}</flux:button>
                                    </div>
                                </div>
                            </flux:modal>
                        @endif
                    @else
                        <flux:text size="sm">{{ $this->statusActionsHint ?? __('No status changes available to you.') }}</flux:text>
                    @endif
                </div>

                <flux:separator />

                {{-- Properties --}}
                <dl class="flex flex-col divide-y divide-zinc-100 text-sm dark:divide-zinc-800">
                    <div class="flex flex-col gap-2 px-4 py-3">
                        <dt class="text-xs font-semibold tracking-wider text-zinc-500 uppercase dark:text-zinc-400"><x-detail-label icon="user">{{ __('Assignment') }}</x-detail-label></dt>
                        <dd>
                            @can('assign', $report)
                                <form wire:submit="assign" class="flex flex-col gap-3">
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
                                <x-staff.user-link :user="$report->assignee" :fallback="__('Unassigned')" />@if ($report->isAssignedTo(auth()->user())) {{ __('(me)') }}@endif
                            @endcan
                        </dd>
                    </div>

                    <div class="flex items-center justify-between gap-3 px-4 py-2.5">
                        <dt class="text-zinc-500 dark:text-zinc-400"><x-detail-label icon="chart-bar">{{ __('Priority') }}</x-detail-label></dt>
                        <dd class="min-w-0">
                            @can('changePriority', $report)
                                <flux:select size="sm" wire:model.live="priority" :aria-label="__('Priority')" class="min-w-32">
                                    @foreach (App\Models\Report::PRIORITIES as $priorityOption)
                                        <flux:select.option wire:key="priority-{{ $priorityOption }}" :value="$priorityOption">
                                            {{ App\Models\Report::labelForPriority($priorityOption) }}
                                        </flux:select.option>
                                    @endforeach
                                </flux:select>
                            @else
                                <flux:badge size="sm" :color="$report->priorityColor()">{{ $report->priorityLabel() }}</flux:badge>
                            @endcan
                        </dd>
                    </div>

                    <div class="flex items-center justify-between gap-3 px-4 py-2.5">
                        <dt class="text-zinc-500 dark:text-zinc-400"><x-detail-label :icon="$report->category->icon()">{{ __('Category') }}</x-detail-label></dt>
                        <dd class="text-end">{{ $report->category->label() }}</dd>
                    </div>

                    <div class="flex items-center justify-between gap-3 px-4 py-2.5">
                        <dt class="text-zinc-500 dark:text-zinc-400"><x-detail-label icon="building-office-2">{{ __('Department') }}</x-detail-label></dt>
                        <dd class="text-end">{{ $report->department?->name ?? __('Not specified') }}</dd>
                    </div>

                    <div class="flex items-center justify-between gap-3 px-4 py-2.5">
                        <dt class="text-zinc-500 dark:text-zinc-400"><x-detail-label icon="inbox-arrow-down">{{ __('Received') }}</x-detail-label></dt>
                        <dd class="text-end">
                            <time datetime="{{ $report->created_at->toIso8601String() }}" title="{{ $report->created_at->format('j M Y, H:i') }}">{{ $report->created_at->diffForHumans() }}</time>
                        </dd>
                    </div>

                    <div class="flex items-center justify-between gap-3 px-4 py-2.5">
                        <dt class="text-zinc-500 dark:text-zinc-400"><x-detail-label icon="clock">{{ __('In status') }}</x-detail-label></dt>
                        <dd class="text-end"><x-staff.status-age :report="$report" /></dd>
                    </div>

                    <div class="flex items-center justify-between gap-3 px-4 py-2.5">
                        <dt class="text-zinc-500 dark:text-zinc-400"><x-detail-label icon="finger-print">{{ __('Seal') }}</x-detail-label></dt>
                        <dd class="text-end">
                            @if ($this->integrity->passed())
                                <span class="inline-flex items-center gap-1 text-green-700 dark:text-green-400" title="{{ __('Reporter receipt code: :code', ['code' => $this->receiptCode ?? '—']) }}">
                                    <flux:icon.check-badge variant="micro" class="size-4" /> {{ __('Unchanged') }}
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1 text-red-700 dark:text-red-400">
                                    <flux:icon.exclamation-triangle variant="micro" class="size-4" /> {{ __('Check failed') }}
                                </span>
                            @endif
                        </dd>
                    </div>
                </dl>
            </flux:card>
        </aside>
    </div>

    <flux:modal name="case-shortcuts" class="md:w-96">
        <div class="flex flex-col gap-4">
            <flux:heading size="lg">{{ __('Keyboard shortcuts') }}</flux:heading>
            <dl class="grid grid-cols-[auto_1fr] items-center gap-x-4 gap-y-2 text-sm">
                @foreach ([
                    ['1 – 4', __('Overview, Evidence, Messages, Case log')],
                    ['m', __('Write to the reporter')],
                    ['n', __('Add a note to the case log')],
                    ['Esc', __('Back to the reports list')],
                    ['?', __('Show these shortcuts')],
                ] as [$key, $description])
                    <dt><kbd class="rounded border border-zinc-300 px-1.5 py-0.5 font-mono text-xs dark:border-zinc-600">{{ $key }}</kbd></dt>
                    <dd class="text-zinc-600 dark:text-zinc-300">{{ $description }}</dd>
                @endforeach
            </dl>
        </div>
    </flux:modal>

    {{-- One preview for every evidence file. Kept out of Livewire's updates so a poll can't close it. --}}
    <div wire:ignore>
        <x-report.file-preview-dialog :note="__('Decrypted in your browser only. Nothing is saved to this device.')" />
    </div>
</div>
