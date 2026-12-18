{{--
    <x-metrics.case-breakdowns :scope="$this->scope" :dimensions="[MetricDimensionEnum::STATUS, MetricDimensionEnum::CATEGORY]" />

    New reports (submitted in the period) broken down by each given dimension: status
    as a donut (parts of one whole, colours fixed per status), the rest as
    bars. Every part links to the reports list showing those cases.
--}}
@props(['scope', 'dimensions'])

@use('App\Enums\MetricDimensionEnum')
@use('App\Enums\ReportStatusEnum')

@php
    $metrics = $scope->caseMetrics();
    $statusSlots = array_flip(array_map(fn (ReportStatusEnum $status): string => $status->value, ReportStatusEnum::cases()));
    $empty = __('No new reports in this period.');
@endphp

<div class="grid gap-4 lg:grid-cols-2">
    @foreach ($dimensions as $dimension)
        @php $rows = $metrics->breakdown($dimension); @endphp
        <div wire:key="breakdown-{{ $dimension->value }}" class="rounded-xl border border-zinc-200 bg-white p-4 sm:p-5 print:border-zinc-300 dark:border-zinc-700 dark:bg-zinc-900">
            @if ($dimension === MetricDimensionEnum::STATUS)
                <x-chart.donut
                    :title="__('New reports by current status')"
                    :description="__('Reports submitted in the period, by the status they have today. Select a status to open those cases.')"
                    :segments="array_map(fn (array $row): array => [
                        'label' => $row['label'],
                        'value' => $row['count'],
                        'slot' => ($statusSlots[$row['value']] ?? 7) + 1,
                        'href' => $row['filter'] ? $scope->reportsUrl($row['filter']) : null,
                    ], $rows)"
                    :total-label="__('cases')"
                    :empty-message="$empty"
                />
            @else
                <x-chart.bars
                    :title="__('New reports by :dimension', ['dimension' => mb_strtolower($dimension->label())])"
                    :description="$dimension->fixedOrder() === null ? __('Most first. Select a row to open those cases.') : __('Select a row to open those cases.')"
                    :series="[__('Cases')]"
                    :shares="true"
                    :rows="array_map(fn (array $row): array => [
                        'label' => $row['label'],
                        'values' => [$row['count']],
                        'href' => $row['filter'] ? $scope->reportsUrl($row['filter']) : null,
                    ], $rows)"
                    :empty-message="$empty"
                />
            @endif
        </div>
    @endforeach
</div>
