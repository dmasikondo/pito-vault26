{{--
    <x-chart.bars
        :title="__('Cases by category')"
        :series="[__('Cases')]"
        :rows="[['label' => 'Fraud', 'values' => [4], 'href' => '…'], …]"
    />

    Horizontal bars, one row per item, with the value at each bar's tip.
    One series draws one bar per row; two or more draw grouped bars (e.g.
    new reports and resolved) with a legend. Rows with an href are links.
    With :shares="true" (one series) each value also shows its share of the
    total, and the data table gets a share column and a total row.
--}}
@props([
    'title',
    'description' => null,
    'series' => [],
    'rows' => [],
    'shares' => false,
    'emptyMessage' => null,
])

@php
    $seriesCount = max(1, count($series));
    $max = max(1, ...array_map(fn (array $row): int|float => max(0, ...$row['values']), $rows ?: [['values' => [0]]]));
    $isEmpty = $rows === [] || collect($rows)->every(fn (array $row): bool => array_sum($row['values']) === 0);
    $barHeight = $seriesCount === 1 ? 'h-3' : 'h-2';
    $format = fn (int|float $value): string => App\Support\Metrics\MetricDirection::format($value);
    $shares = $shares && $seriesCount === 1;
    $total = $shares ? array_sum(array_map(fn (array $row): int|float => $row['values'][0], $rows)) : 0;
    $share = fn (int|float $value): string => $total > 0 ? round($value / $total * 100).'%' : '0%';
@endphp

<x-chart.frame
    :title="$title"
    :description="$description"
    :empty="$isEmpty"
    :empty-message="$emptyMessage"
    :table="[
        'columns' => ['', ...$series, ...($shares ? [__('Share')] : [])],
        'rows' => array_map(fn (array $row): array => [$row['label'], ...array_map($format, $row['values']), ...($shares ? [$share($row['values'][0])] : [])], $rows),
        'totals' => $shares ? [__('Total'), $format($total), '100%'] : [],
    ]"
    {{ $attributes }}
>
    <ul class="flex flex-col gap-2.5">
        @foreach ($rows as $row)
            @php
                $summary = $row['label'].': '.collect($row['values'])->map(fn ($value, $index) => ($series[$index] ?? '').' '.$format($value))->join(', ').($shares ? ' ('.$share($row['values'][0]).')' : '');
                $tag = isset($row['href']) ? 'a' : 'div';
            @endphp
            <li wire:key="bar-{{ md5($title.$row['label']) }}">
                <{{ $tag }}
                    @if (isset($row['href'])) href="{{ $row['href'] }}" wire:navigate @endif
                    title="{{ $summary }}"
                    @class([
                        'group grid grid-cols-[minmax(5.5rem,11rem)_1fr] items-center gap-3 rounded-md text-sm',
                        '-mx-1 px-1 py-0.5 hover:bg-zinc-50 focus-visible:outline-2 focus-visible:outline-brand-600 dark:hover:bg-zinc-800/50' => isset($row['href']),
                    ])
                >
                    <span class="line-clamp-2 text-zinc-700 group-hover:text-zinc-900 dark:text-zinc-300 dark:group-hover:text-zinc-100">{{ $row['label'] }}</span>
                    <span class="flex flex-col gap-0.5" aria-hidden="true">
                        @foreach ($row['values'] as $index => $value)
                            <span class="flex items-center gap-2">
                                <span
                                    class="{{ $barHeight }} rounded-e"
                                    style="width: {{ $value > 0 ? max(1, round($value / $max * ($shares ? 68 : 85), 2)) : 0 }}%; background: var(--viz-series-{{ $index + 1 }})"
                                ></span>
                                <span class="text-xs whitespace-nowrap tabular-nums text-zinc-600 dark:text-zinc-400">
                                    <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $format($value) }}</span>@if ($shares) <span class="text-zinc-500">· {{ $share($value) }}</span>@endif
                                </span>
                            </span>
                        @endforeach
                    </span>
                    <span class="sr-only">{{ $summary }}</span>
                </{{ $tag }}>
            </li>
        @endforeach
    </ul>

    @if ($seriesCount > 1)
        <x-slot:legend>
            @foreach ($series as $index => $name)
                <x-chart.legend-item :slot-number="$index + 1" :label="$name" />
            @endforeach
        </x-slot:legend>
    @endif
</x-chart.frame>
