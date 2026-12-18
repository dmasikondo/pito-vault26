<?php

use App\Enums\MetricDimensionEnum;
use App\Models\Report;
use App\Support\Metrics\MetricsScope;
use App\Support\Metrics\Period;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Metrics')] class extends Component {
    /** A Period preset, or "custom" with from/to. */
    #[Url]
    public string $period = Period::DEFAULT_PRESET;

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    /** How the trend is grouped: day, week or month; empty picks one from the period's length. */
    #[Url]
    public string $group = '';

    /** Administrators' tab: overview | reports | teams | staff. */
    #[Url]
    public string $view = 'overview';

    private const VIEWS = ['overview', 'reports', 'teams', 'staff'];

    public function mount(): void
    {
        $this->authorize('viewAny', Report::class);

        if (! in_array($this->view, self::VIEWS, true)) {
            $this->view = 'overview';
        }
    }

    /**
     * Choosing "Custom range" starts from the range already on screen, so the
     * date fields are never blank.
     */
    public function updatedPeriod(): void
    {
        if ($this->period === 'custom' && ($this->from === '' || $this->to === '')) {
            ['from' => $this->from, 'to' => $this->to] = Period::preset(Period::DEFAULT_PRESET)->rangeParams();
        }

        if ($this->period !== 'custom') {
            $this->from = '';
            $this->to = '';
        }

        $this->keepGroupingIfItFits();
    }

    public function updatedFrom(): void
    {
        $this->keepGroupingIfItFits();
    }

    public function updatedTo(): void
    {
        $this->keepGroupingIfItFits();
    }

    /**
     * A grouping chosen for one period is dropped when the new period is too
     * short or too long for it, so the URL never claims a grouping the chart
     * is not using.
     */
    private function keepGroupingIfItFits(): void
    {
        unset($this->range, $this->scope);

        if (! in_array($this->group, Period::fromInput($this->period, $this->from, $this->to)->groupings(), true)) {
            $this->group = '';
        }
    }

    public function showView(string $view): void
    {
        $this->view = in_array($view, self::VIEWS, true) ? $view : 'overview';
    }

    #[Computed]
    public function range(): Period
    {
        return Period::fromInput($this->period, $this->from, $this->to)->groupedBy($this->group ?: null);
    }

    #[Computed]
    public function scope(): MetricsScope
    {
        return new MetricsScope(auth()->user(), $this->range);
    }

    /**
     * New reports vs resolved bars for teams or people, leaving out those with
     * nothing in the period (they still appear in the table).
     *
     * @param  array<int, array{label: string, href: ?string, metrics: array<string, int|float|null>}>  $rows
     * @return array<int, array{label: string, values: array<int, int>, href: ?string}>
     */
    public function activityBars(array $rows): array
    {
        return array_values(array_map(
            fn (array $row): array => [
                'label' => $row['label'],
                'values' => [$row['metrics']['received'], $row['metrics']['finished']],
                'href' => $row['href'],
            ],
            array_filter($rows, fn (array $row): bool => $row['metrics']['received'] > 0 || $row['metrics']['finished'] > 0),
        ));
    }

    /**
     * The CSV downloads this person may take, by section key.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function exports(): array
    {
        return match ($this->scope->level) {
            MetricsScope::ORGANISATION => ['overview' => __('Cases overview'), 'reports' => __('New reports breakdown'), 'teams' => __('Team performance'), 'staff' => __('Staff')],
            MetricsScope::TEAM => ['overview' => __('Team cases overview'), 'members' => __('Team members'), 'reports' => __('New reports breakdown')],
            default => ['overview' => __('Your performance'), 'reports' => __('New reports breakdown')],
        };
    }

    /**
     * A CSV download for one section, over the period on screen.
     */
    public function exportUrl(string $section): string
    {
        return route('staff.metrics.export', ['section' => $section, ...$this->range->queryParams()]);
    }
}; ?>

