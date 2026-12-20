{{--
    <x-metrics.case-overview :scope="$this->scope" />

    Headline case numbers for a metrics scope (organisation, team or own
    cases), in two clearly separate groups: how the chosen period went,
    compared with the previous period, and where things stand today whatever
    the period. Then the trend of new reports against cases resolved or
    closed, which can be grouped by day, week or month through the page's
    `group` property.
--}}
@props(['scope'])

@php
    $metrics = $scope->caseMetrics();
    $snapshot = $metrics->snapshot();
    $trend = $metrics->trend();
    $period = $scope->period;
    $granularity = $period->granularity();
    $staleDays = (int) config('pitovault.stale_case_days');
    $tooltipLabels = collect(array_keys($trend['labels']))->mapWithKeys(function (string $key) use ($granularity): array {
        $start = Carbon\CarbonImmutable::createFromFormat('!Y-m-d', $key);

        return [$key => match ($granularity) {
            'day' => $start->format('D j M Y'),
            'week' => __('Week of :date', ['date' => $start->format('j M Y')]),
            default => $start->format('F Y'),
        }];
    })->all();
@endphp

<div class="flex flex-col gap-6">
    {{-- ── Over the period ──────────────────────────────────────────── --}}
    <section aria-labelledby="kpi-period-heading" class="flex flex-col gap-3">
        <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
            <flux:heading size="sm" level="3" id="kpi-period-heading" class="flex items-center gap-1.5">
                <flux:icon.calendar-days variant="micro" class="size-4 text-zinc-400" aria-hidden="true" />
                {{ __('Reporting performance') }}
            </flux:heading>
            <flux:text class="text-xs">{{ $period->label() }} · {{ __('compared with :previous', ['previous' => $period->previous()->label()]) }}</flux:text>
        </div>
        <div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5">
            <x-metrics.stat
                :label="__('New reports')"
                metric="received"
                :comparison="$metrics->compare('received')"
                :href="$scope->reportsUrl()"
                :hint="__('Reports submitted during the period. More or fewer is shown as activity, not as better or worse.')"
            />
            <x-metrics.stat
                :label="__('Resolved or closed')"
                metric="finished"
                :comparison="$metrics->compare('finished')"
                :hint="__('Cases that moved to Resolved or Closed during the period, each counted once, whenever they were submitted.')"
            />
            <x-metrics.stat
                :label="__('Resolution rate')"
                metric="resolution_rate"
                unit="%"
                :comparison="$metrics->compare('resolution_rate')"
                :hint="__('Resolved or closed in the period divided by new reports in the period. It can pass 100% when older cases are cleared. Changes are in percentage points.')"
            />
            <x-metrics.stat
                :label="__('Median days to resolve')"
                metric="days_to_resolve"
                :comparison="$metrics->compare('days_to_resolve')"
                :hint="__('From submission to Resolved or Closed, for cases finished in the period. Fewer days is better. Shows — when nothing was finished.')"
            />
            <x-metrics.stat
                :label="__('Median days to pick up')"
                metric="days_to_pick_up"
                :comparison="$metrics->compare('days_to_pick_up')"
                :hint="__('From submission to a case handler opening the report (status Received), for cases picked up in the period. Fewer days is better.')"
                class="col-span-2 md:col-span-1"
            />
        </div>
    </section>

    {{-- ── Right now ────────────────────────────────────────────────── --}}
    <section aria-labelledby="kpi-now-heading" class="flex flex-col gap-3">
        <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
            <flux:heading size="sm" level="3" id="kpi-now-heading" class="flex items-center gap-1.5">
                <flux:icon.signal variant="micro" class="size-4 text-zinc-400" aria-hidden="true" />
                {{ __('Current position') }}
            </flux:heading>
            <flux:text class="text-xs">{{ __('As of today, whatever period is chosen') }}</flux:text>
        </div>
        <div class="grid grid-cols-3 gap-3">
            <x-metrics.stat :label="__('Open')" :value="$snapshot['open']" :href="$scope->reportsUrl(['status' => 'open'], withPeriod: false)"
                :hint="__('Cases not yet resolved or closed.')" />
            <x-metrics.stat :label="__('High priority')" :value="$snapshot['high']" :href="$scope->reportsUrl(['status' => 'open', 'priority' => 3], withPeriod: false)"
                :hint="__('Open cases with high priority.')" :tone="$snapshot['high'] > 0 ? 'amber' : null" />
            <x-metrics.stat
                :label="App\Enums\CaseScopeEnum::STALE->label()"
                :value="$snapshot['stale']"
                :href="$scope->reportsUrl(['status' => 'stale'], withPeriod: false)"
                :hint="__('Open cases whose status has not changed in :days days.', ['days' => $staleDays])"
                :tone="$snapshot['stale'] > 0 ? 'amber' : null"
            />
        </div>
    </section>

    {{-- ── Trend ────────────────────────────────────────────────────── --}}
    <div class="relative rounded-xl border border-zinc-200 bg-white p-4 sm:p-5 print:border-zinc-300 dark:border-zinc-700 dark:bg-zinc-900">
        @if (count($period->groupings()) > 1)
            <div class="mb-3 flex sm:absolute sm:end-5 sm:top-5 sm:mb-0 print:hidden" role="group" aria-label="{{ __('Group the trend by') }}">
                <div class="inline-flex rounded-lg border border-zinc-200 p-0.5 dark:border-zinc-700">
                    @foreach ($period->groupings() as $option)
                        <button
                            type="button"
                            wire:key="grouping-{{ $option }}"
                            wire:click="$set('group', '{{ $option }}')"
                            aria-pressed="{{ $granularity === $option ? 'true' : 'false' }}"
                            @class([
                                'rounded-md px-2.5 py-1 text-xs font-medium transition focus-visible:outline-2 focus-visible:outline-brand-600',
                                'bg-zinc-100 text-zinc-900 dark:bg-zinc-700 dark:text-white' => $granularity === $option,
                                'text-zinc-500 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white' => $granularity !== $option,
                            ])
                        >{{ App\Support\Metrics\Period::groupingLabel($option) }}</button>
                    @endforeach
                </div>
            </div>
        @endif

        <x-chart.trend
            :class="count($period->groupings()) > 1 ? 'sm:[&>figcaption]:pe-44' : ''"
            :title="__('New reports and resolved over time')"
            :description="__('Reports received and cases resolved or closed per :unit. The two lines count different cases: a case resolved on a day was usually received earlier.', ['unit' => match ($granularity) { 'day' => __('day'), 'week' => __('week'), 'month' => __('month') }])"
            :labels="$trend['labels']"
            :tooltip-labels="$tooltipLabels"
            :y-label="__('Cases')"
            :series="[
                ['name' => __('New reports'), 'values' => $trend['received']],
                ['name' => __('Resolved or closed'), 'values' => $trend['finished']],
            ]"
            :empty-message="__('No new reports and nothing resolved in this period.')"
        />
    </div>
</div>
