{{--
    <x-metrics.group-table :rows="$scope->teamRows()" :heading="__('Team')" />

    Performance per team or per person (MetricsScope rows). With more than one
    row, each number is green when it beats the average row and red when it
    trails it, for metrics where direction matters.
--}}
@props(['rows', 'heading'])

@use('App\Support\Metrics\MetricDirection')

@php
    $columns = [
        'received' => ['label' => __('New reports'), 'unit' => ''],
        'finished' => ['label' => __('Resolved or closed'), 'unit' => ''],
        'resolution_rate' => ['label' => __('Resolution rate'), 'unit' => '%'],
        'days_to_resolve' => ['label' => __('Median days to resolve'), 'unit' => ''],
        'open' => ['label' => __('Open now'), 'unit' => ''],
        'stale' => ['label' => __('No update in :days days', ['days' => (int) config('pitovault.stale_case_days')]), 'unit' => ''],
    ];

    $averages = [];
    foreach (array_keys($columns) as $metric) {
        $values = array_filter(array_map(fn (array $row) => $row['metrics'][$metric], $rows), fn ($value): bool => $value !== null);
        $averages[$metric] = $values === [] ? null : array_sum($values) / count($values);
    }

    $compare = count($rows) > 1;
@endphp

<div {{ $attributes->class('overflow-x-auto') }}>
    <flux:table>
        <flux:table.columns>
            <flux:table.column>{{ $heading }}</flux:table.column>
            @foreach ($columns as $metric => $column)
                <flux:table.column wire:key="group-column-{{ $metric }}" class="whitespace-normal">{{ $column['label'] }}</flux:table.column>
            @endforeach
        </flux:table.columns>

        <flux:table.rows>
            @foreach ($rows as $row)
                <flux:table.row wire:key="group-row-{{ $row['user']->id }}">
                    <flux:table.cell class="whitespace-normal">
                        @if ($row['href'])
                            <flux:link :href="$row['href']" wire:navigate class="font-medium">{{ $row['label'] }}</flux:link>
                        @else
                            <span class="font-medium">{{ $row['label'] }}</span>
                        @endif
                        <span class="block text-xs text-zinc-500">{{ $row['sublabel'] }}</span>
                    </flux:table.cell>
                    @foreach ($columns as $metric => $column)
                        @php
                            $value = $row['metrics'][$metric];
                            $standing = $compare ? MetricDirection::compare($metric, $value, $averages[$metric]) : MetricDirection::NEUTRAL;
                        @endphp
                        <flux:table.cell wire:key="group-cell-{{ $row['user']->id }}-{{ $metric }}">
                            {{-- Coloured on an inner span: the cell's own text colour would override it. --}}
                            <span @class([
                                'tabular-nums',
                                'font-medium text-green-700 dark:text-green-400' => $standing === MetricDirection::BETTER,
                                'font-medium text-red-700 dark:text-red-400' => $standing === MetricDirection::WORSE,
                            ])>
                                {{ MetricDirection::format($value) }}{{ $value === null ? '' : $column['unit'] }}
                                @if ($standing !== MetricDirection::NEUTRAL)
                                    <span class="sr-only">{{ $standing === MetricDirection::BETTER ? __('(better than average)') : __('(worse than average)') }}</span>
                                @endif
                            </span>
                        </flux:table.cell>
                    @endforeach
                </flux:table.row>
            @endforeach

            @if ($compare)
                <flux:table.row class="bg-zinc-50 font-medium dark:bg-zinc-800/50">
                    <flux:table.cell>{{ __('Average') }}</flux:table.cell>
                    @foreach ($columns as $metric => $column)
                        <flux:table.cell wire:key="group-average-{{ $metric }}" class="tabular-nums">
                            {{ MetricDirection::format($averages[$metric] === null ? null : round($averages[$metric], 1)) }}{{ $averages[$metric] === null ? '' : $column['unit'] }}
                        </flux:table.cell>
                    @endforeach
                </flux:table.row>
            @endif
        </flux:table.rows>
    </flux:table>
</div>
