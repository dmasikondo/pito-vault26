<?php

use App\Actions\Staff\ChangeInvestigatorTeam;
use App\Enums\CaseScopeEnum;
use App\Enums\RoleEnum;
use App\Models\User;
use App\Support\TeamBalance;
use App\Support\TeamCaseMetrics;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Teams')] class extends Component {
    /**
     * Supervisor (uuid) chosen for each investigator without a team, keyed by investigator uuid.
     *
     * @var array<string, string>
     */
    public array $selectedSupervisor = [];

    /** Comparison table and team list order: name or a TeamCaseMetrics metric. */
    #[Url]
    public string $sort = 'name';

    #[Url]
    public string $direction = 'asc';

    /** The investigator a move or removal is being confirmed for. */
    #[Locked]
    public string $memberUuid = '';

    /** The team (supervisor uuid) chosen in the move dialog. */
    public string $moveTo = '';

    /** Why the last change could not be made, shown in the error modal. */
    #[Locked]
    public string $teamError = '';

    private const SORTABLE = ['name', 'team_count', 'total', 'open', 'open_per_investigator', 'high', 'stale', 'finished', 'finish_rate'];

    public function mount(): void
    {
        $this->authorize('manageTeams', User::class);

        if (! in_array($this->sort, self::SORTABLE, true)) {
            $this->sort = 'name';
        }

        if (! in_array($this->direction, ['asc', 'desc'], true)) {
            $this->direction = 'asc';
        }
    }

    /**
     * Give each investigator without a team an empty choice, so their dropdown
     * shows "Choose a supervisor" instead of looking as if the first was chosen.
     */
    public function rendering(): void
    {
        foreach ($this->unassigned as $investigator) {
            $this->selectedSupervisor[$investigator->uuid] ??= '';
        }
    }

    /**
     * Sort by a column; choosing the same column again reverses the order.
     * Numbers start with the largest first.
     */
    public function sortBy(string $column): void
    {
        if (! in_array($column, self::SORTABLE, true)) {
            return;
        }

        if ($this->sort === $column) {
            $this->direction = $this->direction === 'asc' ? 'desc' : 'asc';

            return;
        }

        $this->sort = $column;
        $this->direction = $column === 'name' ? 'asc' : 'desc';
    }

    // ── Changing teams ────────────────────────────────────────────────────

    /**
     * Put an investigator without a team into the supervisor chosen for them.
     */
    public function assign(string $investigatorUuid, ChangeInvestigatorTeam $changeInvestigatorTeam): void
    {
        $this->authorize('manageTeams', User::class);

        $investigator = $this->findInvestigator($investigatorUuid);
        $field = "selectedSupervisor.{$investigator->uuid}";

        $validated = $this->validate([
            $field => ['required', 'string', Rule::in($this->supervisors->pluck('uuid')->all())],
        ], [
            "{$field}.required" => __('Choose a supervisor.'),
            "{$field}.in" => __('Choose an active supervisor.'),
        ]);

        $supervisor = $this->supervisors->firstWhere('uuid', data_get($validated, $field));

        $changeInvestigatorTeam->handle($investigator, $supervisor, Auth::user(), errorKey: $field);

        unset($this->selectedSupervisor[$investigator->uuid]);
        $this->confirmTeamChange($investigator, $supervisor);
    }

    public function confirmMove(string $investigatorUuid): void
    {
        $this->authorize('manageTeams', User::class);

        $investigator = $this->findInvestigator($investigatorUuid);

        if ($this->supervisors->where('id', '!=', $investigator->supervisor_id)->isEmpty()) {
            $this->showTeamError(__('There is no other active supervisor to move :name to.', ['name' => $investigator->full_name]));

            return;
        }

        $this->memberUuid = $investigator->uuid;
        $this->moveTo = '';
        $this->resetValidation('moveTo');
        unset($this->member);

        Flux::modal('team-move')->show();
    }

    public function performMove(ChangeInvestigatorTeam $changeInvestigatorTeam): void
    {
        $this->authorize('manageTeams', User::class);

        $investigator = $this->findInvestigator($this->memberUuid);

        $this->validate([
            'moveTo' => ['required', 'string', Rule::in($this->supervisors->where('id', '!=', $investigator->supervisor_id)->pluck('uuid')->all())],
        ], [
            'moveTo.required' => __('Choose the team to move them to.'),
            'moveTo.in' => __('Choose another active supervisor.'),
        ]);

        $supervisor = $this->supervisors->firstWhere('uuid', $this->moveTo);

        $changeInvestigatorTeam->handle($investigator, $supervisor, Auth::user(), errorKey: 'moveTo');

        Flux::modal('team-move')->close();
        $this->reset('memberUuid', 'moveTo');
        $this->confirmTeamChange($investigator, $supervisor);
    }

    public function confirmRemoval(string $investigatorUuid): void
    {
        $this->authorize('manageTeams', User::class);

        $investigator = $this->findInvestigator($investigatorUuid);

        if ($investigator->supervisor_id === null) {
            $this->showTeamError(__(':name is not in a team.', ['name' => $investigator->full_name]));

            return;
        }

        $this->memberUuid = $investigator->uuid;
        unset($this->member);

        Flux::modal('team-remove')->show();
    }

    public function performRemoval(ChangeInvestigatorTeam $changeInvestigatorTeam): void
    {
        $this->authorize('manageTeams', User::class);

        $investigator = $this->findInvestigator($this->memberUuid);
        $previousSupervisor = $investigator->supervisor;

        Flux::modal('team-remove')->close();
        $this->reset('memberUuid');

        try {
            $changeInvestigatorTeam->handle($investigator, null, Auth::user());
        } catch (ValidationException $exception) {
            $this->showTeamError(collect($exception->errors())->flatten()->first());

            return;
        }

        $this->forgetTeams();

        Flux::toast(variant: 'success', text: __(':investigator left :supervisor\'s team and now has no supervisor.', [
            'investigator' => $investigator->full_name,
            'supervisor' => $previousSupervisor?->full_name,
        ]));
    }

    /**
     * Refresh the figures and say where the investigator went, warning when
     * their new team is now above the fair share.
     */
    private function confirmTeamChange(User $investigator, User $supervisor): void
    {
        $this->forgetTeams();

        $teamSize = (int) $this->supervisors->firstWhere('id', $supervisor->id)?->team_count;
        $isOverloaded = $this->balance->statusFor($teamSize) === TeamBalance::TOO_MANY;

        Flux::toast(
            variant: $isOverloaded ? 'warning' : 'success',
            text: $isOverloaded
                ? __(':investigator added. :supervisor now has :count investigators, above the fair share of :fair.', [
                    'investigator' => $investigator->full_name,
                    'supervisor' => $supervisor->full_name,
                    'count' => $teamSize,
                    'fair' => $this->balance->fairShareLabel(),
                ])
                : __(':investigator is now in :supervisor\'s team.', [
                    'investigator' => $investigator->full_name,
                    'supervisor' => $supervisor->full_name,
                ]),
        );
    }

    private function showTeamError(string $message): void
    {
        $this->teamError = $message;

        Flux::modal('team-error')->show();
    }

    // ── Data ──────────────────────────────────────────────────────────────

    #[Computed]
    public function metrics(): TeamCaseMetrics
    {
        return new TeamCaseMetrics($this->supervisors);
    }

    /**
     * Supervisors in the chosen order. Teams with no value for the sort
     * metric (e.g. no cases yet) go last.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function sortedSupervisors(): Collection
    {
        $valueFor = fn (User $supervisor) => match ($this->sort) {
            'name' => mb_strtolower($supervisor->full_name),
            'team_count' => $supervisor->team_count,
            default => $this->metrics->forTeam($supervisor)[$this->sort],
        };

        [$withValue, $withoutValue] = $this->supervisors->partition(fn (User $supervisor): bool => $valueFor($supervisor) !== null);

        return $withValue
            ->sortBy($valueFor, SORT_REGULAR, descending: $this->direction === 'desc')
            ->concat($withoutValue)
            ->values();
    }

    /**
     * Active supervisors with their active investigators, each investigator
     * with how many open and stale cases they hold.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function supervisors(): Collection
    {
        $activeInvestigators = fn ($query) => $query->active()->withRole(RoleEnum::INVESTIGATOR);

        return User::query()
            ->active()
            ->withRole(RoleEnum::SUPERVISOR)
            ->with([
                'department',
                'team' => fn ($query) => $activeInvestigators($query)
                    ->with('department')
                    ->withCount([
                        'assignedReports as open_cases_count' => fn ($cases) => $cases->open(),
                        'assignedReports as stale_cases_count' => fn ($cases) => $cases->stale(),
                    ])
                    ->orderBy('first_name')
                    ->orderBy('last_name'),
            ])
            ->withCount(['team' => $activeInvestigators])
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();
    }

    /**
     * Active investigators with no supervisor, or whose supervisor was deactivated.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function unassigned(): Collection
    {
        return User::query()
            ->withoutActiveSupervisor()
            ->with(['department', 'supervisor'])
            ->withCount(['assignedReports as open_cases_count' => fn ($cases) => $cases->open()])
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();
    }

    #[Computed]
    public function balance(): TeamBalance
    {
        return new TeamBalance(
            investigatorCount: User::active()->withRole(RoleEnum::INVESTIGATOR)->count(),
            supervisorCount: $this->supervisors->count(),
        );
    }

    /**
     * The investigator in the move or remove dialog, with their current team.
     */
    #[Computed]
    public function member(): ?User
    {
        if ($this->memberUuid === '') {
            return null;
        }

        return User::query()
            ->where('uuid', $this->memberUuid)
            ->with('supervisor')
            ->withCount(['assignedReports as open_cases_count' => fn ($cases) => $cases->open()])
            ->first();
    }

    /**
     * Team caseloads that need a look, most pressing first: warnings, then attention.
     * Team size is left out because the Team size panel already shows it.
     *
     * @return list<array{supervisor: User, signal: array{key: string, tone: string, icon: string, label: string, scope: ?CaseScopeEnum}}>
     */
    #[Computed]
    public function attention(): array
    {
        $items = [];

        foreach ($this->supervisors as $supervisor) {
            foreach ($this->metrics->signals($supervisor, $this->balance) as $signal) {
                // Team size has its own panel, so only caseload signals are listed here.
                if ($signal['tone'] !== 'positive' && $signal['key'] !== 'size') {
                    $items[] = ['supervisor' => $supervisor, 'signal' => $signal];
                }
            }
        }

        usort($items, fn (array $a, array $b): int => ($a['signal']['tone'] === 'warning' ? 0 : 1) <=> ($b['signal']['tone'] === 'warning' ? 0 : 1));

        return $items;
    }

    /**
     * All reports filtered to one team, and optionally to a headline view.
     */
    public function casesUrl(User $supervisor, ?CaseScopeEnum $scope = null): string
    {
        $filters = match ($scope) {
            CaseScopeEnum::OPEN => ['status' => 'open'],
            CaseScopeEnum::HIGH_PRIORITY => ['status' => 'open', 'priority' => '3'],
            CaseScopeEnum::STALE => ['status' => 'stale'],
            CaseScopeEnum::FINISHED => ['status' => 'finished'],
            default => [],
        };

        return route('staff.reports.index', ['team' => $supervisor->uuid, ...$filters]);
    }

    /**
     * An active investigator by uuid; anything else is not found.
     */
    private function findInvestigator(string $investigatorUuid): User
    {
        if (! Str::isUuid($investigatorUuid)) {
            throw (new ModelNotFoundException)->setModel(User::class);
        }

        return User::query()
            ->active()
            ->withRole(RoleEnum::INVESTIGATOR)
            ->with(['roles', 'supervisor'])
            ->where('uuid', $investigatorUuid)
            ->firstOrFail();
    }

    private function forgetTeams(): void
    {
        unset($this->supervisors, $this->unassigned, $this->balance, $this->metrics, $this->sortedSupervisors, $this->attention, $this->member);
    }
}; ?>

