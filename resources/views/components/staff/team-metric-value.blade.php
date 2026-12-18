{{--
    <x-staff.team-metric-value :metrics="$this->metrics" metric="stale" :value="3" />
    <x-staff.team-metric-value … :href="$casesUrl" suffix="%" :show-average="true" />

    A team's number for one metric. A marker (icon plus screen-reader text, never
    colour alone) appears only where it means something:
    - stale: any case with no update in the stale period needs attention;
    - open_per_investigator: more open cases per investigator than the average team;
    - finish_rate: resolution rate above (good) or below (needs attention) the average.
    Plain counts such as total, open and resolved are never marked.
    With href the number links to the matching case list.
--}}
@props(['metrics', 'metric', 'value', 'suffix' => '', 'href' => null, 'showAverage' => false])

@php
    $standing = $metrics->canCompare() ? $metrics->standing($metric, $value) : 'neutral';
    $average = $metrics->average($metric);

    $marker = match (true) {
        $metric === 'stale' && $value > 0 => ['icon' => 'exclamation-triangle', 'class' => 'text-amber-600 dark:text-amber-400', 'text' => __('needs attention')],
        $metric === 'open_per_investigator' && $standing === 'worse' => ['icon' => 'exclamation-triangle', 'class' => 'text-amber-600 dark:text-amber-400', 'text' => __('above the average team')],
        $metric === 'finish_rate' && $standing === 'better' => ['icon' => 'arrow-up', 'class' => 'text-green-600 dark:text-green-400', 'text' => __('above the average team')],
        $metric === 'finish_rate' && $standing === 'worse' => ['icon' => 'arrow-down', 'class' => 'text-amber-600 dark:text-amber-400', 'text' => __('below the average team')],
        default => null,
    };

    $display = App\Support\TeamCaseMetrics::format($value).($value === null ? '' : $suffix);
@endphp

<span {{ $attributes->class('inline-flex flex-col') }}>
    <span class="inline-flex items-center gap-1 tabular-nums">
        @if ($href && $value !== null)
            <a href="{{ $href }}" wire:navigate class="rounded-sm underline decoration-zinc-300 underline-offset-2 hover:decoration-zinc-500 focus-visible:outline-2 focus-visible:outline-brand-600 dark:decoration-zinc-600">{{ $display }}</a>
        @else
            <span>{{ $display }}</span>
        @endif
        @if ($marker)
            <flux:icon :name="$marker['icon']" variant="micro" @class(['size-3.5 shrink-0', $marker['class']]) aria-hidden="true" />
            <span class="sr-only">({{ $marker['text'] }})</span>
        @endif
    </span>
    @if ($showAverage && $metrics->canCompare())
        <span class="text-xs font-normal text-zinc-500">{{ __('avg :value', ['value' => App\Support\TeamCaseMetrics::format($average).($average === null ? '' : $suffix)]) }}</span>
    @endif
</span>
