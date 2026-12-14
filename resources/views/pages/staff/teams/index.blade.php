<?php

use App\Enums\RoleEnum;
use App\Models\User;
use App\Support\TeamBalance;
use App\Support\TeamCaseMetrics;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Teams')] class extends Component {
    /**
     * Supervisor chosen for each investigator, keyed by investigator id.
     *
     * @var array<int|string, string>
     */
    public array $selectedSupervisor = [];

    /** Comparison table and team card order: name or a TeamCaseMetrics metric. */
    #[Url]
    public string $sort = 'name';

    #[Url]
    public string $direction = 'asc';

    private const SORTABLE = ['name', 'team_count', 'total', 'open', 'open_per_investigator', 'high', 'stale', 'finished', 'finish_rate'];

    public function mount(): void
    {
        $this->authorize('manageTeams', User::class);

        if (! in_array($this->sort, self::SORTABLE, true)) {
            $this->sort = 'name';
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
     * Put an investigator in the chosen supervisor's team (or move them there).
     */
    public function assign(int $investigatorId): void
    {
        $this->authorize('manageTeams', User::class);

        $investigator = $this->findInvestigator($investigatorId);

        $validated = $this->validate([
            "selectedSupervisor.{$investigatorId}" => [
                'required',
                Rule::in($this->supervisors->pluck('id')->map(fn (int $id): string => (string) $id)->all()),
            ],
        ], [
            "selectedSupervisor.{$investigatorId}.required" => __('Choose a supervisor.'),
            "selectedSupervisor.{$investigatorId}.in" => __('Choose an active supervisor.'),
        ]);

        $supervisor = $this->supervisors->firstWhere('id', (int) $validated['selectedSupervisor'][$investigatorId]);

        $investigator->update(['supervisor_id' => $supervisor->id]);
        unset($this->selectedSupervisor[$investigatorId]);
        $this->forgetTeams();

        $teamSize = $supervisor->team()->active()->withRole(RoleEnum::INVESTIGATOR)->count();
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

    /**
     * Take an investigator out of their supervisor's team.
     */
    public function unassign(int $investigatorId): void
    {
        $this->authorize('manageTeams', User::class);

        $investigator = $this->findInvestigator($investigatorId);
        $investigator->update(['supervisor_id' => null]);
        $this->forgetTeams();

        Flux::toast(variant: 'success', text: __(':name no longer has a supervisor.', ['name' => $investigator->full_name]));
    }

    /**
     * Active supervisors with their active investigators.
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
            ->with(['department', 'team' => fn ($query) => $activeInvestigators($query)->with('department')->orderBy('first_name')->orderBy('last_name')])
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

    private function findInvestigator(int $investigatorId): User
    {
        return User::query()->active()->withRole(RoleEnum::INVESTIGATOR)->findOrFail($investigatorId);
    }

    private function forgetTeams(): void
    {
        unset($this->supervisors, $this->unassigned, $this->balance, $this->metrics, $this->sortedSupervisors);
    }
}; ?>

<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl" level="1">{{ __('Teams') }}</flux:heading>
        <flux:text class="mt-1">{{ __('Place each investigator in a supervisor\'s team. Teams well above or below the fair share are flagged.') }}</flux:text>
    </div>

    {{-- Headline numbers --}}
    @php $overall = $this->metrics->overall(); @endphp
    <dl class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
        @foreach ([
            ['label' => __('Supervisors'), 'value' => $this->balance->supervisorCount],
            ['label' => __('Investigators'), 'value' => $this->balance->investigatorCount],
            ['label' => __('Fair share each'), 'value' => $this->balance->fairShareLabel()],
            ['label' => __('Without a supervisor'), 'value' => $this->unassigned->count(), 'alert' => $this->unassigned->isNotEmpty(), 'href' => '#unassigned'],
            ['label' => __('Team cases open'), 'value' => $overall['open']],
            ['label' => __('Resolution rate'), 'value' => $overall['finish_rate'] === null ? '—' : $overall['finish_rate'].'%'],
        ] as $headline)
            <div wire:key="headline-{{ $loop->index }}" class="rounded-xl border border-zinc-200 bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900">
                <dt class="text-sm text-zinc-600 dark:text-zinc-400">
                    @isset($headline['href'])
                        <a href="{{ $headline['href'] }}" class="hover:underline">{{ $headline['label'] }}</a>
                    @else
                        {{ $headline['label'] }}
                    @endisset
                </dt>
                <dd @class(['text-2xl font-semibold tabular-nums', 'text-amber-700 dark:text-amber-300' => $headline['alert'] ?? false])>{{ $headline['value'] }}</dd>
            </div>
        @endforeach
    </dl>

    {{-- Team comparison --}}
    @if ($this->supervisors->isNotEmpty())
        <flux:card class="flex flex-col gap-3">
            <div>
                <flux:heading size="lg">{{ __('Team comparison') }}</flux:heading>
                <flux:text class="mt-1 text-sm">
                    {{ __('Cases assigned to each supervisor or their investigators. Green is better than the average team, red is worse. Select a column to sort.') }}
                </flux:text>
            </div>

            <flux:table>
                <flux:table.columns>
                    @foreach ([
                        'name' => __('Team'),
                        'team_count' => __('Investigators'),
                        'total' => __('Total cases'),
                        'open' => __('Open'),
                        'open_per_investigator' => __('Open per investigator'),
                        'high' => __('High priority'),
                        'stale' => __('No update in :days days', ['days' => (int) config('pitovault.stale_case_days')]),
                        'finished' => __('Resolved or closed'),
                        'finish_rate' => __('Resolution rate'),
                    ] as $column => $heading)
                        <flux:table.column
                            wire:key="column-{{ $column }}"
                            sortable
                            :sorted="$sort === $column"
                            :direction="$direction"
                            wire:click="sortBy('{{ $column }}')"
                            :class="$column === 'name' ? 'min-w-40 whitespace-normal' : 'whitespace-normal'"
                        >{{ $heading }}</flux:table.column>
                    @endforeach
                </flux:table.columns>

                <flux:table.rows>
                    @foreach ($this->sortedSupervisors as $supervisor)
                        @php $teamMetrics = $this->metrics->forTeam($supervisor); @endphp
                        <flux:table.row wire:key="comparison-{{ $supervisor->id }}">
                            <flux:table.cell class="whitespace-normal">
                                <x-staff.user-link :user="$supervisor" class="font-medium" />
                                <span class="block text-xs text-zinc-500">{{ $supervisor->department?->name ?? __('No department') }}</span>
                            </flux:table.cell>
                            <flux:table.cell class="tabular-nums">{{ $supervisor->team_count }}</flux:table.cell>
                            <flux:table.cell><x-staff.team-metric-value :metrics="$this->metrics" metric="total" :value="$teamMetrics['total']" /></flux:table.cell>
                            <flux:table.cell><x-staff.team-metric-value :metrics="$this->metrics" metric="open" :value="$teamMetrics['open']" /></flux:table.cell>
                            <flux:table.cell><x-staff.team-metric-value :metrics="$this->metrics" metric="open_per_investigator" :value="$teamMetrics['open_per_investigator']" /></flux:table.cell>
                            <flux:table.cell><x-staff.team-metric-value :metrics="$this->metrics" metric="high" :value="$teamMetrics['high']" /></flux:table.cell>
                            <flux:table.cell><x-staff.team-metric-value :metrics="$this->metrics" metric="stale" :value="$teamMetrics['stale']" /></flux:table.cell>
                            <flux:table.cell><x-staff.team-metric-value :metrics="$this->metrics" metric="finished" :value="$teamMetrics['finished']" /></flux:table.cell>
                            <flux:table.cell><x-staff.team-metric-value :metrics="$this->metrics" metric="finish_rate" :value="$teamMetrics['finish_rate']" suffix="%" /></flux:table.cell>
                        </flux:table.row>
                    @endforeach

                    @if ($this->metrics->canCompare())
                        <flux:table.row class="bg-zinc-50 font-medium dark:bg-zinc-800/50">
                            <flux:table.cell>{{ __('Average team') }}</flux:table.cell>
                            <flux:table.cell class="tabular-nums">{{ $this->balance->fairShareLabel() }}</flux:table.cell>
                            @foreach (['total', 'open', 'open_per_investigator', 'high', 'stale', 'finished', 'finish_rate'] as $metric)
                                @php $average = $this->metrics->average($metric); @endphp
                                <flux:table.cell wire:key="average-{{ $metric }}" class="tabular-nums">
                                    {{ App\Support\TeamCaseMetrics::format($average) }}{{ $metric === 'finish_rate' && $average !== null ? '%' : '' }}
                                </flux:table.cell>
                            @endforeach
                        </flux:table.row>
                    @endif
                </flux:table.rows>
            </flux:table>
        </flux:card>
    @endif

    {{-- Unassigned investigators --}}
    <flux:card id="unassigned" class="scroll-mt-6">
        <flux:heading size="lg">{{ __('Investigators without a supervisor') }}</flux:heading>

        @if ($this->unassigned->isEmpty())
            <flux:text class="mt-2">{{ __('Every active investigator is in a team.') }}</flux:text>
        @elseif ($this->supervisors->isEmpty())
            <flux:text class="mt-2">{{ __('There are no active supervisors yet. Add a supervisor before building teams.') }}</flux:text>
        @else
            <flux:table class="mt-2">
                <flux:table.columns>
                    <flux:table.column>{{ __('Investigator') }}</flux:table.column>
                    <flux:table.column>{{ __('Department') }}</flux:table.column>
                    <flux:table.column>{{ __('Supervisor') }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->unassigned as $investigator)
                        <flux:table.row wire:key="unassigned-{{ $investigator->id }}">
                            <flux:table.cell>
                                <x-staff.user-link :user="$investigator" class="font-medium" />
                                @if ($investigator->supervisor)
                                    <div class="text-xs text-amber-600 dark:text-amber-400">
                                        {{ __(':name was deactivated', ['name' => $investigator->supervisor->full_name]) }}
                                    </div>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell>{{ $investigator->department?->name ?? '—' }}</flux:table.cell>
                            <flux:table.cell>
                                <form wire:submit="assign({{ $investigator->id }})" class="flex flex-wrap items-start gap-2">
                                    <div class="min-w-64">
                                        <flux:select wire:model="selectedSupervisor.{{ $investigator->id }}" size="sm" :placeholder="__('Choose a supervisor')">
                                            @foreach ($this->supervisors as $supervisor)
                                                <flux:select.option wire:key="option-{{ $investigator->id }}-{{ $supervisor->id }}" :value="$supervisor->id">
                                                    {{ $this->balance->optionLabel($supervisor) }}
                                                </flux:select.option>
                                            @endforeach
                                        </flux:select>
                                        <flux:error name="selectedSupervisor.{{ $investigator->id }}" />
                                    </div>
                                    <flux:button type="submit" size="sm" variant="primary">{{ __('Assign') }}</flux:button>
                                </form>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
    </flux:card>

    {{-- Supervisor teams --}}
    <div class="grid gap-5 lg:grid-cols-2">
        @foreach ($this->sortedSupervisors as $supervisor)
            @php
                $status = $this->balance->statusFor($supervisor->team_count);
                $difference = $this->balance->differenceFor($supervisor->team_count);
                $teamMetrics = $this->metrics->forTeam($supervisor);
            @endphp

            <flux:card wire:key="supervisor-{{ $supervisor->id }}" class="flex flex-col gap-4">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <flux:heading size="lg" class="truncate"><x-staff.user-link :user="$supervisor" /></flux:heading>
                        <flux:text class="text-sm">
                            {{ $supervisor->department?->name ?? __('No department') }}
                            · {{ trans_choice(':count investigator|:count investigators', $supervisor->team_count, ['count' => $supervisor->team_count]) }}
                        </flux:text>
                    </div>

                    @if ($status === App\Support\TeamBalance::TOO_MANY)
                        <flux:badge color="red" size="sm">{{ __('Too many (+:count)', ['count' => $difference]) }}</flux:badge>
                    @elseif ($status === App\Support\TeamBalance::TOO_FEW)
                        <flux:badge color="amber" size="sm">{{ __('Too few (:count)', ['count' => '−'.abs($difference)]) }}</flux:badge>
                    @else
                        <flux:badge color="green" size="sm">{{ __('Balanced') }}</flux:badge>
                    @endif
                </div>

                <dl class="grid grid-cols-2 gap-3 rounded-lg bg-zinc-50 p-3 text-sm sm:grid-cols-4 dark:bg-zinc-800/50">
                    @foreach ([
                        'total' => __('Total cases'),
                        'open' => __('Open'),
                        'stale' => __('No update in :days days', ['days' => (int) config('pitovault.stale_case_days')]),
                        'finish_rate' => __('Resolution rate'),
                    ] as $metric => $metricLabel)
                        <div wire:key="team-{{ $supervisor->id }}-{{ $metric }}">
                            <dt class="text-xs text-zinc-500">{{ $metricLabel }}</dt>
                            <dd class="text-lg font-semibold">
                                <x-staff.team-metric-value
                                    :metrics="$this->metrics"
                                    :metric="$metric"
                                    :value="$teamMetrics[$metric]"
                                    :suffix="$metric === 'finish_rate' ? '%' : ''"
                                    :show-average="true"
                                />
                            </dd>
                        </div>
                    @endforeach
                </dl>

                @if ($supervisor->team->isEmpty())
                    <flux:text class="text-sm">{{ __('No investigators yet.') }}</flux:text>
                @else
                    <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($supervisor->team as $investigator)
                            <li wire:key="member-{{ $investigator->id }}" class="flex flex-wrap items-center justify-between gap-2 py-2">
                                <div class="min-w-0">
                                    <x-staff.user-link :user="$investigator" class="text-sm font-medium" />
                                    <div class="text-xs text-zinc-500">{{ $investigator->department?->name ?? '—' }}</div>
                                </div>
                                <form wire:submit="assign({{ $investigator->id }})" class="flex items-center gap-2">
                                    @if ($this->supervisors->count() > 1)
                                        <flux:select wire:model="selectedSupervisor.{{ $investigator->id }}" size="sm" :placeholder="__('Move to…')" class="max-w-56">
                                            @foreach ($this->supervisors->where('id', '!=', $supervisor->id) as $otherSupervisor)
                                                <flux:select.option wire:key="move-{{ $investigator->id }}-{{ $otherSupervisor->id }}" :value="$otherSupervisor->id">
                                                    {{ $this->balance->optionLabel($otherSupervisor) }}
                                                </flux:select.option>
                                            @endforeach
                                        </flux:select>
                                        <flux:button type="submit" size="sm">{{ __('Move') }}</flux:button>
                                    @endif
                                    <flux:button
                                        type="button"
                                        size="sm"
                                        variant="ghost"
                                        wire:click="unassign({{ $investigator->id }})"
                                        wire:confirm="{{ __('Remove :investigator from :supervisor\'s team? Their cases stay assigned to them.', ['investigator' => $investigator->full_name, 'supervisor' => $supervisor->full_name]) }}"
                                    >{{ __('Remove') }}</flux:button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </flux:card>
        @endforeach
    </div>
</div>