<div class="flex flex-col gap-6">
    @php
        $overall = $this->metrics->overall();
        $balance = $this->balance;
        $spread = $balance->spread($this->supervisors);
        $staleDays = (int) config('pitovault.stale_case_days');
        $inTeams = $this->supervisors->sum('team_count');
        $barScale = max(1, (int) ceil((float) $balance->fairShare()), (int) $this->supervisors->max('team_count'));
        $columns = [
            'name' => ['label' => __('Team'), 'hint' => null],
            'team_count' => ['label' => __('Size'), 'hint' => __('Active investigators in the team, against the fair share of :fair.', ['fair' => $balance->fairShareLabel()])],
            'total' => ['label' => __('Total'), 'hint' => __('Every case assigned to the supervisor or an investigator in their team.')],
            'open' => ['label' => __('Open'), 'hint' => __('Cases not yet resolved or closed.')],
            'open_per_investigator' => ['label' => __('Open / investigator'), 'hint' => __('Open cases divided by the investigators in the team. Marked when above the average team.')],
            'high' => ['label' => __('High priority'), 'hint' => __('Open cases with high priority.')],
            'stale' => ['label' => __('No update :days d', ['days' => $staleDays]), 'hint' => __('Open cases whose status has not changed in :days days. Marked whenever there are any.', ['days' => $staleDays])],
            'finished' => ['label' => __('Resolved'), 'hint' => __('Cases resolved or closed.')],
            'finish_rate' => ['label' => __('Resolution rate'), 'hint' => __('Resolved or closed cases as a share of all the team\'s cases, compared with the average team.')],
        ];
    @endphp

    {{-- ── Header ───────────────────────────────────────────────────── --}}
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div class="min-w-0 max-w-3xl">
            <flux:heading size="xl" level="1">{{ __('Teams') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Manage investigation teams, monitor workload distribution and ensure cases are fairly allocated across supervisors and investigators.') }}</flux:text>
        </div>

        @can('create', App\Models\User::class)
            <flux:button :href="route('staff.users.create')" wire:navigate icon="user-plus" class="max-sm:w-full">{{ __('Invite staff member') }}</flux:button>
        @endcan
    </div>

    {{-- ── Workload overview ────────────────────────────────────────── --}}
    <section aria-labelledby="overview-heading" class="flex flex-col gap-3">
        <h2 id="overview-heading" class="sr-only">{{ __('Workload overview') }}</h2>
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 2xl:grid-cols-6">
            <x-staff.stat-tile :label="__('Supervisors')" :value="$balance->supervisorCount" icon="user-group"
                :hint="trans_choice('{0} No teams yet|{1} :count team|[2,*] :count teams', $balance->supervisorCount, ['count' => $balance->supervisorCount])" />
            <x-staff.stat-tile :label="__('Investigators')" :value="$balance->investigatorCount" icon="users"
                :hint="__(':count in a team', ['count' => $inTeams])" />
            <x-staff.stat-tile :label="__('Fair share')" :value="$balance->fairShareLabel()" icon="scale"
                :hint="$spread['above'] + $spread['below'] === 0
                    ? __('per supervisor · all teams balanced')
                    : __('per supervisor · :below below, :above above', ['below' => $spread['below'], 'above' => $spread['above']])" />
            <x-staff.stat-tile :label="__('Without a supervisor')" :value="$this->unassigned->count()" icon="user-minus" href="#unassigned"
                :tone="$this->unassigned->isNotEmpty() ? 'amber' : null"
                :hint="$this->unassigned->isEmpty() ? __('Everyone is in a team') : __('Need a team')" />
            <x-staff.stat-tile :label="__('Open team cases')" :value="$overall['open']" icon="folder-open"
                :hint="__(':high high priority · :stale stale', ['high' => $overall['high'], 'stale' => $overall['stale']])" />
            <x-staff.stat-tile :label="__('Resolution rate')" :value="$overall['finish_rate'] === null ? '—' : $overall['finish_rate'].'%'" icon="check-badge"
                :hint="__(':finished of :total resolved or closed', ['finished' => $overall['finished'], 'total' => $overall['total']])" />
        </div>
    </section>

    @if ($this->supervisors->isEmpty())
        <div class="flex flex-col items-center gap-3 rounded-xl border border-dashed border-zinc-300 px-4 py-12 text-center dark:border-zinc-700">
            <flux:icon.user-group class="size-8 text-zinc-300 dark:text-zinc-600" />
            <flux:heading>{{ __('No active supervisors yet') }}</flux:heading>
            <flux:text>{{ __('Invite a supervisor before building teams.') }}</flux:text>
        </div>
    @else
        <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_24rem]">
            {{-- ── Team size vs fair share ──────────────────────────── --}}
            <section aria-labelledby="balance-heading" class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
                <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-zinc-100 px-4 py-3 dark:border-zinc-800">
                    <flux:heading size="lg" level="2" id="balance-heading">{{ __('Team size') }}</flux:heading>
                    <flux:text class="text-sm">{{ __('Investigators per supervisor against the fair share of :fair', ['fair' => $balance->fairShareLabel()]) }}</flux:text>
                </div>
                <ul class="flex flex-col gap-3 px-4 py-4">
                    @foreach ($this->supervisors as $supervisor)
                        @php $fairShare = (float) $balance->fairShare(); @endphp
                        <li wire:key="bar-{{ $supervisor->uuid }}" class="grid grid-cols-[minmax(0,9rem)_minmax(0,1fr)] items-center gap-x-3 gap-y-1 sm:grid-cols-[minmax(0,11rem)_minmax(0,1fr)_auto]">
                            <span class="truncate text-sm font-medium text-zinc-800 dark:text-zinc-200" title="{{ $supervisor->full_name }}">{{ $supervisor->full_name }}</span>
                            <span class="relative h-2.5 rounded-full bg-zinc-100 dark:bg-zinc-800" role="img" aria-label="{{ __(':name: :count of :fair investigators', ['name' => $supervisor->full_name, 'count' => $supervisor->team_count, 'fair' => $balance->fairShareLabel()]) }}">
                                <span @class([
                                    'absolute inset-y-0 start-0 rounded-full',
                                    'bg-red-500/80' => $balance->statusFor($supervisor->team_count) === App\Support\TeamBalance::TOO_MANY,
                                    'bg-amber-500/80' => $balance->statusFor($supervisor->team_count) === App\Support\TeamBalance::TOO_FEW,
                                    'bg-brand-600/80' => $balance->statusFor($supervisor->team_count) === App\Support\TeamBalance::BALANCED,
                                ]) style="width: {{ round($supervisor->team_count / $barScale * 100, 1) }}%"></span>
                                <span class="absolute -inset-y-1 w-0.5 rounded bg-zinc-700 dark:bg-zinc-300" style="left: calc({{ round($fairShare / $barScale * 100, 1) }}% - 1px)" title="{{ __('Fair share: :fair', ['fair' => $balance->fairShareLabel()]) }}"></span>
                            </span>
                            <span class="col-span-2 flex items-center justify-end gap-2 sm:col-span-1">
                                <span class="text-xs text-zinc-500 tabular-nums dark:text-zinc-400">{{ $supervisor->team_count }} / {{ $balance->fairShareLabel() }}</span>
                                <x-staff.team-size-badge :balance="$balance" :size="$supervisor->team_count" />
                            </span>
                        </li>
                    @endforeach
                </ul>
                <div class="flex items-center gap-2 border-t border-zinc-100 px-4 py-2 text-xs text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                    <span class="inline-block h-3 w-0.5 rounded bg-zinc-700 dark:bg-zinc-300" aria-hidden="true"></span>
                    {{ __('Fair share: active investigators divided by active supervisors.') }}
                </div>
            </section>

            {{-- ── Needs attention ──────────────────────────────────── --}}
            <section aria-labelledby="attention-heading" class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
                <div class="border-b border-zinc-100 px-4 py-3 dark:border-zinc-800">
                    <flux:heading size="lg" level="2" id="attention-heading">{{ __('Needs attention') }}</flux:heading>
                </div>
                @if ($this->attention === [] && $this->unassigned->isEmpty())
                    <div class="flex items-center gap-3 px-4 py-6">
                        <flux:icon.check-circle class="size-6 shrink-0 text-green-600 dark:text-green-400" />
                        <flux:text>{{ __('Teams are balanced and no case has gone :days days without an update.', ['days' => $staleDays]) }}</flux:text>
                    </div>
                @else
                    <ul class="divide-y divide-zinc-100 text-sm dark:divide-zinc-800">
                        @if ($this->unassigned->isNotEmpty())
                            <li class="flex items-start gap-3 px-4 py-2.5">
                                <flux:icon.user-minus variant="micro" class="mt-0.5 size-4 shrink-0 text-amber-600 dark:text-amber-400" aria-hidden="true" />
                                <a href="#unassigned" class="min-w-0 hover:underline focus-visible:outline-2 focus-visible:outline-brand-600">
                                    {{ trans_choice(':count investigator has no supervisor|:count investigators have no supervisor', $this->unassigned->count(), ['count' => $this->unassigned->count()]) }}
                                </a>
                            </li>
                        @endif
                        @foreach ($this->attention as $item)
                            <li wire:key="attention-{{ $item['supervisor']->uuid }}-{{ $item['signal']['key'] }}" class="flex items-start gap-3 px-4 py-2.5">
                                <flux:icon :name="$item['signal']['icon']" variant="micro" @class([
                                    'mt-0.5 size-4 shrink-0',
                                    'text-amber-600 dark:text-amber-400' => $item['signal']['tone'] === 'warning',
                                    'text-zinc-500 dark:text-zinc-400' => $item['signal']['tone'] === 'attention',
                                ]) aria-hidden="true" />
                                <div class="min-w-0">
                                    <span class="font-medium text-zinc-900 dark:text-white">{{ $item['supervisor']->full_name }}</span>
                                    <span class="block text-zinc-600 dark:text-zinc-400">
                                        @if ($item['signal']['scope'])
                                            <a href="{{ $this->casesUrl($item['supervisor'], $item['signal']['scope']) }}" wire:navigate class="hover:underline focus-visible:outline-2 focus-visible:outline-brand-600">{{ $item['signal']['label'] }}</a>
                                        @else
                                            {{ $item['signal']['label'] }}
                                        @endif
                                    </span>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        {{-- ── Team comparison (tablets and up) ─────────────────────── --}}
        <section aria-labelledby="comparison-heading" class="hidden flex-col gap-3 md:flex">
            <div class="flex flex-wrap items-end justify-between gap-2">
                <div>
                    <flux:heading size="lg" level="2" id="comparison-heading">{{ __('Team comparison') }}</flux:heading>
                    <flux:text class="mt-0.5 text-sm">{{ __('Cases held by each supervisor and the investigators in their team. Select a column to sort, or a number to see those cases.') }}</flux:text>
                </div>
            </div>

            <div class="overflow-x-auto rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
                <table class="w-full text-sm">
                    <thead class="border-b border-zinc-200 bg-zinc-50 text-xs text-zinc-500 dark:border-zinc-700 dark:bg-zinc-800/60 dark:text-zinc-400">
                        <tr>
                            @foreach ($columns as $column => $heading)
                                <th scope="col" wire:key="column-{{ $column }}"
                                    @if ($sort === $column) aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}" @endif
                                    @class(['px-3 py-2 font-medium whitespace-nowrap', 'text-start ps-4' => $column === 'name', 'text-end' => $column !== 'name', 'hidden 2xl:table-cell' => in_array($column, ['total', 'high', 'finished'], true)])>
                                    <button type="button" wire:click="sortBy('{{ $column }}')" class="inline-flex items-center gap-1 rounded-sm hover:text-zinc-800 focus-visible:outline-2 focus-visible:outline-brand-600 dark:hover:text-white">
                                        {{ $heading['label'] }}
                                        @if ($sort === $column)
                                            <flux:icon :name="$direction === 'asc' ? 'chevron-up' : 'chevron-down'" variant="micro" class="size-3.5" aria-hidden="true" />
                                        @endif
                                    </button>
                                    @if ($heading['hint'])
                                        <flux:tooltip :content="$heading['hint']">
                                            <flux:icon.information-circle variant="micro" class="inline size-3.5 align-[-2px] text-zinc-400" tabindex="0" :aria-label="$heading['hint']" />
                                        </flux:tooltip>
                                    @endif
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($this->sortedSupervisors as $supervisor)
                            @php $teamMetrics = $this->metrics->forTeam($supervisor); @endphp
                            <tr wire:key="comparison-{{ $supervisor->uuid }}" class="transition hover:bg-zinc-50/70 dark:hover:bg-zinc-800/40">
                                <td class="px-3 py-2.5 ps-4">
                                    <div class="flex min-w-0 items-center gap-2.5">
                                        <x-staff.member-avatar :member="$supervisor" size="xs" />
                                        <div class="min-w-0">
                                            <x-staff.user-link :user="$supervisor" class="block truncate font-medium" />
                                            <span class="block truncate text-xs text-zinc-500">{{ $supervisor->department?->name ?? __('No department') }}</span>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-3 py-2.5 text-end whitespace-nowrap">
                                    <span class="me-1.5 tabular-nums">{{ $supervisor->team_count }}</span>
                                    <x-staff.team-size-badge :balance="$balance" :size="$supervisor->team_count" />
                                </td>
                                <td class="hidden px-3 py-2.5 text-end 2xl:table-cell"><x-staff.team-metric-value :metrics="$this->metrics" metric="total" :value="$teamMetrics['total']" :href="$this->casesUrl($supervisor)" /></td>
                                <td class="px-3 py-2.5 text-end"><x-staff.team-metric-value :metrics="$this->metrics" metric="open" :value="$teamMetrics['open']" :href="$this->casesUrl($supervisor, App\Enums\CaseScopeEnum::OPEN)" /></td>
                                <td class="px-3 py-2.5 text-end"><x-staff.team-metric-value :metrics="$this->metrics" metric="open_per_investigator" :value="$teamMetrics['open_per_investigator']" /></td>
                                <td class="hidden px-3 py-2.5 text-end 2xl:table-cell"><x-staff.team-metric-value :metrics="$this->metrics" metric="high" :value="$teamMetrics['high']" :href="$this->casesUrl($supervisor, App\Enums\CaseScopeEnum::HIGH_PRIORITY)" /></td>
                                <td class="px-3 py-2.5 text-end"><x-staff.team-metric-value :metrics="$this->metrics" metric="stale" :value="$teamMetrics['stale']" :href="$this->casesUrl($supervisor, App\Enums\CaseScopeEnum::STALE)" /></td>
                                <td class="hidden px-3 py-2.5 text-end 2xl:table-cell"><x-staff.team-metric-value :metrics="$this->metrics" metric="finished" :value="$teamMetrics['finished']" :href="$this->casesUrl($supervisor, App\Enums\CaseScopeEnum::FINISHED)" /></td>
                                <td class="px-3 py-2.5 text-end"><x-staff.team-metric-value :metrics="$this->metrics" metric="finish_rate" :value="$teamMetrics['finish_rate']" suffix="%" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                    @if ($this->metrics->canCompare())
                        <tfoot class="border-t border-zinc-200 bg-zinc-50 text-zinc-600 dark:border-zinc-700 dark:bg-zinc-800/50 dark:text-zinc-300">
                            <tr>
                                <th scope="row" class="px-3 py-2 ps-4 text-start font-medium">{{ __('Average team') }}</th>
                                <td class="px-3 py-2 text-end tabular-nums">{{ $balance->fairShareLabel() }}</td>
                                @foreach (['total', 'open', 'open_per_investigator', 'high', 'stale', 'finished', 'finish_rate'] as $metric)
                                    @php $average = $this->metrics->average($metric); @endphp
                                    <td wire:key="average-{{ $metric }}" @class(['px-3 py-2 text-end tabular-nums', 'hidden 2xl:table-cell' => in_array($metric, ['total', 'high', 'finished'], true)])>
                                        {{ App\Support\TeamCaseMetrics::format($average) }}{{ $metric === 'finish_rate' && $average !== null ? '%' : '' }}
                                    </td>
                                @endforeach
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>

            {{-- Legend --}}
            <ul class="flex flex-wrap gap-x-5 gap-y-1.5 text-xs text-zinc-500 dark:text-zinc-400" aria-label="{{ __('What the markers mean') }}">
                <li class="flex items-center gap-1.5"><flux:icon.exclamation-triangle variant="micro" class="size-3.5 text-amber-600 dark:text-amber-400" aria-hidden="true" />{{ __('Needs attention: stale cases, or more open cases per investigator than the average team') }}</li>
                <li class="flex items-center gap-1.5"><flux:icon.arrow-up variant="micro" class="size-3.5 text-green-600 dark:text-green-400" aria-hidden="true" />{{ __('Resolution rate above average') }}</li>
                <li class="flex items-center gap-1.5"><flux:icon.arrow-down variant="micro" class="size-3.5 text-amber-600 dark:text-amber-400" aria-hidden="true" />{{ __('Resolution rate below average') }}</li>
                <li class="flex items-center gap-1.5"><flux:icon.link variant="micro" class="size-3.5 text-zinc-400" aria-hidden="true" />{{ __('Underlined numbers open those cases') }}</li>
            </ul>
        </section>

        {{-- ── Teams and their investigators ────────────────────────── --}}
        <section aria-labelledby="teams-heading" class="flex flex-col gap-3">
            <div class="flex flex-wrap items-end justify-between gap-2">
                <div>
                    <flux:heading size="lg" level="2" id="teams-heading">{{ __('Teams') }}</flux:heading>
                    <flux:text class="mt-0.5 text-sm">{{ __('Open a team to see its investigators, move them or take them out of the team.') }}</flux:text>
                </div>
                {{-- Phones have no comparison table, so offer the sort here. --}}
                <flux:dropdown position="bottom" align="end" class="md:hidden">
                    <flux:button size="sm" variant="ghost" icon="arrows-up-down">{{ $columns[$sort]['label'] }}</flux:button>
                    <flux:menu>
                        @foreach (['name', 'team_count', 'open', 'stale', 'finish_rate'] as $column)
                            <flux:menu.item wire:key="mobile-sort-{{ $column }}" wire:click="sortBy('{{ $column }}')" :icon="$sort === $column ? ($direction === 'asc' ? 'chevron-up' : 'chevron-down') : null">{{ $columns[$column]['label'] }}</flux:menu.item>
                        @endforeach
                    </flux:menu>
                </flux:dropdown>
            </div>

            <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
                @foreach ($this->sortedSupervisors as $supervisor)
                    @php $teamMetrics = $this->metrics->forTeam($supervisor); @endphp
                    <div wire:key="supervisor-{{ $supervisor->uuid }}" x-data="{ open: false }" class="border-b border-zinc-100 last:border-b-0 dark:border-zinc-800">
                        <div class="flex flex-col gap-3 px-4 py-3 md:flex-row md:items-center md:gap-4">
                            <button
                                type="button"
                                class="flex min-w-0 flex-1 items-center gap-3 rounded-md text-start focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
                                x-on:click="open = ! open"
                                x-bind:aria-expanded="open.toString()"
                                aria-controls="team-{{ $supervisor->uuid }}-members"
                            >
                                <span class="transition-transform" x-bind:class="open && 'rotate-90'">
                                    <flux:icon.chevron-right variant="micro" class="size-4 text-zinc-400" />
                                </span>
                                <x-staff.member-avatar :member="$supervisor" />
                                <span class="min-w-0">
                                    <span class="block truncate font-medium text-zinc-900 dark:text-white">{{ $supervisor->full_name }}</span>
                                    <span class="block truncate text-xs text-zinc-500 dark:text-zinc-400">
                                        {{ $supervisor->department?->name ?? __('No department') }} · {{ trans_choice(':count investigator|:count investigators', $supervisor->team_count, ['count' => $supervisor->team_count]) }}
                                    </span>
                                </span>
                            </button>

                            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 ps-7 md:ps-0">
                                <x-staff.team-size-badge :balance="$balance" :size="$supervisor->team_count" />
                                {{-- Phones: the figures the comparison table shows on larger screens. --}}
                                <dl class="grid w-full grid-cols-4 gap-2 text-sm md:hidden">
                                    @foreach ([
                                        'total' => [__('Total'), null, ''],
                                        'open' => [__('Open'), App\Enums\CaseScopeEnum::OPEN, ''],
                                        'stale' => [__('Stale'), App\Enums\CaseScopeEnum::STALE, ''],
                                        'finish_rate' => [__('Resolved'), App\Enums\CaseScopeEnum::FINISHED, '%'],
                                    ] as $metric => [$metricLabel, $metricScope, $suffix])
                                        <div wire:key="team-{{ $supervisor->uuid }}-{{ $metric }}" class="min-w-0">
                                            <dt class="truncate text-xs text-zinc-500">{{ $metricLabel }}</dt>
                                            <dd class="font-semibold">
                                                <x-staff.team-metric-value :metrics="$this->metrics" :metric="$metric" :value="$teamMetrics[$metric]" :suffix="$suffix"
                                                    :href="$metric === 'finish_rate' ? null : $this->casesUrl($supervisor, $metricScope)" />
                                            </dd>
                                        </div>
                                    @endforeach
                                </dl>
                                {{-- Larger screens: a short summary, the details are in the table above. --}}
                                <span class="hidden text-xs text-zinc-500 tabular-nums md:inline dark:text-zinc-400">
                                    {{ __(':open open · :stale stale · :rate resolved', ['open' => $teamMetrics['open'], 'stale' => $teamMetrics['stale'], 'rate' => $teamMetrics['finish_rate'] === null ? '—' : $teamMetrics['finish_rate'].'%']) }}
                                </span>
                            </div>
                        </div>

                        <div id="team-{{ $supervisor->uuid }}-members" x-show="open" x-cloak class="border-t border-zinc-100 bg-zinc-50/60 dark:border-zinc-800 dark:bg-zinc-800/30">
                            @if ($supervisor->team->isEmpty())
                                <flux:text class="px-4 py-4 text-sm md:ps-16">{{ __('No investigators in this team yet.') }}</flux:text>
                            @else
                                <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                                    @foreach ($supervisor->team as $investigator)
                                        <li wire:key="member-{{ $investigator->uuid }}" class="flex items-center gap-3 px-4 py-2.5 md:ps-16">
                                            <x-staff.member-avatar :member="$investigator" size="xs" />
                                            <div class="min-w-0 flex-1">
                                                <x-staff.user-link :user="$investigator" class="block truncate text-sm font-medium" />
                                                <span class="block truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $investigator->department?->name ?? '—' }}</span>
                                            </div>
                                            <div class="hidden items-center gap-1.5 sm:flex">
                                                <flux:badge size="sm" color="zinc">{{ trans_choice(':count open case|:count open cases', $investigator->open_cases_count, ['count' => $investigator->open_cases_count]) }}</flux:badge>
                                                @if ($investigator->stale_cases_count > 0)
                                                    <flux:badge size="sm" color="amber" icon="clock">{{ trans_choice(':count stale|:count stale', $investigator->stale_cases_count, ['count' => $investigator->stale_cases_count]) }}</flux:badge>
                                                @endif
                                            </div>
                                            <flux:dropdown position="bottom" align="end">
                                                <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" class="max-md:size-11" :aria-label="__('Actions for :name', ['name' => $investigator->full_name])" />
                                                <flux:menu>
                                                    @can('view', $investigator)
                                                        <flux:menu.item icon="user" :href="route('staff.users.show', $investigator)" wire:navigate>{{ __('View profile') }}</flux:menu.item>
                                                    @endcan
                                                    @if ($this->supervisors->count() > 1)
                                                        <flux:menu.item icon="arrows-right-left" wire:click="confirmMove('{{ $investigator->uuid }}')">{{ __('Move to another team…') }}</flux:menu.item>
                                                    @endif
                                                    <flux:menu.separator />
                                                    <flux:menu.item icon="user-minus" variant="danger" wire:click="confirmRemoval('{{ $investigator->uuid }}')">{{ __('Remove from team') }}</flux:menu.item>
                                                </flux:menu>
                                            </flux:dropdown>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    {{-- ── Investigators without a supervisor ───────────────────────── --}}
    <section id="unassigned" aria-labelledby="unassigned-heading" class="flex scroll-mt-6 flex-col gap-3">
        <div>
            <flux:heading size="lg" level="2" id="unassigned-heading" class="flex items-center gap-2">
                {{ __('Investigators without a supervisor') }}
                @if ($this->unassigned->isNotEmpty())
                    <flux:badge size="sm" color="amber">{{ $this->unassigned->count() }}</flux:badge>
                @endif
            </flux:heading>
            <flux:text class="mt-0.5 max-w-3xl text-sm">{{ __('These investigators are not currently assigned to an investigation team. Assign each investigator to an appropriate supervisor to improve workload coordination and accountability.') }}</flux:text>
        </div>

        <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
            @if ($this->unassigned->isEmpty())
                <div class="flex items-center gap-3 px-4 py-6">
                    <flux:icon.check-circle class="size-6 shrink-0 text-green-600 dark:text-green-400" />
                    <flux:text>{{ __('Every active investigator is in a team.') }}</flux:text>
                </div>
            @elseif ($this->supervisors->isEmpty())
                <flux:text class="px-4 py-6">{{ __('There are no active supervisors yet. Add a supervisor before building teams.') }}</flux:text>
            @else
                <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($this->unassigned as $investigator)
                        <li wire:key="unassigned-{{ $investigator->uuid }}" class="flex flex-col gap-3 px-4 py-3 md:flex-row md:items-start md:gap-4">
                            <div class="flex min-w-0 flex-1 items-start gap-3">
                                <x-staff.member-avatar :member="$investigator" />
                                <div class="min-w-0">
                                    <x-staff.user-link :user="$investigator" class="block truncate font-medium" />
                                    <span class="block truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $investigator->department?->name ?? __('No department') }}</span>
                                    <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                                        @if ($investigator->supervisor)
                                            <flux:badge size="sm" color="amber" icon="no-symbol">{{ __('Supervisor :name was deactivated', ['name' => $investigator->supervisor->full_name]) }}</flux:badge>
                                        @else
                                            <flux:badge size="sm" color="zinc" icon="user-minus">{{ __('No supervisor') }}</flux:badge>
                                        @endif
                                        <flux:badge size="sm" color="zinc">{{ trans_choice(':count open case|:count open cases', $investigator->open_cases_count, ['count' => $investigator->open_cases_count]) }}</flux:badge>
                                    </div>
                                </div>
                            </div>

                            <form wire:submit="assign('{{ $investigator->uuid }}')" class="flex w-full flex-col gap-2 sm:flex-row sm:items-start md:w-auto">
                                <div class="min-w-0 sm:w-96">
                                    <flux:select
                                        wire:model="selectedSupervisor.{{ $investigator->uuid }}"
                                        :placeholder="__('Choose a supervisor')"
                                        :aria-label="__('Supervisor for :name', ['name' => $investigator->full_name])"
                                    >
                                        @foreach ($this->supervisors as $supervisor)
                                            <flux:select.option wire:key="option-{{ $investigator->uuid }}-{{ $supervisor->uuid }}" :value="$supervisor->uuid">
                                                {{ $balance->optionLabel($supervisor) }}
                                            </flux:select.option>
                                        @endforeach
                                    </flux:select>
                                    <flux:error name="selectedSupervisor.{{ $investigator->uuid }}" />
                                </div>
                                <flux:button type="submit" variant="primary" icon="user-plus" class="max-sm:w-full">{{ __('Assign') }}</flux:button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>

    {{-- ── Move dialog ──────────────────────────────────────────────── --}}
    <flux:modal name="team-move" class="w-[calc(100vw-2rem)] max-w-lg">
        @if ($this->member)
            @php
                $currentTeam = $this->supervisors->firstWhere('id', $this->member->supervisor_id);
                $currentSize = (int) $currentTeam?->team_count;
            @endphp
            <form wire:submit="performMove" class="flex flex-col gap-5">
                <div>
                    <flux:heading size="lg">{{ __('Move :name to another team', ['name' => $this->member->full_name]) }}</flux:heading>
                    <flux:text class="mt-2">
                        {{ trans_choice('{0} They hold no open cases.|{1} Their open case moves with them and counts towards the new team.|[2,*] Their :count open cases move with them and count towards the new team.', $this->member->open_cases_count, ['count' => $this->member->open_cases_count]) }}
                        {{ __('Case history is not changed.') }}
                    </flux:text>
                </div>

                @if ($currentTeam)
                    <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-zinc-50 px-3 py-2 text-sm dark:bg-zinc-800/60">
                        <span class="text-zinc-600 dark:text-zinc-300">{{ __(':name\'s team', ['name' => $currentTeam->full_name]) }}</span>
                        <span class="tabular-nums">{{ $currentSize }} → {{ $currentSize - 1 }} · {{ $balance->positionLabel($currentSize - 1) }}</span>
                    </div>
                @endif

                <flux:radio.group wire:model="moveTo" :label="__('New team')">
                    @foreach ($this->supervisors->where('id', '!=', $this->member->supervisor_id) as $option)
                        <flux:radio
                            wire:key="move-option-{{ $option->uuid }}"
                            :value="$option->uuid"
                            :label="$option->full_name"
                            :description="__(':from → :to investigators · :position', ['from' => $option->team_count, 'to' => $option->team_count + 1, 'position' => $balance->positionLabel($option->team_count + 1)])"
                        />
                    @endforeach
                </flux:radio.group>

                <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <flux:modal.close>
                        <flux:button variant="ghost" class="w-full sm:w-auto">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary" icon="arrows-right-left" class="w-full sm:w-auto">{{ __('Move investigator') }}</flux:button>
                </div>
            </form>
        @endif
    </flux:modal>

    {{-- ── Remove dialog ────────────────────────────────────────────── --}}
    <flux:modal name="team-remove" class="w-[calc(100vw-2rem)] max-w-md">
        @if ($this->member)
            <div class="flex flex-col gap-5">
                <div>
                    <flux:heading size="lg">{{ __('Remove :investigator from :supervisor\'s team?', ['investigator' => $this->member->full_name, 'supervisor' => $this->member->supervisor?->full_name]) }}</flux:heading>
                    <ul class="mt-3 flex list-disc flex-col gap-1.5 ps-5 text-sm text-zinc-600 dark:text-zinc-300">
                        <li>{{ __('Their account stays active and their cases stay assigned to them.') }}</li>
                        <li>{{ __('Their cases stop counting towards this team, and the supervisor no longer oversees them.') }}</li>
                        <li>{{ __('They will be listed under Investigators without a supervisor until you assign them again.') }}</li>
                    </ul>
                </div>
                <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <flux:modal.close>
                        <flux:button variant="ghost" class="w-full sm:w-auto">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button variant="danger" icon="user-minus" class="w-full sm:w-auto" wire:click="performRemoval">{{ __('Remove from team') }}</flux:button>
                </div>
            </div>
        @endif
    </flux:modal>

    {{-- ── Error dialog ─────────────────────────────────────────────── --}}
    <flux:modal name="team-error" class="w-[calc(100vw-2rem)] max-w-md">
        <div class="flex flex-col gap-5">
            <div class="flex items-start gap-3">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-full bg-red-100 text-red-600 dark:bg-red-950/50 dark:text-red-300">
                    <flux:icon.exclamation-triangle variant="outline" class="size-5" />
                </div>
                <div class="min-w-0 flex-1">
                    <flux:heading size="lg">{{ __('That could not be done') }}</flux:heading>
                    <flux:text class="mt-2" role="alert">{{ $teamError }}</flux:text>
                </div>
            </div>
            <div class="flex justify-end">
                <flux:modal.close>
                    <flux:button variant="primary" class="w-full sm:w-auto">{{ __('OK') }}</flux:button>
                </flux:modal.close>
            </div>
        </div>
    </flux:modal>
</div>
