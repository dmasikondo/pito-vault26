{{--
    <x-metrics.stat :label="__('New reports')" metric="received" :comparison="$metrics->compare('received')" :hint="…" />
    <x-metrics.stat :label="__('Open')" :value="12" :href="…" tone="amber" />

    A headline number. With a comparison (CaseMetrics::compare()) it also says
    how it changed against the previous period, in words (Improved, Declined,
    More activity, Unchanged…) with an arrow, coloured only where the measure
    has a better direction. The change uses the measure's own unit: a rate
    changes in percentage points ("+15 pts"), durations in days.
    hint adds an ⓘ tooltip explaining the measure.
--}}
@props([
    'label',
    'value' => null,
    'metric' => null,
    'comparison' => null,
    'unit' => '',
    'changeUnit' => null,
    'href' => null,
    'hint' => null,
    'tone' => null,
])

@use('App\Support\Metrics\MetricDirection')

@php
    $current = $comparison['current'] ?? $value;
    $previous = $comparison['previous'] ?? null;
    $change = $comparison['change'] ?? null;
    $changeUnit ??= $metric ? (MetricDirection::changeUnit($metric) ?: $unit) : $unit;
    $standing = $comparison && $metric ? MetricDirection::compare($metric, $current, $previous) : MetricDirection::NEUTRAL;
    $outcome = $comparison && $metric ? MetricDirection::outcome($metric, $current, $previous) : null;
    $display = $current === null ? '—' : MetricDirection::format($current).$unit;
    $tag = $href ? 'a' : 'div';
@endphp

<{{ $tag }}
    @if ($href) href="{{ $href }}" wire:navigate @endif
    {{ $attributes->class([
        'flex min-w-0 flex-col gap-1 rounded-xl border bg-white px-4 py-3 print:break-inside-avoid print:border-zinc-300 dark:bg-zinc-900',
        'border-amber-300 dark:border-amber-700/70' => $tone === 'amber',
        'border-zinc-200 dark:border-zinc-700' => $tone !== 'amber',
        'transition hover:border-zinc-300 hover:shadow-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 dark:hover:border-zinc-500' => $href,
    ]) }}
>
    <span class="flex items-start justify-between gap-2">
        <span class="text-xs text-zinc-600 sm:text-sm dark:text-zinc-400">{{ $label }}</span>
        @if ($hint)
            <flux:tooltip :content="$hint" class="max-sm:hidden print:hidden">
                <flux:icon.information-circle variant="micro" class="size-4 shrink-0 text-zinc-400" tabindex="0" :aria-label="$hint" />
            </flux:tooltip>
        @endif
    </span>

    <span @class(['text-2xl font-semibold tabular-nums', 'text-amber-700 dark:text-amber-300' => $tone === 'amber', 'text-zinc-900 dark:text-zinc-100' => $tone !== 'amber'])>{{ $display }}</span>

    @if ($comparison !== null)
        <span class="flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-xs" @if ($previous !== null) title="{{ __('Previous period: :value', ['value' => MetricDirection::format($previous).$unit]) }}" @endif>
            <span @class([
                'inline-flex items-center gap-0.5 font-medium',
                'text-green-700 dark:text-green-400' => $standing === MetricDirection::BETTER,
                'text-red-700 dark:text-red-400' => $standing === MetricDirection::WORSE,
                'text-zinc-600 dark:text-zinc-300' => $standing === MetricDirection::NEUTRAL,
            ])>
                @if ($change !== null && (float) $change !== 0.0)
                    <flux:icon :name="$change > 0 ? 'arrow-trending-up' : 'arrow-trending-down'" variant="micro" class="size-3.5" aria-hidden="true" />
                @endif
                {{ $outcome }}
            </span>
            @if ($change === null)
                <span class="text-zinc-500 dark:text-zinc-400">{{ $current === null ? __('· nothing in this period') : __('· none in the previous period') }}</span>
            @else
                <span class="text-zinc-500 dark:text-zinc-400">
                    @if ((float) $change === 0.0)
                        {{ __('Same as previous period') }}
                    @else
                        {{ __(':change vs previous period', ['change' => ($change > 0 ? '+' : '−').MetricDirection::format(abs($change)).$changeUnit]) }}
                    @endif
                </span>
            @endif
            @if ($standing !== MetricDirection::NEUTRAL)
                <span class="sr-only">({{ $standing === MetricDirection::BETTER ? __('an improvement') : __('a decline') }})</span>
            @endif
        </span>
    @endif
</{{ $tag }}>