{{-- Printing opens every "Show data" table, since a closed <details> never prints. --}}
<div class="flex flex-col gap-6" x-data x-on:beforeprint.window="$root.querySelectorAll('.viz details').forEach((details) => details.open = true)">
    @php
        $scope = $this->scope;
        $isOrganisation = $scope->level === App\Support\Metrics\MetricsScope::ORGANISATION;
        $tabs = [
            'overview' => ['label' => __('Overview'), 'icon' => 'squares-2x2'],
            'reports' => ['label' => __('Reports'), 'icon' => 'document-text'],
            'teams' => ['label' => __('Teams'), 'icon' => 'user-group'],
            'staff' => ['label' => __('Staff'), 'icon' => 'users'],
        ];
        $staleDays = (int) config('pitovault.stale_case_days');
        $definitions = [
            __('New reports') => __('Every report submitted during the period, whatever its status now. (The status "Received" means a case handler has opened the report.)'),
            __('Resolved or closed') => __('Cases that moved to Resolved or Closed during the period, each counted once even if reopened, whenever they were submitted.'),
            __('Resolution rate') => __('Resolved or closed divided by new reports in the same period. It measures throughput, not the share of this period\'s reports that were finished, so it can pass 100% when older cases are cleared. Its change is shown in percentage points (pts).'),
            __('Median days') => __('The middle value, so one very slow case does not distort it. Shown as — when no case was resolved or picked up in the period; never counted as zero.'),
            __('Current position') => __('Open, high-priority and stale counts as they stand today, whatever period is chosen. They are not compared with the previous period.'),
            __('New reports by current status') => __('Reports submitted in the period, grouped by the status they have today.'),
            __('Compared with') => __('The previous week, month, quarter or year for those periods; otherwise the same number of days just before.'),
            __('Colours and words') => __('Improved and Declined (green and red) appear only where a measure has a better direction. New reports are shown as more or less activity, never as good or bad.'),
            __('Operational insights') => __('Statements worked out from these same numbers. They describe, they do not explain causes or forecast.'),
        ];
    @endphp

    {{-- ── Print-only heading ───────────────────────────────────────── --}}
    <div class="hidden border-b border-zinc-300 pb-3 print:block">
        <p class="text-sm font-semibold">{{ config('app.name') }} — {{ __('Metrics report') }}</p>
        <p class="mt-1 text-sm">{{ $scope->title() }}{{ $isOrganisation ? ' · '.$tabs[$view]['label'] : '' }}</p>
        <p class="text-sm">{{ __('Period: :period · compared with :previous', ['period' => $this->range->label(), 'previous' => $this->range->previous()->label()]) }}</p>
        <p class="mt-1 text-xs text-zinc-500">{{ __('Printed :date by :name', ['date' => now()->format('j M Y, H:i'), 'name' => auth()->user()->full_name]) }} · {{ __('Aggregate figures only; no report content.') }}</p>
    </div>

    {{-- ── Header and reporting controls ────────────────────────────── --}}
    <div class="flex flex-col gap-4 print:hidden">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0 max-w-3xl">
                <flux:heading size="xl" level="1">{{ __('Metrics') }}</flux:heading>
                <flux:text class="mt-1">{{ __('Monitor organisational reporting activity, investigation performance and operational trends.') }}</flux:text>
            </div>
            <div class="flex items-center gap-2">
                <flux:modal.trigger name="metrics-definitions">
                    <flux:button size="sm" variant="ghost" icon="information-circle">{{ __('How these numbers are counted') }}</flux:button>
                </flux:modal.trigger>
            </div>
        </div>

        <div class="flex flex-col gap-3 rounded-xl border border-zinc-200 bg-white p-3 sm:p-4 dark:border-zinc-700 dark:bg-zinc-900">
            <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
                <flux:badge size="sm" color="zinc" icon="building-office-2">{{ $scope->title() }}</flux:badge>
                <span class="font-medium text-zinc-900 dark:text-white">{{ $this->range->label() }}</span>
                <span class="text-zinc-500 dark:text-zinc-400">{{ __('compared with :previous', ['previous' => $this->range->previous()->label()]) }}</span>
                <span class="sr-only" role="status" wire:loading wire:target="period,from,to,group,showView">{{ __('Updating the figures…') }}</span>
                <flux:icon.arrow-path variant="micro" class="size-4 animate-spin text-zinc-400" wire:loading wire:target="period,from,to,group,showView" aria-hidden="true" />
            </div>

            <div class="flex flex-wrap items-end gap-2">
                <div class="w-full sm:w-44">
                    <flux:select wire:model.live="period" size="sm" :label="__('Reporting period')">
                        @foreach (App\Support\Metrics\Period::PRESETS as $preset)
                            <flux:select.option wire:key="preset-{{ $preset }}" :value="$preset">{{ App\Support\Metrics\Period::presetLabel($preset) }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>

                @if ($period === 'custom')
                    <div class="grid w-full grid-cols-2 gap-2 sm:flex sm:w-auto">
                        <flux:input type="date" wire:model.live.blur="from" size="sm" class="sm:w-40" :label="__('From')" :max="$to ?: null" />
                        <flux:input type="date" wire:model.live.blur="to" size="sm" class="sm:w-40" :label="__('To')" :min="$from ?: null" />
                    </div>
                @endif

                <div class="ms-auto flex flex-wrap items-center gap-2 max-sm:w-full">
                    <flux:dropdown position="bottom" align="end">
                        <flux:button size="sm" icon="arrow-down-tray" icon:trailing="chevron-down" class="max-sm:flex-1">{{ __('Export CSV') }}</flux:button>
                        <flux:menu>
                            <flux:menu.heading>{{ __(':period, as on screen', ['period' => $this->range->label()]) }}</flux:menu.heading>
                            @foreach ($this->exports as $section => $sectionLabel)
                                <flux:menu.item wire:key="export-{{ $section }}" icon="table-cells" :href="$this->exportUrl($section)">{{ $sectionLabel }}</flux:menu.item>
                            @endforeach
                        </flux:menu>
                    </flux:dropdown>
                    <flux:button size="sm" icon="printer" x-on:click="window.print()" class="max-sm:flex-1">{{ __('Print') }}</flux:button>
                </div>
            </div>
        </div>
    </div>

    {{-- ── Sections ─────────────────────────────────────────────────── --}}
    @if ($isOrganisation)
        <nav aria-label="{{ __('Metrics sections') }}" class="-mx-1 flex gap-1 overflow-x-auto border-b border-zinc-200 px-1 print:hidden dark:border-zinc-700">
            @foreach ($tabs as $tab => $tabInfo)
                <a
                    wire:key="tab-{{ $tab }}"
                    href="{{ route('staff.metrics', ['view' => $tab, ...$this->range->queryParams()]) }}"
                    wire:click.prevent="showView('{{ $tab }}')"
                    @if ($view === $tab) aria-current="page" @endif
                    @class([
                        '-mb-px flex shrink-0 items-center gap-1.5 border-b-2 px-3 py-2 text-sm whitespace-nowrap transition focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand-600',
                        'border-brand-600 font-medium text-zinc-900 dark:border-brand-400 dark:text-white' => $view === $tab,
                        'border-transparent text-zinc-600 hover:border-zinc-300 hover:text-zinc-900 dark:text-zinc-400 dark:hover:border-zinc-600 dark:hover:text-white' => $view !== $tab,
                    ])
                >
                    <flux:icon :name="$tabInfo['icon']" variant="micro" class="size-4" aria-hidden="true" />
                    {{ $tabInfo['label'] }}
                </a>
            @endforeach
        </nav>
    @endif

    <div class="flex flex-col gap-8 transition-opacity" wire:loading.class="opacity-50" wire:target="period,from,to,group,showView">
        {{-- ── Administrators ─────────────────────────────────────────── --}}
        @if ($isOrganisation)
            @if ($view === 'overview')
                <x-metrics.section :title="__('Cases')" :export="$this->exportUrl('overview')">
                    <x-metrics.case-overview :scope="$scope" />
                </x-metrics.section>

                <x-metrics.section :title="__('Operational insights')" :description="__('What these figures say, worked out from the same numbers.')">
                    <x-metrics.insights :items="$scope->insights()" />
                </x-metrics.section>

                <x-metrics.section
                    :title="__('What came in')"
                    :description="__('Understand the volume, current status and categories of reports received during the selected period.')"
                    :export="$this->exportUrl('reports')"
                >
                    <x-metrics.case-breakdowns :scope="$scope" :dimensions="[MetricDimensionEnum::STATUS, MetricDimensionEnum::CATEGORY]" />
                </x-metrics.section>
            @elseif ($view === 'reports')
                <x-metrics.section
                    :title="__('New reports')"
                    :description="__('Every report submitted in the period. Select a bar or a status to open those cases.')"
                    :export="$this->exportUrl('reports')"
                >
                    <x-metrics.case-breakdowns
                        :scope="$scope"
                        :dimensions="[MetricDimensionEnum::STATUS, MetricDimensionEnum::CATEGORY, MetricDimensionEnum::PRIORITY, MetricDimensionEnum::DEPARTMENT]"
                    />
                </x-metrics.section>
            @elseif ($view === 'teams')
                @php $teamRows = $scope->teamRows(); @endphp
                <x-metrics.section
                    :title="__('Team performance')"
                    :description="__('Cases held by each supervisor and the investigators in their team. Green beats the average team, red trails it.')"
                    :export="$this->exportUrl('teams')"
                >
                    @if ($teamRows === [])
                        <flux:text>{{ __('There are no active supervisors yet.') }}</flux:text>
                    @else
                        <flux:card>
                            <x-chart.bars
                                :title="__('New reports and resolved per team')"
                                :series="[__('New reports'), __('Resolved or closed')]"
                                :rows="$this->activityBars($teamRows)"
                                :empty-message="__('No team had new reports or resolved cases in this period.')"
                            />
                        </flux:card>
                        <flux:card>
                            <x-metrics.group-table :rows="$teamRows" :heading="__('Team')" />
                        </flux:card>
                    @endif
                </x-metrics.section>
            @else
                @php
                    $staff = $scope->staffMetrics();
                    $totals = $staff->totals();
                    $activity = $staff->activity();
                @endphp
                <x-metrics.section :title="__('Staff')" :export="$this->exportUrl('staff')">
                    <div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
                        <x-metrics.stat :label="__('Active staff')" :value="$totals['active']" :href="route('staff.users.index')" />
                        <x-metrics.stat :label="__('Deactivated')" :value="$totals['inactive']" />
                        <x-metrics.stat :label="__('Last signed in this period')" :value="$activity['signed_in']" :hint="__('Staff whose most recent sign-in falls in the period.')" />
                        <x-metrics.stat :label="__('Never signed in')" :value="$activity['never_signed_in']" :hint="__('Active accounts that have not signed in yet.')" />
                        <x-metrics.stat :label="__('New accounts')" :value="$activity['new_accounts']" :hint="__('Accounts created in the period.')" />
                        <x-metrics.stat
                            :label="__('Investigators without a supervisor')"
                            :value="$activity['without_supervisor']"
                            :href="route('staff.teams.index').'#unassigned'"
                            :class="$activity['without_supervisor'] > 0 ? 'ring-1 ring-amber-400' : ''"
                        />
                    </div>

                    <div class="grid gap-4 lg:grid-cols-3">
                        <flux:card>
                            <x-chart.donut
                                :title="__('Accounts by status')"
                                :segments="[
                                    ['label' => __('Active'), 'value' => $totals['active'], 'slot' => 1],
                                    ['label' => __('Deactivated'), 'value' => $totals['inactive'], 'slot' => 2],
                                ]"
                                :total-label="__('accounts')"
                            />
                        </flux:card>
                        <flux:card>
                            <x-chart.bars
                                :title="__('Active staff by role')"
                                :series="[__('Staff')]"
                                :rows="array_map(fn (array $row): array => [
                                    'label' => $row['label'],
                                    'values' => [$row['count']],
                                    'href' => route('staff.users.index', ['role' => $row['role']->value]),
                                ], $staff->byRole())"
                            />
                        </flux:card>
                        <flux:card>
                            <x-chart.bars
                                :title="__('Active staff by department')"
                                :series="[__('Staff')]"
                                :rows="array_map(fn (array $row): array => ['label' => $row['label'], 'values' => [$row['count']]], $staff->byDepartment())"
                            />
                        </flux:card>
                    </div>
                </x-metrics.section>
            @endif

        {{-- ── Team supervisors ───────────────────────────────────────── --}}
        @elseif ($scope->level === App\Support\Metrics\MetricsScope::TEAM)
            @php $memberRows = $scope->memberRows(); @endphp
            <x-metrics.section :title="__('Team cases')" :export="$this->exportUrl('overview')">
                <x-metrics.case-overview :scope="$scope" />
            </x-metrics.section>

            <x-metrics.section :title="__('Operational insights')" :description="__('What these figures say, worked out from the same numbers.')">
                <x-metrics.insights :items="$scope->insights()" />
            </x-metrics.section>

            <x-metrics.section
                :title="__('Team members')"
                :description="__('You and each investigator in your team. Green beats the team average, red trails it.')"
                :export="$this->exportUrl('members')"
            >
                <flux:card>
                    <x-chart.bars
                        :title="__('New reports and resolved per person')"
                        :series="[__('New reports'), __('Resolved or closed')]"
                        :rows="$this->activityBars($memberRows)"
                        :description="__('People with no new reports or resolved cases in the period are listed in the table below.')"
                        :empty-message="__('Nobody in your team had new reports or resolved cases in this period.')"
                    />
                </flux:card>
                <flux:card>
                    <x-metrics.group-table :rows="$memberRows" :heading="__('Person')" />
                </flux:card>
            </x-metrics.section>

            <x-metrics.section :title="__('What came in')" :export="$this->exportUrl('reports')">
                <x-metrics.case-breakdowns :scope="$scope" :dimensions="[MetricDimensionEnum::STATUS, MetricDimensionEnum::CATEGORY]" />
            </x-metrics.section>

        {{-- ── Investigators ──────────────────────────────────────────── --}}
        @else
            @php $resolveTimes = $scope->resolveTimeComparison(); @endphp
            <x-metrics.section :title="__('Your performance')" :export="$this->exportUrl('overview')">
                <x-metrics.case-overview :scope="$scope" />
            </x-metrics.section>

            <x-metrics.section :title="__('Operational insights')" :description="__('What these figures say, worked out from the same numbers.')">
                <x-metrics.insights :items="$scope->insights()" />
            </x-metrics.section>

            <x-metrics.section
                :title="__('How your resolution time compares')"
                :description="__('Median days from submission to resolved or closed, for cases finished in this period. Lower is faster.')"
            >
                <flux:card>
                    <x-chart.bars
                        :title="__('Median days to resolve')"
                        :series="[__('Days')]"
                        :rows="array_values(array_filter([
                            ['label' => __('You'), 'values' => [$resolveTimes['you'] ?? 0], 'shown' => $resolveTimes['you'] !== null],
                            ['label' => __('Your team'), 'values' => [$resolveTimes['team'] ?? 0], 'shown' => $resolveTimes['team'] !== null],
                            ['label' => __('Whole organisation'), 'values' => [$resolveTimes['organisation'] ?? 0], 'shown' => $resolveTimes['organisation'] !== null],
                        ], fn (array $row): bool => $row['shown']))"
                        :empty-message="__('No cases were resolved or closed in this period.')"
                    />
                </flux:card>
            </x-metrics.section>

            <x-metrics.section :title="__('Your cases')" :export="$this->exportUrl('reports')">
                <x-metrics.case-breakdowns :scope="$scope" :dimensions="[MetricDimensionEnum::STATUS, MetricDimensionEnum::CATEGORY]" />
            </x-metrics.section>
        @endif
    </div>

    {{-- ── Definitions: a dialog on screen, printed at the end ───────── --}}
    <section class="hidden break-before-page print:block" aria-label="{{ __('How these numbers are counted') }}">
        <h2 class="mb-2 text-base font-semibold">{{ __('How these numbers are counted') }}</h2>
        <dl class="flex flex-col gap-1.5 text-xs">
            @foreach ($definitions as $term => $meaning)
                <div><dt class="inline font-semibold">{{ $term }}:</dt> <dd class="inline">{{ $meaning }}</dd></div>
            @endforeach
        </dl>
    </section>

    <flux:modal name="metrics-definitions" class="w-[calc(100vw-2rem)] max-w-2xl">
        <div class="flex flex-col gap-4">
            <flux:heading size="lg">{{ __('How these numbers are counted') }}</flux:heading>
            <dl class="flex max-h-[65vh] flex-col divide-y divide-zinc-100 overflow-y-auto text-sm dark:divide-zinc-800">
                @foreach ($definitions as $term => $meaning)
                    <div class="py-2.5">
                        <dt class="font-medium text-zinc-900 dark:text-white">{{ $term }}</dt>
                        <dd class="mt-0.5 text-zinc-600 dark:text-zinc-400">{{ $meaning }}</dd>
                    </div>
                @endforeach
            </dl>
            <div class="flex justify-end">
                <flux:modal.close><flux:button variant="primary">{{ __('Close') }}</flux:button></flux:modal.close>
            </div>
        </div>
    </flux:modal>
</div>

