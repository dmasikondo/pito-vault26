<?php

use App\Enums\CaseScopeEnum;
use App\Enums\RoleEnum;
use App\Traits\ManagesStaffAccounts;
use App\Models\Report;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Staff profile')] class extends Component {
    use ManagesStaffAccounts, WithPagination;

    public User $user;

    /** A CaseScopeEnum value: open | high | stale | finished | all */
    #[Url]
    public string $cases = 'all';

    public function mount(User $user): void
    {
        $this->authorize('view', $user);

        $this->user = $user;
        $this->cases = $this->caseScope()->value;
    }

    public function updatedCases(): void
    {
        $this->cases = $this->caseScope()->value;

        $this->resetPage();
    }

    public function showCases(string $scope): void
    {
        $this->cases = $scope;
        $this->updatedCases();
    }

    /**
     * The selected view. "closed" from older links means resolved or closed;
     * anything unknown falls back to all cases.
     */
    private function caseScope(): CaseScopeEnum
    {
        return CaseScopeEnum::tryFrom($this->cases === 'closed' ? 'finished' : $this->cases) ?? CaseScopeEnum::ALL;
    }

    /**
     * The profile owner, refreshed so status changes made on this page show immediately.
     */
    #[Computed]
    public function member(): User
    {
        return $this->user->fresh(['roles', 'department', 'supervisor', 'passkeys:id,user_id']);
    }

    /**
     * Case lists are only shown to people who may work cases at all, and only
     * include cases the viewer could open themselves.
     */
    #[Computed]
    public function canSeeCases(): bool
    {
        return Auth::user()->can('viewAny', Report::class);
    }

    /**
     * How many assigned cases each view holds, keyed by CaseScopeEnum value.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function caseCounts(): array
    {
        return collect(CaseScopeEnum::cases())
            ->mapWithKeys(fn (CaseScopeEnum $scope): array => [$scope->value => $scope->apply($this->assignedCases())->count()])
            ->all();
    }

    /**
     * @return array<int, array{key: string, label: string, count: int, href: string, action: string, selected: bool, alertColor: ?string}>
     */
    #[Computed]
    public function caseTiles(): array
    {
        return array_map(fn (CaseScopeEnum $scope): array => [
            'key' => $scope->value,
            'label' => $scope->label(),
            'count' => $this->caseCounts[$scope->value],
            'href' => route('staff.users.show', [$this->user, 'cases' => $scope->value]),
            'action' => "showCases('{$scope->value}')",
            'selected' => $this->caseScope() === $scope,
            'alertColor' => $scope->alertColor(),
        ], CaseScopeEnum::cases());
    }

    #[Computed]
    public function emptyCasesMessage(): string
    {
        return $this->caseScope()->emptyMessage();
    }

    #[Computed]
    public function assignedReports(): LengthAwarePaginator
    {
        return $this->caseScope()->apply($this->assignedCases())
            ->withStatusChangedAt()
            ->with('department')
            ->orderByDesc('priority')
            ->latest()
            ->paginate(10);
    }

    /**
     * Investigators in this supervisor's team, with how many open cases each holds.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function team(): Collection
    {
        return $this->user->team()
            ->withRole(RoleEnum::INVESTIGATOR)
            ->with(['roles', 'department'])
            ->withCount([
                'assignedReports as open_cases_count' => fn ($query) => $query->open(),
                'assignedReports as stale_cases_count' => fn ($query) => $query->stale(),
            ])
            ->orderByDesc('is_active')
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();
    }

    /**
     * Cases assigned to the profile owner that the viewer is allowed to see.
     */
    private function assignedCases(): Builder
    {
        return Report::query()
            ->visibleTo(Auth::user())
            ->where('assigned_to', $this->user->id);
    }

    /**
     * Changes administrators made to this account, shown to people who may
     * update it (administrators, and the person themselves).
     *
     * @return Collection<int, App\Models\StaffActivity>|null
     */
    #[Computed]
    public function accountHistory(): ?Collection
    {
        if (! Auth::user()->can('update', $this->user)) {
            return null;
        }

        return $this->user->staffActivities()->with('actor')->limit(50)->get();
    }

    /**
     * Deactivations and reactivations, newest first.
     *
     * @return Collection<int, App\Models\StaffActivity>
     */
    #[Computed]
    public function statusHistory(): Collection
    {
        return $this->accountHistory?->where('field', 'status')->values() ?? new Collection;
    }

    /**
     * When the invitation was last sent again, if it was.
     */
    #[Computed]
    public function invitationResentAt(): ?Carbon\CarbonInterface
    {
        return $this->accountHistory?->firstWhere('field', 'invitation')?->created_at;
    }

    #[Computed]
    public function canSeeAdministration(): bool
    {
        return $this->accountHistory !== null;
    }
}; ?>

