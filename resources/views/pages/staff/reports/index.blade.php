<?php

use App\Enums\CaseScopeEnum;
use App\Enums\ReportCategoryEnum;
use App\Enums\ReportStatusEnum;
use App\Models\Department;
use App\Models\Report;
use App\Models\ReportActivity;
use App\Models\ReportMessage;
use App\Models\User;
use App\Enums\RoleEnum;
use App\Support\Metrics\Period;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Reports')] class extends Component {
    use WithPagination;

    #[Url]
    public string $search = '';

    /** Empty (any status), open, finished, stale, reply, or a ReportStatusEnum value. */
    #[Url]
    public string $status = '';

    #[Url]
    public string $category = '';

    #[Url]
    public string $priority = '';

    #[Url]
    public string $department = '';

    /** all | mine (supervisors and admins) | unassigned (admins only) */
    #[Url]
    public string $assignment = 'all';

    /** A supervisor's uuid: their own cases and their team's (admins only). */
    #[Url]
    public string $team = '';

    /** Received between these dates (Y-m-d), e.g. from a metrics chart link. */
    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    /** priority (default) | newest | oldest | waiting (longest in its status first) */
    #[Url]
    public string $sort = 'priority';

    /** How many cases each status group shows, keyed by status, when more than the first few were asked for. */
    #[Locked]
    public array $groupLimits = [];

    /** The newest case log entry and message when the list was opened, to mark cases with new activity. */
    #[Locked]
    public int $seenActivityId = 0;

    #[Locked]
    public int $seenMessageId = 0;

    /** Cases each status group shows before "Show more". */
    private const GROUP_SIZE = 10;

    public function mount(): void
    {
        $this->authorize('viewAny', Report::class);

        $this->seenActivityId = (int) ReportActivity::max('id');
        $this->seenMessageId = (int) ReportMessage::max('id');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status', 'category', 'priority', 'department', 'assignment', 'team', 'from', 'to', 'sort'], strict: true)) {
            $this->resetPage();
            $this->groupLimits = [];
        }
    }

    /**
     * Whether the list is grouped by status: always, unless one status is chosen.
     */
    #[Computed]
    public function grouped(): bool
    {
        return ReportStatusEnum::tryFrom($this->status) === null;
    }

    /**
     * The flat, paged list shown when one status is chosen.
     */
    #[Computed]
    public function reports(): LengthAwarePaginator
    {
        return $this->listQuery($this->filteredQuery())->paginate(15);
    }

    /**
     * Status groups in workflow order, each with its count and first cases.
     * Finished groups start folded.
     *
     * @return array<int, array{status: ReportStatusEnum, count: int, reports: Collection<int, Report>, open: bool}>
     */
    #[Computed]
    public function groups(): array
    {
        $counts = $this->filteredQuery()
            ->toBase()
            ->reorder()
            ->selectRaw('reports.status as status, count(*) as aggregate')
            ->groupBy('reports.status')
            ->pluck('aggregate', 'status');

        $groups = [];

        foreach (ReportStatusEnum::cases() as $status) {
            $count = (int) ($counts[$status->value] ?? 0);

            if ($count === 0) {
                continue;
            }

            $groups[] = [
                'status' => $status,
                'count' => $count,
                'reports' => $this->listQuery($this->filteredQuery()->where('reports.status', $status->value))
                    ->limit((int) ($this->groupLimits[$status->value] ?? self::GROUP_SIZE))
                    ->get(),
                'open' => $status->isActive(),
            ];
        }

        return $groups;
    }

    #[Computed]
    public function total(): int
    {
        return $this->grouped
            ? array_sum(array_column($this->groups, 'count'))
            : $this->reports->total();
    }

    /**
     * Show the next cases in one status group.
     */
    public function showMore(string $status): void
    {
        if (ReportStatusEnum::tryFrom($status) !== null) {
            $this->groupLimits[$status] = ($this->groupLimits[$status] ?? self::GROUP_SIZE) + 25;
        }
    }

    /**
     * Whether a case has a case log entry or message newer than when the list was opened.
     */
    public function hasNewActivity(Report $report): bool
    {
        return (int) $report->getAttribute('latest_activity_id') > $this->seenActivityId
            || (int) $report->getAttribute('latest_message_id') > $this->seenMessageId;
    }

    /**
     * A removable chip for each active filter the view tabs don't already show.
     *
     * @return array<int, array{key: string, label: string}>
     */
    #[Computed]
    public function filterChips(): array
    {
        $chips = [];
        $search = trim($this->search);

        if ($search !== '') {
            $chips[] = ['key' => 'search', 'label' => __('Search: :text', ['text' => strtoupper($search)])];
        }

        if ($this->selectedScope() === null) {
            $statusLabel = match ($this->status) {
                '' => null,
                'open' => __('Open cases'),
                'finished' => __('Resolved or closed'),
                'stale' => __('Stale'),
                'reply' => __('Reply needed'),
                default => ReportStatusEnum::tryFrom($this->status)?->label(),
            };

            if ($statusLabel !== null) {
                $chips[] = ['key' => 'status', 'label' => __('Status: :status', ['status' => $statusLabel])];
            }

            if (in_array((int) $this->priority, Report::PRIORITIES, strict: true)) {
                $chips[] = ['key' => 'priority', 'label' => __(':priority priority', ['priority' => Report::labelForPriority((int) $this->priority)])];
            }
        }

        if ($category = ReportCategoryEnum::tryFrom($this->category)) {
            $chips[] = ['key' => 'category', 'label' => $category->label()];
        }

        if (ctype_digit($this->department) && ($department = $this->departments->firstWhere('id', (int) $this->department))) {
            $chips[] = ['key' => 'department', 'label' => $department->name];
        }

        if (Auth::user()->isSupervisor() && $this->assignment === 'mine') {
            $chips[] = ['key' => 'assignment', 'label' => __('Assigned to me')];
        } elseif (Auth::user()->isAdmin() && $this->assignment === 'unassigned') {
            $chips[] = ['key' => 'assignment', 'label' => __('Unassigned')];
        }

        if ($this->teamSupervisor) {
            $chips[] = ['key' => 'team', 'label' => __('Team: :name', ['name' => $this->teamSupervisor->full_name])];
        }

        return $chips;
    }

    /**
     * Remove one filter, keeping the others.
     */
    public function clearFilter(string $filter): void
    {
        if (in_array($filter, ['search', 'status', 'category', 'priority', 'department', 'assignment', 'team'], strict: true)) {
            $this->reset($filter);
            $this->resetPage();
            $this->groupLimits = [];
        }
    }

    /**
     * Count tiles for the headline views. Counts follow the search, category,
     * department and assignment filters, so they always match the list a
     * tile opens.
     *
     * @return array<int, array{key: string, label: string, count: int, href: string, action: string, selected: bool, alertColor: ?string}>
     */
    #[Computed]
    public function caseTiles(): array
    {
        $otherFilters = array_filter([
            'search' => $this->search,
            'category' => $this->category,
            'department' => $this->department,
            'assignment' => $this->assignment === 'all' ? '' : $this->assignment,
            'team' => $this->teamSupervisor ? $this->team : '',
            'from' => $this->receivedBetween ? $this->from : '',
            'to' => $this->receivedBetween ? $this->to : '',
        ]);

        return array_map(fn (CaseScopeEnum $scope): array => [
            'key' => $scope->value,
            'label' => $scope->label(),
            'count' => $scope->apply($this->narrowedQuery())->count(),
            'href' => route('staff.reports.index', [...$otherFilters, ...array_filter($this->filtersFor($scope))]),
            'action' => "showScope('{$scope->value}')",
            'selected' => $this->selectedScope() === $scope,
            'alertColor' => $scope->alertColor(),
        ], CaseScopeEnum::cases());
    }

    public function showScope(string $scope): void
    {
        $selected = CaseScopeEnum::tryFrom($scope) ?? CaseScopeEnum::ALL;

        ['status' => $this->status, 'priority' => $this->priority] = $this->filtersFor($selected);
        $this->resetPage();
        $this->groupLimits = [];
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status', 'category', 'priority', 'department', 'assignment', 'team', 'from', 'to');
        $this->resetPage();
        $this->groupLimits = [];
    }

    public function clearReceivedBetween(): void
    {
        $this->reset('from', 'to');
        $this->resetPage();
    }

    /**
     * The "received between" range, when both dates are set and readable.
     */
    #[Computed]
    public function receivedBetween(): ?Period
    {
        return Period::fromDates($this->from, $this->to);
    }

    #[Computed]
    public function hasFilters(): bool
    {
        return $this->search !== '' || $this->status !== '' || $this->category !== ''
            || $this->priority !== '' || $this->department !== '' || $this->assignment !== 'all'
            || $this->teamSupervisor !== null || $this->receivedBetween !== null;
    }

    #[Computed]
    public function emptyMessage(): string
    {
        $scope = $this->selectedScope();

        return $scope !== null && ! $this->hasOtherFilters()
            ? $scope->emptyMessage()
            : __('No reports match these filters.');
    }

    /**
     * The status and priority filters that make up each headline view.
     *
     * @return array{status: string, priority: string}
     */
    private function filtersFor(CaseScopeEnum $scope): array
    {
        return match ($scope) {
            CaseScopeEnum::OPEN => ['status' => 'open', 'priority' => ''],
            CaseScopeEnum::REPLY_NEEDED => ['status' => 'reply', 'priority' => ''],
            CaseScopeEnum::HIGH_PRIORITY => ['status' => 'open', 'priority' => '3'],
            CaseScopeEnum::STALE => ['status' => 'stale', 'priority' => ''],
            CaseScopeEnum::FINISHED => ['status' => 'finished', 'priority' => ''],
            CaseScopeEnum::ALL => ['status' => '', 'priority' => ''],
        };
    }

    /**
     * The headline view the current status and priority filters match, if any.
     */
    private function selectedScope(): ?CaseScopeEnum
    {
        foreach (CaseScopeEnum::cases() as $scope) {
            if ($this->filtersFor($scope) === ['status' => $this->status, 'priority' => $this->priority]) {
                return $scope;
            }
        }

        return null;
    }

    private function hasOtherFilters(): bool
    {
        return $this->search !== '' || $this->category !== '' || $this->department !== '' || $this->assignment !== 'all'
            || $this->teamSupervisor !== null || $this->receivedBetween !== null;
    }

    /**
     * Visible cases narrowed by every filter except status and priority,
     * which the headline views set.
     */
    private function narrowedQuery(): Builder
    {
        $user = Auth::user();
        $search = trim($this->search);

        return Report::query()
            ->visibleTo($user)
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('reference', strtoupper($search))
                ->orWhere('tracking_token', strtoupper($search))))
            ->when(ReportCategoryEnum::tryFrom($this->category), fn ($query, $category) => $query->forCategory($category))
            ->when(ctype_digit($this->department), fn ($query) => $query->where('department_id', (int) $this->department))
            ->when($user->isSupervisor() && $this->assignment === 'mine', fn ($query) => $query->where('assigned_to', $user->id))
            ->when($user->isAdmin() && $this->assignment === 'unassigned', fn ($query) => $query->unassigned())
            ->when($this->teamSupervisor, fn ($query, User $supervisor) => $query->assignedToTeam($supervisor))
            ->when($this->receivedBetween, fn ($query, Period $range) => $query->whereBetween('reports.created_at', [$range->from, $range->to]));
    }

    /**
     * Visible cases narrowed by every filter, status and priority included.
     */
    private function filteredQuery(): Builder
    {
        return $this->narrowedQuery()
            ->when($this->status === 'open', fn ($query) => $query->open())
            ->when($this->status === 'finished', fn ($query) => $query->closed())
            ->when($this->status === 'stale', fn ($query) => $query->stale())
            ->when($this->status === 'reply', fn ($query) => $query->replyNeeded())
            ->when(ReportStatusEnum::tryFrom($this->status), fn ($query, $status) => $query->where('reports.status', $status->value))
            ->when(in_array((int) $this->priority, Report::PRIORITIES, strict: true), fn ($query) => $query->where('priority', (int) $this->priority));
    }

    /**
     * Add what each row shows, and the chosen order.
     */
    private function listQuery(Builder $query): Builder
    {
        $query = $query
            ->withStatusChangedAt()
            ->withReplyNeeded()
            ->addSelect([
                'latest_activity_id' => ReportActivity::query()->selectRaw('max(id)')->whereColumn('report_id', 'reports.id'),
                'latest_message_id' => ReportMessage::query()->selectRaw('max(id)')->whereColumn('report_id', 'reports.id'),
            ])
            ->with(['assignee', 'department']);

        return match ($this->sort) {
            'newest' => $query->latest('reports.created_at')->latest('reports.id'),
            'oldest' => $query->oldest('reports.created_at')->oldest('reports.id'),
            'waiting' => $query->orderBy('status_changed_at')->oldest('reports.id'),
            default => $query->orderByDesc('priority')->latest('reports.created_at')->latest('reports.id'),
        };
    }

    /**
     * The supervisor whose team the list is narrowed to. Only administrators
     * filter by team; for anyone else the filter is ignored.
     */
    #[Computed]
    public function teamSupervisor(): ?User
    {
        if ($this->team === '' || ! Auth::user()->isAdmin()) {
            return null;
        }

        return $this->supervisors->firstWhere('uuid', $this->team);
    }

    /**
     * Supervisors offered in the Team filter, for administrators.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function supervisors(): Collection
    {
        if (! Auth::user()->isAdmin()) {
            return new Collection;
        }

        return User::query()
            ->withRole(RoleEnum::SUPERVISOR)
            ->orderByDesc('is_active')
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get(['id', 'uuid', 'first_name', 'last_name', 'is_active']);
    }

    /**
     * @return Collection<int, Department>
     */
    #[Computed]
    public function departments(): Collection
    {
        return Department::ordered()->get(['id', 'name']);
    }
}; ?>

