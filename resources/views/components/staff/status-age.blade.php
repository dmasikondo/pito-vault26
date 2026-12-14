{{--
    <x-staff.status-age :report="$report" />
    How long the case has been in its current status, with a warning badge when
    an open case has had no status change for pitovault.stale_case_days days.
    Expects the report to come from a query using withStatusChangedAt().
--}}
@props(['report'])

@php
    $changedAt = $report->statusChangedAt();
    $isStale = $report->isStale();
@endphp

<span {{ $attributes->class('inline-flex flex-wrap items-center gap-1.5') }}>
    <time datetime="{{ $changedAt->toIso8601String() }}" title="{{ $changedAt->format('j M Y, H:i T') }}" @class(['text-amber-700 dark:text-amber-300' => $isStale])>
        {{ __('for :time', ['time' => $changedAt->diffForHumans(syntax: \Carbon\CarbonInterface::DIFF_ABSOLUTE)]) }}
    </time>

    @if ($isStale)
        <flux:badge size="sm" color="amber" icon="clock">
            {{ __('No update in :days days', ['days' => (int) $changedAt->diffInDays(now())]) }}
        </flux:badge>
    @endif
</span>
