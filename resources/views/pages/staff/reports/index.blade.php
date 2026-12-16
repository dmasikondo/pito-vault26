<?php

use App\Enums\CaseScopeEnum;
use App\Enums\ReportCategoryEnum;
use App\Enums\ReportStatusEnum;
use App\Models\Department;
use App\Models\Report;
use App\Support\Metrics\Period;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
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

    /** Received between these dates (Y-m-d), e.g. from a metrics chart link. */
    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Report::class);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status', 'category', 'priority', 'department', 'assignment', 'from', 'to'], strict: true)) {
            $this->resetPage();
        }
    }

    #[Computed]
    public function reports(): LengthAwarePaginator
    {
        return $this->narrowedQuery()
            ->withStatusChangedAt()
            ->withReplyNeeded()
            ->with(['assignee', 'department'])
            ->when($this->status === 'open', fn ($query) => $query->open())
            ->when($this->status === 'finished', fn ($query) => $query->closed())
            ->when($this->status === 'stale', fn ($query) => $query->stale())
            ->when($this->status === 'reply', fn ($query) => $query->replyNeeded())
            ->when(ReportStatusEnum::tryFrom($this->status), fn ($query, $status) => $query->where('status', $status->value))
            ->when(in_array((int) $this->priority, Report::PRIORITIES, strict: true), fn ($query) => $query->where('priority', (int) $this->priority))
            ->orderByDesc('priority')
            ->latest()
            ->paginate(15);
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
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status', 'category', 'priority', 'department', 'assignment', 'from', 'to');
        $this->resetPage();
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
            || $this->receivedBetween !== null;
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
            || $this->receivedBetween !== null;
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
            ->when($this->receivedBetween, fn ($query, Period $range) => $query->whereBetween('reports.created_at', [$range->from, $range->to]));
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

<div class="flex flex-col gap-6">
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

    <x-staff.case-filter-tiles :tiles="$this->caseTiles" :label="__('Case views')" />

    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
        <flux:input wire:model.live.debounce.400ms="search" icon="magnifying-glass" :placeholder="__('Case reference or tracking token')" />

        <flux:select wire:model.live="status">
            <flux:select.option value="">{{ __('Any status') }}</flux:select.option>
            <flux:select.option value="open">{{ __('Open cases') }}</flux:select.option>
            <flux:select.option value="finished">{{ __('Resolved or closed') }}</flux:select.option>
            <flux:select.option value="stale">{{ __('Stale (no update in :days days)', ['days' => (int) config('pitovault.stale_case_days')]) }}</flux:select.option>
            <flux:select.option value="reply">{{ __('Reply needed') }}</flux:select.option>
            @foreach (App\Enums\ReportStatusEnum::cases() as $statusOption)
                <flux:select.option wire:key="status-{{ $statusOption->value }}" :value="$statusOption->value">{{ $statusOption->label() }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="category">
            <flux:select.option value="">{{ __('Any category') }}</flux:select.option>
            @foreach (App\Enums\ReportCategoryEnum::cases() as $categoryOption)
                <flux:select.option wire:key="category-{{ $categoryOption->value }}" :value="$categoryOption->value">{{ $categoryOption->label() }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="department">
            <flux:select.option value="">{{ __('Any department') }}</flux:select.option>
            @foreach ($this->departments as $departmentOption)
                <flux:select.option wire:key="department-{{ $departmentOption->id }}" :value="$departmentOption->id">{{ $departmentOption->name }}</flux:select.option>
            @endforeach
        </flux:select>

        <div class="flex gap-3 xl:col-span-2">
            <flux:select wire:model.live="priority">
                <flux:select.option value="">{{ __('Any priority') }}</flux:select.option>
                @foreach (App\Models\Report::PRIORITIES as $priorityOption)
                    <flux:select.option wire:key="priority-{{ $priorityOption }}" :value="$priorityOption">{{ App\Models\Report::labelForPriority($priorityOption) }}</flux:select.option>
                @endforeach
            </flux:select>

            @if (auth()->user()->isSupervisor())
                <flux:select wire:model.live="assignment">
                    <flux:select.option value="all">{{ auth()->user()->isAdmin() ? __('Everyone') : __('Whole team') }}</flux:select.option>
                    <flux:select.option value="mine">{{ __('Mine') }}</flux:select.option>
                    @if (auth()->user()->isAdmin())
                        <flux:select.option value="unassigned">{{ __('Unassigned') }}</flux:select.option>
                    @endif
                </flux:select>
            @endif
        </div>
    </div>

    @if ($this->receivedBetween)
        <div class="-mt-3 flex flex-wrap items-center gap-2">
            <flux:badge color="zinc" icon="calendar">
                {{ __('Received :range', ['range' => $this->receivedBetween->label()]) }}
                <flux:badge.close wire:click="clearReceivedBetween" :aria-label="__('Remove the date filter')" />
            </flux:badge>
        </div>
    @endif

    <div class="-mt-3 flex min-h-8 flex-wrap items-center justify-between gap-2">
        <flux:text size="sm" wire:loading.remove wire:target="search,status,category,priority,department,assignment,showScope,clearFilters">
            {{ trans_choice(':count case|:count cases', $this->reports->total(), ['count' => $this->reports->total()]) }}
        </flux:text>
        <flux:text size="sm" wire:loading wire:target="search,status,category,priority,department,assignment,showScope,clearFilters">
            {{ __('Updating…') }}
        </flux:text>
        @if ($this->hasFilters)
            <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="clearFilters">{{ __('Clear filters') }}</flux:button>
        @endif
    </div>

    <div class="flex flex-col gap-5 lg:hidden">
        @forelse ($this->reports as $report)
            <x-staff.report-card :report="$report" wire:key="report-card-{{ $report->id }}" />
        @empty
            <flux:text class="py-8 text-center">{{ $this->emptyMessage }}</flux:text>
        @endforelse

        <flux:pagination :paginator="$this->reports" />
    </div>

    <div class="hidden lg:block">
        <flux:table :paginate="$this->reports">
            <flux:table.columns>
                <flux:table.column>{{ __('Report') }}</flux:table.column>
                <flux:table.column>{{ __('Category') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column>{{ __('In status') }}</flux:table.column>
                <flux:table.column>{{ __('Priority') }}</flux:table.column>
                <flux:table.column>{{ __('Assigned to') }}</flux:table.column>
                <flux:table.column>{{ __('Received') }}</flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($this->reports as $report)
                    <flux:table.row wire:key="report-{{ $report->id }}" @class(['bg-amber-50/60 dark:bg-amber-950/20' => $report->isStale()])>
                        <flux:table.cell class="min-w-64 max-w-md whitespace-normal">
                            <flux:link :href="route('staff.reports.show', $report)" wire:navigate class="line-clamp-2 font-medium" :title="$report->subject">
                                {{ $report->subject }}
                            </flux:link>
                            <span class="font-mono text-xs text-zinc-500">{{ $report->reference }}</span>
                            @if ($report->needsReply())
                                <flux:badge size="sm" color="amber" icon="chat-bubble-left-right" class="ml-1">{{ __('Reply needed') }}</flux:badge>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell class="min-w-48 whitespace-normal">
                            {{ $report->category->label() }}
                            @if ($report->department)
                                <span class="block text-xs text-zinc-500">{{ $report->department->name }}</span>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>
                            <flux:badge size="sm" :color="$report->status->color()">{{ $report->status->label() }}</flux:badge>
                        </flux:table.cell>
                        <flux:table.cell class="min-w-36 whitespace-normal text-sm">
                            <x-staff.status-age :report="$report" />
                        </flux:table.cell>
                        <flux:table.cell>
                            <flux:badge size="sm" :color="$report->priorityColor()">{{ $report->priorityLabel() }}</flux:badge>
                        </flux:table.cell>
                        <flux:table.cell><x-staff.user-link :user="$report->assignee" :fallback="__('Unassigned')" /></flux:table.cell>
                        <flux:table.cell>{{ $report->created_at->diffForHumans() }}</flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="7" class="py-8 text-center">
                            {{ $this->emptyMessage }}
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </div>
</div>