<div class="flex flex-col gap-6">
    {{-- ── Header ───────────────────────────────────────────────────── --}}
    <div class="flex flex-col gap-4">
        @can('viewAny', App\Models\User::class)
            <flux:link :href="route('staff.users.index')" wire:navigate variant="subtle" class="inline-flex w-fit items-center gap-1 text-sm">
                <flux:icon.arrow-left variant="micro" class="size-4" aria-hidden="true" />
                {{ __('Staff') }}
            </flux:link>
        @endcan

        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div class="flex min-w-0 items-center gap-4">
                <x-staff.member-avatar :member="$this->member" size="lg" />
                <div class="min-w-0">
                    <flux:heading size="xl" level="1" class="break-words">{{ $this->member->full_name }}</flux:heading>
                    <flux:text class="mt-0.5 truncate">{{ $this->member->email }}</flux:text>
                    <div class="mt-2 flex flex-wrap items-center gap-1.5">
                        @if ($this->member->roleLabels())
                            <flux:badge size="sm" color="zinc" icon="shield-check">{{ $this->member->roleLabels() }}</flux:badge>
                        @endif
                        <x-staff.status-badge :member="$this->member" />
                        <x-staff.second-factor-badge :member="$this->member" />
                    </div>
                </div>
            </div>

            <div class="flex shrink-0 items-center gap-2 max-sm:ps-16">
                @can('editStaffAccount', $this->member)
                    <flux:button size="sm" icon="pencil-square" :href="route('staff.users.edit', $this->member)" wire:navigate>{{ __('Edit') }}</flux:button>
                @endcan
                <x-staff.member-menu :member="$this->member" :with-profile-links="false" />
            </div>
        </div>
    </div>

    @if (! $this->member->is_active)
        @php($deactivation = $this->statusHistory->firstWhere('to_value', 'Deactivated'))
        <flux:callout icon="no-symbol" color="zinc">
            <flux:callout.heading>{{ __('This account is deactivated') }}</flux:callout.heading>
            <flux:callout.text>
                {{ __(':name cannot sign in. Their reports, case notes and history are kept.', ['name' => $this->member->first_name]) }}
                @if ($deactivation)
                    {{ __('Deactivated by :actor on :date.', ['actor' => $deactivation->actor?->full_name ?? __('the server'), 'date' => $deactivation->created_at->format('j M Y')]) }}
                @endif
            </flux:callout.text>
        </flux:callout>
    @elseif ($this->member->hasPendingInvitation() && auth()->user()->can('resendInvitation', $this->member))
        <flux:callout icon="envelope" color="sky">
            <flux:callout.heading>{{ __('Invitation not accepted yet') }}</flux:callout.heading>
            <flux:callout.text>{{ __(':name has not signed in since the account was created. If the link expired or got lost, send a new one.', ['name' => $this->member->first_name]) }}</flux:callout.text>
            <x-slot:actions>
                <flux:button size="sm" icon="paper-airplane" wire:click="confirmAccountAction('resend', '{{ $this->member->uuid }}')">{{ __('Resend invitation') }}</flux:button>
            </x-slot:actions>
        </flux:callout>
    @endif

    <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem] xl:grid-cols-[minmax(0,1fr)_22rem]">
        {{-- ── Side panel: details ──────────────────────────────────── --}}
        <aside class="flex flex-col gap-4 lg:order-last" aria-label="{{ __('Account details') }}">
            <x-staff.profile-section :heading="__('Personal information')">
                <x-staff.detail-row icon="user" :label="__('Name')">{{ $this->member->full_name }}</x-staff.detail-row>
                <x-staff.detail-row icon="envelope" :label="__('Email')"><span class="break-all">{{ $this->member->email }}</span></x-staff.detail-row>
                <x-staff.detail-row icon="building-office" :label="__('Department')">{{ $this->member->department?->name ?? '—' }}</x-staff.detail-row>
                @if ($this->member->isInvestigator())
                    <x-staff.detail-row icon="user-circle" :label="__('Supervisor')"><x-staff.supervisor :member="$this->member" /></x-staff.detail-row>
                @endif
            </x-staff.profile-section>

            <x-staff.profile-section :heading="__('System access')">
                <x-staff.detail-row icon="shield-check" :label="__('Role')">{{ $this->member->roleLabels() ?: '—' }}</x-staff.detail-row>
                <x-staff.detail-row icon="signal" :label="__('Account status')"><x-staff.status-badge :member="$this->member" /></x-staff.detail-row>
                <x-staff.detail-row icon="envelope-open" :label="__('Invitation')">
                    @if ($this->member->last_login_at !== null)
                        {{ __('Accepted') }}
                    @else
                        <span class="text-sky-700 dark:text-sky-300">{{ __('Not accepted yet') }}</span>
                        @if ($this->invitationResentAt)
                            <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ __('Sent again :when', ['when' => $this->invitationResentAt->diffForHumans()]) }}</span>
                        @endif
                    @endif
                </x-staff.detail-row>
                <x-staff.detail-row icon="calendar" :label="__('Account created')">
                    <time datetime="{{ $this->member->created_at->toIso8601String() }}" title="{{ $this->member->created_at->format('j M Y, H:i T') }}">{{ $this->member->created_at->format('j M Y') }}</time>
                </x-staff.detail-row>
                <x-staff.detail-row icon="clock" :label="__('Last sign-in')"><x-staff.last-sign-in :at="$this->member->last_login_at" /></x-staff.detail-row>
            </x-staff.profile-section>

            @if ($this->canSeeAdministration)
                @php($lastChange = $this->accountHistory->first())
                <x-staff.profile-section :heading="__('Administration')">
                    <x-staff.detail-row icon="pencil" :label="__('Last changed')">
                        @if ($lastChange)
                            {{ $lastChange->actor?->full_name ?? __('Server or removed account') }}
                            <span class="block text-xs text-zinc-500 dark:text-zinc-400"><x-timestamp :at="$lastChange->created_at" format="j M Y" /></span>
                        @else
                            <span class="text-zinc-400">{{ __('Never') }}</span>
                        @endif
                    </x-staff.detail-row>
                    <x-staff.detail-row icon="arrow-path" :label="__('Access changes')">
                        @if ($this->statusHistory->isEmpty())
                            <span class="text-zinc-400">{{ __('None') }}</span>
                        @else
                            <ul class="flex flex-col gap-1.5">
                                @foreach ($this->statusHistory->take(5) as $change)
                                    <li wire:key="status-change-{{ $change->id }}">
                                        <span @class(['font-medium', 'text-red-700 dark:text-red-300' => $change->to_value === 'Deactivated', 'text-green-700 dark:text-green-300' => $change->to_value === 'Active'])>
                                            {{ $change->to_value === 'Deactivated' ? __('Deactivated') : __('Reactivated') }}
                                        </span>
                                        <span class="block text-xs text-zinc-500 dark:text-zinc-400">
                                            {{ $change->actor?->full_name ?? __('Server or removed account') }} · {{ $change->created_at->format('j M Y') }}
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </x-staff.detail-row>
                </x-staff.profile-section>
            @endif
        </aside>

        {{-- ── Main column ──────────────────────────────────────────── --}}
        <div class="flex min-w-0 flex-col gap-6">
            {{-- Supervisor's team --}}
            @if ($this->member->hasRole(App\Enums\RoleEnum::SUPERVISOR))
                <section class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900" aria-labelledby="team-heading">
                    <div class="flex items-baseline justify-between gap-3 border-b border-zinc-100 px-4 py-3 dark:border-zinc-800">
                        <flux:heading size="lg" level="2" id="team-heading">{{ __('Team') }}</flux:heading>
                        <flux:text class="text-sm">
                            {{ trans_choice(':count investigator|:count investigators', $this->team->where('is_active', true)->count(), ['count' => $this->team->where('is_active', true)->count()]) }}
                        </flux:text>
                    </div>

                    @if ($this->team->isEmpty())
                        <flux:text class="px-4 py-6 text-center text-sm">{{ __('No investigators in this team yet.') }}</flux:text>
                    @else
                        <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                            @foreach ($this->team as $investigator)
                                <li wire:key="team-{{ $investigator->id }}" class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 px-4 py-2.5">
                                    <div class="flex min-w-0 items-center gap-3">
                                        <x-staff.member-avatar :member="$investigator" size="xs" />
                                        <div class="min-w-0">
                                            <x-staff.user-link :user="$investigator" class="block truncate text-sm font-medium" />
                                            <div class="truncate text-xs text-zinc-500">{{ $investigator->department?->name ?? '—' }}</div>
                                        </div>
                                    </div>
                                    @php($canOpenProfile = auth()->user()->can('view', $investigator))
                                    <div class="flex flex-wrap items-center gap-2 max-sm:ps-9">
                                        @unless ($investigator->is_active)
                                            <x-staff.status-badge :member="$investigator" />
                                        @endunless
                                        @foreach (array_filter([
                                            'stale' => $investigator->stale_cases_count > 0
                                                ? ['color' => 'amber', 'icon' => 'clock', 'text' => trans_choice(':count stale|:count stale', $investigator->stale_cases_count, ['count' => $investigator->stale_cases_count])]
                                                : null,
                                            'open' => ['color' => 'zinc', 'icon' => null, 'text' => trans_choice(':count open case|:count open cases', $investigator->open_cases_count, ['count' => $investigator->open_cases_count])],
                                        ]) as $countFilter => $countBadge)
                                            @if ($canOpenProfile)
                                                <a
                                                    href="{{ route('staff.users.show', [$investigator, 'cases' => $countFilter]) }}#cases"
                                                    wire:navigate
                                                    class="rounded-md transition hover:opacity-80 focus-visible:outline-2 focus-visible:outline-brand-600"
                                                >
                                                    <flux:badge size="sm" :color="$countBadge['color']" :icon="$countBadge['icon']">{{ $countBadge['text'] }}</flux:badge>
                                                </a>
                                            @else
                                                <flux:badge size="sm" :color="$countBadge['color']" :icon="$countBadge['icon']">{{ $countBadge['text'] }}</flux:badge>
                                            @endif
                                        @endforeach
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endif

            {{-- Assigned cases --}}
            @if ($this->canSeeCases)
                <section class="flex flex-col gap-3" aria-labelledby="cases">
                    <flux:heading size="lg" level="2" id="cases">{{ __('Assigned cases') }}</flux:heading>

                    <x-staff.case-filter-tiles :tiles="$this->caseTiles" :label="__('Filter assigned cases')" variant="tabs" />

                    <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
                        <div class="divide-y divide-zinc-100 dark:divide-zinc-800" wire:loading.class="opacity-60" wire:target="showCases,cases,gotoPage,nextPage,previousPage">
                            @forelse ($this->assignedReports as $report)
                                <a
                                    href="{{ route('staff.reports.show', $report) }}"
                                    wire:navigate
                                    wire:key="case-{{ $report->id }}"
                                    @class([
                                        'flex flex-wrap items-center gap-x-3 gap-y-1.5 px-4 py-2.5 text-sm outline-none transition hover:bg-zinc-50 focus-visible:bg-brand-50 focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-brand-600 dark:hover:bg-zinc-800/60 dark:focus-visible:bg-brand-950/30',
                                        'bg-amber-50/60 dark:bg-amber-950/20' => $report->isStale(),
                                    ])
                                >
                                    <span class="flex min-w-0 flex-1 basis-60 items-center gap-3">
                                        <span class="w-24 shrink-0 font-mono text-xs text-zinc-600 tabular-nums dark:text-zinc-300">{{ $report->reference }}</span>
                                        <span class="truncate text-zinc-900 dark:text-zinc-100">
                                            {{ $report->category->label() }}@if ($report->department)<span class="text-zinc-500 dark:text-zinc-400"> · {{ $report->department->name }}</span>@endif
                                        </span>
                                    </span>
                                    <span class="flex flex-wrap items-center gap-2 text-xs text-zinc-500 dark:text-zinc-400">
                                        <flux:badge size="sm" :color="$report->status->color()">{{ $report->status->label() }}</flux:badge>
                                        <flux:badge size="sm" :color="$report->priorityColor()">{{ $report->priorityLabel() }}</flux:badge>
                                        <x-staff.status-age :report="$report" class="text-xs" />
                                        <time class="tabular-nums" datetime="{{ $report->created_at->toIso8601String() }}" title="{{ __('Received :date', ['date' => $report->created_at->format('j M Y, H:i')]) }}">
                                            {{ $report->created_at->diffForHumans(short: true) }}
                                        </time>
                                    </span>
                                </a>
                            @empty
                                <div class="flex flex-col items-center gap-2 px-4 py-10 text-center">
                                    <flux:icon.inbox class="size-7 text-zinc-300 dark:text-zinc-600" />
                                    <flux:text>{{ $this->emptyCasesMessage }}</flux:text>
                                </div>
                            @endforelse
                        </div>
                    </div>

                    <flux:pagination :paginator="$this->assignedReports" />
                </section>
            @endif

            {{-- Account history --}}
            @if ($this->accountHistory !== null)
                <section class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900" aria-labelledby="history-heading">
                    <div class="border-b border-zinc-100 px-4 py-3 dark:border-zinc-800">
                        <flux:heading size="lg" level="2" id="history-heading">{{ __('Account history') }}</flux:heading>
                        <flux:text class="mt-0.5 text-sm">{{ __('Changes made to this account by administrators.') }}</flux:text>
                    </div>

                    @if ($this->accountHistory->isEmpty())
                        <flux:text class="px-4 py-6 text-center text-sm">{{ __('No changes have been made since the account was created.') }}</flux:text>
                    @else
                        <ol class="divide-y divide-zinc-100 text-sm dark:divide-zinc-800">
                            @foreach ($this->accountHistory as $change)
                                <li wire:key="account-change-{{ $change->id }}" class="flex flex-col gap-1 px-4 py-3 sm:flex-row sm:items-baseline sm:justify-between sm:gap-4">
                                    <div class="min-w-0">
                                        <span class="font-medium">{{ $change->fieldLabel() }}</span>
                                        <span class="break-words text-zinc-600 dark:text-zinc-400">
                                            @if ($change->from_value === null && $change->field === 'invitation')
                                                {{ $change->to_value }}
                                            @else
                                                {{ $change->displayFrom() ?? __('none') }} → {{ $change->displayTo() ?? __('none') }}
                                            @endif
                                        </span>
                                    </div>
                                    <div class="shrink-0 text-xs text-zinc-500">
                                        {{ $change->actor?->full_name ?? __('Server or removed account') }} · <time datetime="{{ $change->created_at->toIso8601String() }}" title="{{ $change->created_at->format('j M Y, H:i') }}">{{ $change->created_at->diffForHumans() }}</time>
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </section>
            @endif
        </div>
    </div>

    <x-staff.account-action-modal
        :action="$accountAction"
        :member="$this->accountActionTarget"
        :open-cases="$this->accountActionOpenCases"
        :error="$accountActionError"
    />
</div>
