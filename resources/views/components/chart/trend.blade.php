{{--
    <x-chart.trend
        :title="__('New reports and resolved')"
        :labels="['2026-11-01' => '1 Nov', …]"
        :series="[['name' => __('New reports'), 'values' => [1, 0, …]], ['name' => __('Resolved or closed'), 'values' => […]]]"
    />

    Change over time: one 2px line per series across the period's buckets,
    a light wash under the first, end markers with the latest value, and a
    hover crosshair with a tooltip giving every series' exact value for that
    bucket. A legend always names the series, and the data table repeats the
    numbers with a total row.

    tooltipLabels (same keys as labels) gives fuller names for the tooltip and
    table, e.g. "Week of 3 Nov 2026"; yLabel names the vertical axis.
--}}
@props([
    'title',
    'description' => null,
    'labels' => [],
    'tooltipLabels' => [],
    'series' => [],
    'yLabel' => null,
    'emptyMessage' => null,
])

@php
    $keys = array_keys($labels);
    $count = count($keys);
    $highest = max(0, ...array_merge([0], ...array_map(fn (array $line): array => $line['values'], $series)));
    $isEmpty = $count === 0 || $highest === 0;

    // A clean, even top for the axis (so the middle tick is whole too), and at least 4 so small counts read as whole numbers.
    $magnitude = 10 ** max(0, floor(log10(max(1, $highest))));
    $axisMax = max(4, collect([1, 2, 4, 6, 8, 10])->map(fn ($step) => $step * $magnitude)->first(fn ($candidate) => $candidate >= $highest));
    $ticks = [0, $axisMax / 2, $axisMax];

    $fullLabel = fn (string $key): string => $tooltipLabels[$key] ?? $labels[$key];

    /*
     * The drawing for one shape of chart. It is drawn twice: wide and shallow
     * for tablets and up, so text stays near its normal size when it fills a
     * card, and compact for phones, with fewer date labels.
     */
    $layout = function (int $width, int $height, int $left, int $right, int $maxLabels) use ($count, $series, $axisMax, $yLabel, $keys, $fullLabel): array {
        $top = $yLabel ? 28 : 14;
        $bottom = 30;
        $plotWidth = $width - $left - $right;
        $plotHeight = $height - $top - $bottom;
        $x = fn (int $index): float => round($left + ($count === 1 ? $plotWidth / 2 : $index * $plotWidth / max(1, $count - 1)), 2);
        $y = fn (int|float $value): float => round($top + $plotHeight - ($value / $axisMax * $plotHeight), 2);

        // Counted back from the last bucket, so the final label is always shown and never crowds its neighbour.
        $labelEvery = max(1, (int) ceil($count / $maxLabels));
        $endValues = array_map(fn (array $line) => end($line['values']), $series);

        return [
            'width' => $width,
            'height' => $height,
            'left' => $left,
            'right' => $right,
            'top' => $top,
            'plotHeight' => $plotHeight,
            'x' => $x,
            'y' => $y,
            'showLabel' => fn (int $index): bool => ($count - 1 - $index) % $labelEvery === 0,
            'columnWidth' => $count > 1 ? $plotWidth / ($count - 1) : $plotWidth,
            // End labels only when the lines finish far enough apart to tell which is which.
            'endLabelsFit' => count($series) < 2 || abs($y($endValues[0]) - $y($endValues[1])) >= 14,
            // What the hover layer needs for each bucket: where it sits and every series' value.
            'points' => array_map(fn (int $index): array => [
                'label' => $fullLabel($keys[$index]),
                'x' => $x($index),
                'left' => round($x($index) / $width * 100, 2),
                'y' => array_map(fn (array $line): float => $y($line['values'][$index]), $series),
                'v' => array_map(fn (array $line): int|float => $line['values'][$index], $series),
            ], $count > 0 ? range(0, $count - 1) : []),
        ];
    };

    $layouts = $isEmpty ? [] : [
        'wide' => ['class' => 'hidden sm:block', ...$layout(960, 260, 40, 44, 8)],
        'compact' => ['class' => 'sm:hidden', ...$layout(360, 230, 30, 28, 4)],
    ];
@endphp

<x-chart.frame
    :title="$title"
    :description="$description"
    :empty="$isEmpty"
    :empty-message="$emptyMessage"
    :table="[
        'columns' => ['', ...array_column($series, 'name')],
        'rows' => array_map(fn (int $index): array => [$fullLabel($keys[$index]), ...array_map(fn (array $line): string => (string) $line['values'][$index], $series)], $count > 0 ? range(0, $count - 1) : []),
        'totals' => [__('Total'), ...array_map(fn (array $line): string => (string) array_sum($line['values']), $series)],
    ]"
    {{ $attributes }}