<div
    class="flex flex-col gap-5"
    wire:poll.30s.visible
    x-data="{
        typing(event) {
            const target = event.target;

            return target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName);
        },
        rows() {
            return [...this.$root.querySelectorAll('[data-case-row]')].filter((row) => row.offsetParent !== null);
        },
        move(step) {
            const rows = this.rows();

            if (rows.length === 0) {
                return;
            }

            const current = rows.indexOf(document.activeElement);
            const next = current === -1 ? (step > 0 ? 0 : rows.length - 1) : Math.min(Math.max(current + step, 0), rows.length - 1);

            rows[next].focus();
            rows[next].scrollIntoView({ block: 'nearest' });
        },
        shortcut(event) {
            if (event.ctrlKey || event.metaKey || event.altKey || this.typing(event) || document.querySelector('dialog[open]')) {
                return;
            }

            if (event.key === '/') {
                event.preventDefault();
                this.$root.querySelector('[data-report-search] input')?.focus();
            } else if (event.key === 'j' || event.key === 'ArrowDown' && document.activeElement?.matches('[data-case-row]')) {
                event.preventDefault();
                this.move(1);
            } else if (event.key === 'k' || event.key === 'ArrowUp' && document.activeElement?.matches('[data-case-row]')) {
                event.preventDefault();
                this.move(-1);
            } else if (event.key === '?') {
                event.preventDefault();
                $flux.modal('report-shortcuts').show();
            }
        },
    }"
    x-on:keydown.window="shortcut($event)"
