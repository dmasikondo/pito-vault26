<?php

use App\Enums\RoleEnum;
use App\Enums\StaffAccountStatusEnum;
use App\Models\Department;
use App\Models\User;
use App\Traits\ManagesStaffAccounts;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Staff')] class extends Component {
    use ManagesStaffAccounts, WithPagination;

    /** Name or email. */
    #[Url]
    public string $search = '';

    /** A StaffAccountStatusEnum value, or empty for every account. */
    #[Url]
    public string $status = '';

    /** A RoleEnum value. */
    #[Url]
    public string $role = '';

    /** A department id. */
    #[Url]
    public string $department = '';

    /** A supervisor's uuid, or "none" for investigators without a supervisor. */
    #[Url]
    public string $supervisor = '';

    /** @var array<int, string> */
    private const FILTERS = ['search', 'status', 'role', 'department', 'supervisor'];

    public function mount(): void
    {
        $this->authorize('viewAny', User::class);
    }

    public function updated(string $property): void
    {
        if (in_array($property, self::FILTERS, strict: true)) {
            $this->resetPage();
        }
    }

    public function showStatus(string $status): void
    {
        $this->status = StaffAccountStatusEnum::tryFrom($status)?->value ?? '';
        $this->resetPage();
    }

    public function clearFilter(string $filter): void
    {
        if (in_array($filter, self::FILTERS, strict: true)) {
            $this->reset($filter);
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset(...self::FILTERS);
        $this->resetPage();
    }

    #[Computed]
    public function staff(): LengthAwarePaginator
    {
        $query = $this->filtered(User::query())
            ->with(['roles', 'department', 'supervisor', 'passkeys:id,user_id']);

        // Every word must appear in the first name, last name or email, so "tendai moyo" finds Tendai Moyo.
        foreach (preg_split('/\s+/', trim($this->search), flags: PREG_SPLIT_NO_EMPTY) as $term) {
            $query->where(fn (Builder $query) => $query
                ->whereLike('first_name', "%{$term}%")
                ->orWhereLike('last_name', "%{$term}%")
                ->orWhereLike('email', "%{$term}%"));
        }

        return $query
            ->when(StaffAccountStatusEnum::tryFrom($this->status), fn (Builder $query, StaffAccountStatusEnum $status) => $status->apply($query))
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->paginate(20);
    }

    /**
     * Role, department and supervisor filters, which the status filter and search add to.
     */
    private function filtered(Builder $query): Builder
    {
        return $query
            ->when(RoleEnum::tryFrom($this->role), fn (Builder $query, RoleEnum $role) => $query->withRole($role))
            ->when(ctype_digit($this->department), fn (Builder $query) => $query->where('department_id', (int) $this->department))
            ->when($this->supervisor === 'none', fn (Builder $query) => $query->withRole(RoleEnum::INVESTIGATOR)->whereNull('supervisor_id'))
            ->when(Str::isUuid($this->supervisor), fn (Builder $query) => $query->whereHas('supervisor', fn (Builder $supervisor) => $supervisor->where('uuid', $this->supervisor)));
    }

    /**
     * How many accounts there are in total and in each status, for the summary tiles.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function statusCounts(): array
    {
        return [
            '' => User::query()->count(),
            ...collect(StaffAccountStatusEnum::cases())
                ->mapWithKeys(fn (StaffAccountStatusEnum $status): array => [$status->value => $status->apply(User::query())->count()])
                ->all(),
        ];
    }

    /**
     * @return array<int, array{key: string, label: string, count: int, href: string, action: string, selected: bool, alertColor: ?string, icon: string}>
     */
    #[Computed]
    public function summaryTiles(): array
    {
        $tiles = [['key' => '', 'label' => __('Total staff'), 'icon' => 'users']];

        foreach (StaffAccountStatusEnum::cases() as $status) {
            $tiles[] = ['key' => $status->value, 'label' => $status->label(), 'icon' => $status->icon()];
        }

        return array_map(fn (array $tile): array => [
            ...$tile,
            'count' => $this->statusCounts[$tile['key']],
            'href' => route('staff.users.index', array_filter(['status' => $tile['key']])),
            'action' => "showStatus('{$tile['key']}')",
            'selected' => $this->status === $tile['key'],
            'alertColor' => null,
        ], $tiles);
    }

    /**
     * @return Collection<int, Department>
     */
    #[Computed]
    public function departments(): Collection
    {
        return Department::query()->orderBy('name')->get(['id', 'name']);
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function supervisors(): Collection
    {
        return User::query()
            ->withRole(RoleEnum::SUPERVISOR)
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get(['id', 'uuid', 'first_name', 'last_name', 'is_active']);
    }

    /**
     * The active filters as removable chips.
     *
     * @return array<int, array{key: string, label: string}>
     */
    #[Computed]
    public function filterChips(): array
    {
        $chips = [];

        if (($search = trim($this->search)) !== '') {
            $chips[] = ['key' => 'search', 'label' => __('Search: :text', ['text' => $search])];
        }

        if ($status = StaffAccountStatusEnum::tryFrom($this->status)) {
            $chips[] = ['key' => 'status', 'label' => $status->label()];
        }

        if ($role = RoleEnum::tryFrom($this->role)) {
            $chips[] = ['key' => 'role', 'label' => $role->label()];
        }

        if (ctype_digit($this->department) && ($department = $this->departments->firstWhere('id', (int) $this->department))) {
            $chips[] = ['key' => 'department', 'label' => $department->name];
        }

        if ($this->supervisor === 'none') {
            $chips[] = ['key' => 'supervisor', 'label' => __('No supervisor')];
        } elseif ($supervisor = $this->supervisors->firstWhere('uuid', $this->supervisor)) {
            $chips[] = ['key' => 'supervisor', 'label' => __('Team of :name', ['name' => $supervisor->full_name])];
        }

        return $chips;
    }

    #[Computed]
    public function hasFilters(): bool
    {
        return $this->filterChips !== [];
    }

    #[Computed]
    public function emptyMessage(): string
    {
        $status = StaffAccountStatusEnum::tryFrom($this->status);

        return $status !== null && count($this->filterChips) === 1
            ? $status->emptyMessage()
            : __('No staff match these filters.');
    }
}; ?>

<div
    class="flex flex-col gap-5"
    x-data
    x-on:keydown.window="
        if ($event.key === '/' && ! ($event.target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes($event.target.tagName)) && ! document.querySelector('dialog[open]')) {
            $event.preventDefault();
            $root.querySelector('[data-staff-search] input')?.focus();
        }
    "
>
    {{-- ── Header ───────────────────────────────────────────────────── --}}
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div class="min-w-0">
            <flux:heading size="xl" level="1">{{ __('Staff') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Manage staff accounts, roles, departments and access to PitoVault.') }}</flux:text>
        </div>

        @can('create', App\Models\User::class)
            <flux:button :href="route('staff.users.create')" wire:navigate variant="primary" icon="user-plus" class="max-sm:w-full">
                {{ __('Invite staff member') }}
            </flux:button>
        @endcan
    </div>

    {{-- ── Summary ──────────────────────────────────────────────────── --}}
    <x-staff.case-filter-tiles :tiles="$this->summaryTiles" :label="__('Accounts by status')" columns="grid-cols-2 lg:grid-cols-4" />

    {{-- ── Search and filters ───────────────────────────────────────── --}}
    <div class="flex flex-wrap items-center gap-2">
        <div class="w-full sm:w-72" data-staff-search>
            <flux:input
                size="sm"
                wire:model.live.debounce.400ms="search"
                icon="magnifying-glass"
                kbd="/"
                clearable
                :placeholder="__('Search by name or email')"
                :aria-label="__('Search staff by name or email')"
            />
        </div>

        <flux:dropdown position="bottom" align="start">
            <flux:button size="sm" icon="funnel" icon:trailing="chevron-down">
                {{ __('Filter') }}
                @if ($this->hasFilters)
                    <span class="rounded-full bg-zinc-200 px-1.5 text-xs tabular-nums dark:bg-zinc-600">{{ count($this->filterChips) }}</span>
                @endif
            </flux:button>

            <flux:menu class="max-w-[calc(100vw-2rem)]">
                <flux:menu.submenu :heading="__('Status')" icon="signal">
                    <flux:menu.radio.group wire:model.live="status">
                        <flux:menu.radio value="">{{ __('Any status') }}</flux:menu.radio>
                        @foreach (App\Enums\StaffAccountStatusEnum::cases() as $statusOption)
                            <flux:menu.radio wire:key="status-{{ $statusOption->value }}" :value="$statusOption->value">{{ $statusOption->label() }}</flux:menu.radio>
                        @endforeach
                    </flux:menu.radio.group>
                </flux:menu.submenu>

                <flux:menu.submenu :heading="__('Role')" icon="shield-check">
                    <flux:menu.radio.group wire:model.live="role">
                        <flux:menu.radio value="">{{ __('Any role') }}</flux:menu.radio>
                        @foreach (App\Enums\RoleEnum::cases() as $roleOption)
                            <flux:menu.radio wire:key="role-{{ $roleOption->value }}" :value="$roleOption->value">{{ $roleOption->label() }}</flux:menu.radio>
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

                <flux:menu.submenu :heading="__('Supervisor')" icon="user-group">
                    <flux:menu.radio.group wire:model.live="supervisor">
                        <flux:menu.radio value="">{{ __('Any supervisor') }}</flux:menu.radio>
                        <flux:menu.radio value="none">{{ __('No supervisor') }}</flux:menu.radio>
                        @if ($this->supervisors->isNotEmpty())
                            <flux:menu.separator />
                        @endif
                        @foreach ($this->supervisors as $supervisorOption)
                            <flux:menu.radio wire:key="supervisor-{{ $supervisorOption->uuid }}" :value="$supervisorOption->uuid">
                                {{ $supervisorOption->full_name }}{{ $supervisorOption->is_active ? '' : ' ('.__('deactivated').')' }}
                            </flux:menu.radio>
                        @endforeach
                    </flux:menu.radio.group>
                </flux:menu.submenu>
            </flux:menu>
        </flux:dropdown>

        @foreach ($this->filterChips as $chip)
            <flux:badge size="sm" color="zinc" wire:key="chip-{{ $chip['key'] }}" class="max-w-full">
                <span class="truncate">{{ $chip['label'] }}</span>
                <flux:badge.close wire:click="clearFilter('{{ $chip['key'] }}')" :aria-label="__('Remove the filter :filter', ['filter' => $chip['label']])" />
            </flux:badge>
        @endforeach

        <div class="ms-auto flex items-center gap-2">
            <flux:text size="sm" class="tabular-nums">
                {{ trans_choice(':count person|:count people', $this->staff->total(), ['count' => $this->staff->total()]) }}
            </flux:text>
            <span class="sr-only" role="status" wire:loading wire:target="search,status,role,department,supervisor,showStatus,clearFilter,clearFilters">{{ __('Updating the list…') }}</span>
            @if ($this->hasFilters)
                <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="clearFilters">{{ __('Clear filters') }}</flux:button>
            @endif
        </div>
    </div>

    {{-- ── The list ─────────────────────────────────────────────────── --}}
    {{-- Placeholder rows while the list updates, so the layout doesn't jump. --}}
    <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900" wire:loading.block wire:target="search,status,role,department,supervisor,showStatus,clearFilter,clearFilters,gotoPage,nextPage,previousPage" aria-hidden="true">
        <flux:skeleton.group animate="shimmer">
            <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ([40, 32, 36, 28, 34] as $width)
                    <div class="flex items-center gap-3 px-4 py-3.5">
                        <flux:skeleton class="size-8 shrink-0 rounded-full" />
                        <div class="flex flex-1 flex-col gap-1.5">
                            <flux:skeleton class="h-3.5" style="width: {{ $width }}%" />
                            <flux:skeleton class="h-3 w-1/3" />
                        </div>
                        <flux:skeleton class="hidden h-5 w-20 shrink-0 rounded-full sm:block" />
                    </div>
                @endforeach
            </div>
        </flux:skeleton.group>
    </div>

    <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900" wire:loading.remove wire:target="search,status,role,department,supervisor,showStatus,clearFilter,clearFilters,gotoPage,nextPage,previousPage">
        @if ($this->staff->isEmpty())
            <div class="flex flex-col items-center gap-3 px-4 py-12 text-center">
                <flux:icon.users class="size-8 text-zinc-300 dark:text-zinc-600" />
                <flux:text>{{ $this->emptyMessage }}</flux:text>
                @if ($this->hasFilters)
                    <flux:button size="sm" wire:click="clearFilters">{{ __('Clear filters') }}</flux:button>
                @endif
            </div>
        @else
            {{-- Phones: one card per person. --}}
            <div class="divide-y divide-zinc-100 md:hidden dark:divide-zinc-800">
                @foreach ($this->staff as $member)
                    <x-staff.member-card :member="$member" wire:key="user-card-{{ $member->id }}" />
                @endforeach
            </div>

            {{-- Tablets and up: a table. Department and supervisor appear when there is room. --}}
            <div class="hidden md:block">
                <table class="w-full table-fixed text-start text-sm">
                    <thead class="border-b border-zinc-200 bg-zinc-50 text-xs font-medium text-zinc-500 dark:border-zinc-700 dark:bg-zinc-800/60 dark:text-zinc-400">
                        <tr>
                            <th scope="col" class="w-[38%] px-4 py-2.5 text-start font-medium lg:w-[30%] xl:w-[26%]">{{ __('Name') }}</th>
                            <th scope="col" class="px-3 py-2.5 text-start font-medium">{{ __('Role') }}</th>
                            <th scope="col" class="hidden px-3 py-2.5 text-start font-medium lg:table-cell">{{ __('Department') }}</th>
                            <th scope="col" class="hidden px-3 py-2.5 text-start font-medium xl:table-cell">{{ __('Supervisor') }}</th>
                            <th scope="col" class="w-40 px-3 py-2.5 text-start font-medium">{{ __('Status') }}</th>
                            <th scope="col" class="w-36 px-3 py-2.5 text-start font-medium">{{ __('Last sign-in') }}</th>
                            <th scope="col" class="w-14 px-2 py-2.5"><span class="sr-only">{{ __('Actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($this->staff as $member)
                            <tr wire:key="user-{{ $member->id }}" @class(['transition hover:bg-zinc-50/70 dark:hover:bg-zinc-800/40', 'text-zinc-500 dark:text-zinc-400' => ! $member->is_active])>
                                <td class="px-4 py-3">
                                    <div class="flex min-w-0 items-center gap-3">
                                        <x-staff.member-avatar :member="$member" />
                                        <div class="min-w-0">
                                            <x-staff.user-link :user="$member" class="block truncate font-medium text-zinc-900 dark:text-white" />
                                            <div class="truncate text-xs text-zinc-500 dark:text-zinc-400" title="{{ $member->email }}">{{ $member->email }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td class="truncate px-3 py-3">{{ $member->roleLabels() ?: '—' }}</td>
                                <td class="hidden truncate px-3 py-3 lg:table-cell" title="{{ $member->department?->name }}">{{ $member->department?->name ?? '—' }}</td>
                                <td class="hidden truncate px-3 py-3 xl:table-cell"><x-staff.supervisor :member="$member" /></td>
                                <td class="px-3 py-3">
                                    <div class="flex flex-wrap items-center gap-1">
                                        <x-staff.status-badge :member="$member" />
                                        <x-staff.second-factor-badge :member="$member" />
                                    </div>
                                </td>
                                <td class="px-3 py-3 text-zinc-600 dark:text-zinc-300"><x-staff.last-sign-in :at="$member->last_login_at" /></td>
                                <td class="px-2 py-3 text-end"><x-staff.member-menu :member="$member" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <flux:pagination :paginator="$this->staff" />

    <x-staff.account-action-modal
        :action="$accountAction"
        :member="$this->accountActionTarget"
        :open-cases="$this->accountActionOpenCases"
        :error="$accountActionError"
    />
</div>