>
    @foreach ($layouts as $shape => $chart)
        @php
            ['x' => $x, 'y' => $y, 'width' => $width, 'height' => $height, 'left' => $left, 'right' => $right, 'top' => $top, 'plotHeight' => $plotHeight] = $chart;
        @endphp
        <div wire:key="trend-{{ $shape }}-{{ md5($title.json_encode($chart['points'])) }}" class="relative {{ $chart['class'] }}" x-data="{ active: null, points: @js($chart['points']) }" x-on:mouseleave="active = null">
            <svg viewBox="0 0 {{ $width }} {{ $height }}" class="h-auto w-full" role="img" aria-label="{{ $title }}">
                @if ($yLabel)
                    <text x="2" y="10" class="fill-[var(--viz-text-muted)] text-[11px]">{{ $yLabel }}</text>
                @endif

                {{-- Gridlines and y-axis ticks --}}
                @foreach ($ticks as $tick)
                    <line x1="{{ $left }}" x2="{{ $width - $right }}" y1="{{ $y($tick) }}" y2="{{ $y($tick) }}" stroke="var(--viz-grid)" stroke-width="1" />
                    <text x="{{ $left - 8 }}" y="{{ $y($tick) }}" text-anchor="end" dominant-baseline="central" class="fill-[var(--viz-text-muted)] text-[11px] tabular-nums">{{ App\Support\Metrics\MetricDirection::format($tick) }}</text>
                @endforeach

                {{-- X-axis labels, thinned so they never collide --}}
                @foreach ($keys as $index => $key)
                    @if ($chart['showLabel']($index))
                        <text x="{{ $x($index) }}" y="{{ $height - 10 }}" text-anchor="middle" class="fill-[var(--viz-text-muted)] text-[11px]">{{ $labels[$key] }}</text>
                    @endif
                @endforeach

                {{-- A wash under the first series, then every line --}}
                @foreach ($series as $seriesIndex => $line)
                    @php
                        $points = collect($line['values'])->map(fn ($value, $index) => $x($index).','.$y($value))->join(' ');
                    @endphp
                    @if ($seriesIndex === 0 && $count > 1)
                        <polygon points="{{ $x(0) }},{{ $y(0) }} {{ $points }} {{ $x($count - 1) }},{{ $y(0) }}" fill="var(--viz-series-1)" fill-opacity="0.1" />
                    @endif
                    <polyline points="{{ $points }}" fill="none" stroke="var(--viz-series-{{ $seriesIndex + 1 }})" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" />
                @endforeach

                {{-- End markers (with a surface ring) and their latest values --}}
                @foreach ($series as $seriesIndex => $line)
                    @php $last = end($line['values']); @endphp
                    <circle cx="{{ $x($count - 1) }}" cy="{{ $y($last) }}" r="4" fill="var(--viz-series-{{ $seriesIndex + 1 }})" stroke="var(--viz-surface)" stroke-width="2" />
                    @if ($chart['endLabelsFit'])
                        <text x="{{ $x($count - 1) + 9 }}" y="{{ $y($last) }}" dominant-baseline="central" class="fill-[var(--viz-text)] text-[11px] font-medium tabular-nums">{{ $last }}</text>
                    @endif
                @endforeach

                {{-- Crosshair and the hovered bucket's markers --}}
                <g x-show="points[active]" x-cloak class="print:hidden">
                    <line x-bind:x1="points[active]?.x" x-bind:x2="points[active]?.x" y1="{{ $top }}" y2="{{ $top + $plotHeight }}" stroke="var(--viz-text-muted)" stroke-width="1" stroke-dasharray="3 3" />
                    @foreach ($series as $seriesIndex => $line)
                        <circle x-bind:cx="points[active]?.x" x-bind:cy="points[active]?.y[{{ $seriesIndex }}]" r="4" fill="var(--viz-series-{{ $seriesIndex + 1 }})" stroke="var(--viz-surface)" stroke-width="2" />
                    @endforeach
                </g>

                {{-- Hover and tap targets: one full-height column per bucket, wider than the marks --}}
                @foreach ($keys as $index => $key)
                    <rect
                        x="{{ max($left - 4, $x($index) - $chart['columnWidth'] / 2) }}" y="{{ $top }}"
                        width="{{ $chart['columnWidth'] }}" height="{{ $plotHeight }}"
                        class="fill-transparent"
                        x-on:mouseenter="active = {{ $index }}"
                        x-on:click="active = {{ $index }}"
                    />
                @endforeach
            </svg>

            {{-- Tooltip: the bucket and each series' exact value --}}
            <div
                x-show="points[active]"
                x-cloak
                class="pointer-events-none absolute top-0 z-10 min-w-36 -translate-x-1/2 rounded-lg border border-zinc-200 bg-white px-3 py-2 text-xs shadow-md print:hidden dark:border-zinc-700 dark:bg-zinc-900"
                x-bind:style="`left: clamp(4.5rem, ${points[active]?.left ?? 0}%, calc(100% - 4.5rem))`"
                role="status"
            >
                <div class="mb-1 font-medium text-zinc-900 dark:text-zinc-100" x-text="points[active]?.label"></div>
                @foreach ($series as $seriesIndex => $line)
                    <div class="flex items-center gap-2 text-zinc-600 dark:text-zinc-300">
                        <span class="inline-block h-0.5 w-3 rounded-full" style="background: var(--viz-series-{{ $seriesIndex + 1 }})" aria-hidden="true"></span>
                        <span>{{ $line['name'] }}</span>
                        <span class="ms-auto ps-3 font-medium tabular-nums text-zinc-900 dark:text-zinc-100" x-text="points[active]?.v[{{ $seriesIndex }}]"></span>
                    </div>
                @endforeach
            </div>
        </div>
    @endforeach

    @if (count($series) > 1)
        <x-slot:legend>
            @foreach ($series as $seriesIndex => $line)
                <x-chart.legend-item :slot-number="$seriesIndex + 1" :label="$line['name']" shape="line" />
            @endforeach
        </x-slot:legend>
    @endif
</x-chart.frame>