>
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <flux:heading size="xl" level="1">
                {{ auth()->user()->isAdmin() ? __('All reports') : (auth()->user()->isTeamSupervisor() ? __('Team cases') : __('My cases')) }}
            </flux:heading>
            <flux:text class="mt-1">
                @if (auth()->user()->isAdmin())
                    {{ __('Every report submitted to the platform. Assign cases to investigators from the report page.') }}
                @elseif (auth()->user()->isTeamSupervisor())
                    {{ __('Reports assigned to you or to investigators in your team.') }}
                @else
                    {{ __('Reports assigned to you for investigation.') }}
                @endif
            </flux:text>
        </div>

        <flux:modal.trigger name="report-shortcuts">
            <flux:button size="sm" variant="ghost" icon="command-line" class="hidden sm:inline-flex">
                {{ __('Shortcuts') }}
                <kbd class="ms-1 rounded border border-zinc-300 px-1 font-mono text-xs text-zinc-500 dark:border-zinc-600">?</kbd>
            </flux:button>
        </flux:modal.trigger>
    </div>

    <x-staff.case-filter-tiles :tiles="$this->caseTiles" :label="__('Case views')" variant="tabs" />

    {{-- ── Search, filters and sort ─────────────────────────────────── --}}
    <div class="flex flex-wrap items-center gap-2">
        <div class="w-full sm:w-72" data-report-search>
            <flux:input
                size="sm"
                wire:model.live.debounce.400ms="search"
                icon="magnifying-glass"
                kbd="/"
                :placeholder="__('Case reference or tracking token')"
                :aria-label="__('Search by case reference or tracking token')"
            />
        </div>

        <flux:dropdown position="bottom" align="start">
            <flux:button size="sm" icon="funnel" icon:trailing="chevron-down">{{ __('Filter') }}</flux:button>

            <flux:menu>
                <flux:menu.submenu :heading="__('Status')" icon="signal">
                    <flux:menu.radio.group wire:model.live="status">
                        <flux:menu.radio value="">{{ __('Any status') }}</flux:menu.radio>
                        <flux:menu.radio value="open">{{ __('Open cases') }}</flux:menu.radio>
                        <flux:menu.radio value="finished">{{ __('Resolved or closed') }}</flux:menu.radio>
                        <flux:menu.radio value="stale">{{ __('Stale (no update in :days days)', ['days' => (int) config('pitovault.stale_case_days')]) }}</flux:menu.radio>
                        <flux:menu.radio value="reply">{{ __('Reply needed') }}</flux:menu.radio>
                        <flux:menu.separator />
                        @foreach (App\Enums\ReportStatusEnum::cases() as $statusOption)
                            <flux:menu.radio wire:key="status-{{ $statusOption->value }}" :value="$statusOption->value">{{ $statusOption->label() }}</flux:menu.radio>
                        @endforeach
                    </flux:menu.radio.group>
                </flux:menu.submenu>

                <flux:menu.submenu :heading="__('Priority')" icon="chart-bar">
                    <flux:menu.radio.group wire:model.live="priority">
                        <flux:menu.radio value="">{{ __('Any priority') }}</flux:menu.radio>
                        @foreach (array_reverse(App\Models\Report::PRIORITIES) as $priorityOption)
                            <flux:menu.radio wire:key="priority-{{ $priorityOption }}" :value="(string) $priorityOption">{{ App\Models\Report::labelForPriority($priorityOption) }}</flux:menu.radio>
                        @endforeach
                    </flux:menu.radio.group>
                </flux:menu.submenu>

                <flux:menu.submenu :heading="__('Category')" icon="tag">
                    <flux:menu.radio.group wire:model.live="category">
                        <flux:menu.radio value="">{{ __('Any category') }}</flux:menu.radio>
                        @foreach (App\Enums\ReportCategoryEnum::cases() as $categoryOption)
                            <flux:menu.radio wire:key="category-{{ $categoryOption->value }}" :value="$categoryOption->value">{{ $categoryOption->label() }}</flux:menu.radio>
                        @endforeach
                    </flux:menu.radio.group>
                </flux:menu.submenu>

                <flux:menu.submenu :heading="__('Department')" icon="building-office">
                    <flux:menu.radio.group wire:model.live="department">
                        <flux:menu.radio value="">{{ __('Any department') }}</flux:menu.radio>
                        @foreach ($this->departments as $departmentOption)
                            <flux:menu.radio wire:key="department-{{ $departmentOption->id }}" :value="(string) $departmentOption->id">{{ $departmentOption->name }}</flux:menu.radio>
                        @endforeach
                    </flux:menu.radio.group>
                </flux:menu.submenu>

                @if (auth()->user()->isAdmin() && $this->supervisors->isNotEmpty())
                    <flux:menu.submenu :heading="__('Team')" icon="user-group">
                        <flux:menu.radio.group wire:model.live="team">
                            <flux:menu.radio value="">{{ __('Any team') }}</flux:menu.radio>
                            @foreach ($this->supervisors as $teamOption)
                                <flux:menu.radio wire:key="team-{{ $teamOption->uuid }}" :value="$teamOption->uuid">
                                    {{ $teamOption->full_name }}{{ $teamOption->is_active ? '' : ' ('.__('deactivated').')' }}
                                </flux:menu.radio>
                            @endforeach
                        </flux:menu.radio.group>
                    </flux:menu.submenu>
                @endif

                @if (auth()->user()->isSupervisor())
                    <flux:menu.submenu :heading="__('Assigned to')" icon="user">
                        <flux:menu.radio.group wire:model.live="assignment">
                            <flux:menu.radio value="all">{{ auth()->user()->isAdmin() ? __('Everyone') : __('Whole team') }}</flux:menu.radio>
                            <flux:menu.radio value="mine">{{ __('Mine') }}</flux:menu.radio>
                            @if (auth()->user()->isAdmin())
                                <flux:menu.radio value="unassigned">{{ __('Unassigned') }}</flux:menu.radio>
                            @endif
                        </flux:menu.radio.group>
                    </flux:menu.submenu>
                @endif
            </flux:menu>
        </flux:dropdown>

        <flux:dropdown position="bottom" align="start">
            <flux:button size="sm" variant="ghost" icon="arrows-up-down">
                {{ match ($sort) {
                    'newest' => __('Newest first'),
                    'oldest' => __('Oldest first'),
                    'waiting' => __('Longest in status'),
                    default => __('Priority'),
                } }}
            </flux:button>

            <flux:menu>
                <flux:menu.radio.group wire:model.live="sort">
                    <flux:menu.radio value="priority">{{ __('Priority, then newest') }}</flux:menu.radio>
                    <flux:menu.radio value="newest">{{ __('Newest first') }}</flux:menu.radio>
                    <flux:menu.radio value="oldest">{{ __('Oldest first') }}</flux:menu.radio>
                    <flux:menu.radio value="waiting">{{ __('Longest in status') }}</flux:menu.radio>
                </flux:menu.radio.group>
            </flux:menu>
        </flux:dropdown>

        @foreach ($this->filterChips as $chip)
            <flux:badge size="sm" color="zinc" wire:key="chip-{{ $chip['key'] }}">
                {{ $chip['label'] }}
                <flux:badge.close wire:click="clearFilter('{{ $chip['key'] }}')" :aria-label="__('Remove the filter :filter', ['filter' => $chip['label']])" />
            </flux:badge>
        @endforeach

        @if ($this->receivedBetween)
            <flux:badge size="sm" color="zinc" icon="calendar">
                {{ __('Received :range', ['range' => $this->receivedBetween->label()]) }}
                <flux:badge.close wire:click="clearReceivedBetween" :aria-label="__('Remove the date filter')" />
            </flux:badge>
        @endif

        <div class="ms-auto flex items-center gap-2">
            <flux:text size="sm" class="tabular-nums">
                {{ trans_choice(':count case|:count cases', $this->total, ['count' => $this->total]) }}
            </flux:text>
            <span class="sr-only" role="status" wire:loading wire:target="search,status,category,priority,department,assignment,team,sort,showScope,clearFilters,clearFilter,clearReceivedBetween">{{ __('Updating the list…') }}</span>
            @if ($this->hasFilters)
                <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="clearFilters">{{ __('Clear filters') }}</flux:button>
            @endif
        </div>
    </div>

    {{-- ── The cases ────────────────────────────────────────────────── --}}
    {{-- Placeholder rows while the list updates, so the layout doesn't jump. --}}
    <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900" wire:loading.block wire:target="search,status,category,priority,department,assignment,team,sort,showScope,clearFilters,clearFilter,clearReceivedBetween" aria-hidden="true">
        <flux:skeleton.group animate="shimmer">
            <div class="border-b border-zinc-200 bg-zinc-50 px-4 py-2.5 dark:border-zinc-700 dark:bg-zinc-800">
                <flux:skeleton class="h-5 w-32" />
            </div>
            <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ([72, 56, 64, 48, 60] as $width)
                    <div class="flex items-center gap-3 px-4 py-3">
                        <flux:skeleton class="h-3.5 w-3 shrink-0" />
                        <flux:skeleton class="h-3.5 w-20 shrink-0" />
                        <flux:skeleton class="h-3.5" style="width: {{ $width }}%" />
                        <flux:skeleton class="ms-auto hidden size-6 shrink-0 rounded-full sm:block" />
                    </div>
                @endforeach
            </div>
        </flux:skeleton.group>
    </div>

    <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900" wire:loading.remove wire:target="search,status,category,priority,department,assignment,team,sort,showScope,clearFilters,clearFilter,clearReceivedBetween">
        @if ($this->grouped)
            @forelse ($this->groups as $group)
                <section
                    wire:key="group-{{ $group['status']->value }}"
                    x-data="{ open: @js($group['open']) }"
                    class="border-b border-zinc-200 last:border-b-0 dark:border-zinc-700"
                    aria-labelledby="group-{{ $group['status']->value }}-heading"
                >
                    <h2 id="group-{{ $group['status']->value }}-heading" class="sticky top-0 z-10 border-b border-zinc-200 bg-zinc-50/95 backdrop-blur dark:border-zinc-700 dark:bg-zinc-800/95">
                        <button
                            type="button"
                            wire:ignore.self
                            class="flex w-full items-center gap-2 px-4 py-2 text-start text-sm focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand-600"
                            x-on:click="open = ! open"
                            x-bind:aria-expanded="open.toString()"
                            aria-controls="group-{{ $group['status']->value }}-cases"
                        >
                            <span class="transition-transform" wire:ignore.self x-bind:class="open && 'rotate-90'">
                                <flux:icon.chevron-right variant="micro" class="size-4 text-zinc-400" />
                            </span>
                            <flux:badge size="sm" :color="$group['status']->color()">{{ $group['status']->label() }}</flux:badge>
                            <span class="tabular-nums text-zinc-500 dark:text-zinc-400">{{ $group['count'] }}</span>
                        </button>
                    </h2>

                    <div id="group-{{ $group['status']->value }}-cases" x-show="open" wire:ignore.self class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($group['reports'] as $report)
                            <x-staff.case-row :report="$report" :fresh="$this->hasNewActivity($report)" wire:key="report-{{ $report->id }}" />
                        @endforeach

                        @if ($group['count'] > $group['reports']->count())
                            <div class="px-4 py-2">
                                <flux:button size="sm" variant="ghost" icon="chevron-down" wire:click="showMore('{{ $group['status']->value }}')">
                                    {{ __('Show more (:count not shown)', ['count' => $group['count'] - $group['reports']->count()]) }}
                                </flux:button>
                            </div>
                        @endif
                    </div>
                </section>
            @empty
                <div class="flex flex-col items-center gap-3 px-4 py-12 text-center">
                    <flux:icon.inbox class="size-8 text-zinc-300 dark:text-zinc-600" />
                    <flux:text>{{ $this->emptyMessage }}</flux:text>
                    @if ($this->hasFilters)
                        <flux:button size="sm" wire:click="clearFilters">{{ __('Clear filters') }}</flux:button>
                    @endif
                </div>
            @endforelse
        @else
            <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @forelse ($this->reports as $report)
                    <x-staff.case-row :report="$report" :fresh="$this->hasNewActivity($report)" wire:key="report-{{ $report->id }}" />
                @empty
                    <div class="flex flex-col items-center gap-3 px-4 py-12 text-center">
                        <flux:icon.inbox class="size-8 text-zinc-300 dark:text-zinc-600" />
                        <flux:text>{{ $this->emptyMessage }}</flux:text>
                        @if ($this->hasFilters)
                            <flux:button size="sm" wire:click="clearFilters">{{ __('Clear filters') }}</flux:button>
                        @endif
                    </div>
                @endforelse
            </div>
        @endif
    </div>

    @unless ($this->grouped)
        <flux:pagination :paginator="$this->reports" />
    @endunless

    <flux:modal name="report-shortcuts" class="md:w-96">
        <div class="flex flex-col gap-4">
            <flux:heading size="lg">{{ __('Keyboard shortcuts') }}</flux:heading>
            <dl class="grid grid-cols-[auto_1fr] items-center gap-x-4 gap-y-2 text-sm">
                @foreach ([
                    ['/', __('Search by reference or token')],
                    ['j', __('Next case')],
                    ['k', __('Previous case')],
                    ['Enter', __('Open the selected case')],
                    ['?', __('Show these shortcuts')],
                ] as [$key, $description])
                    <dt><kbd class="rounded border border-zinc-300 px-1.5 py-0.5 font-mono text-xs dark:border-zinc-600">{{ $key }}</kbd></dt>
                    <dd class="text-zinc-600 dark:text-zinc-300">{{ $description }}</dd>
                @endforeach
            </dl>
        </div>
    </flux:modal>
</div>
