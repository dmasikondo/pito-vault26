{{--
    <x-staff.last-sign-in :at="$member->last_login_at" />

    When someone last signed in, as people say it: "Today, 09:14", "Yesterday, 17:02",
    "3 days ago", then a date. "Never" when they have not signed in yet.
    Hovering or focusing shows the exact date and time.
--}}
@props(['at'])

@if ($at === null)
    <span {{ $attributes->class('text-zinc-400 dark:text-zinc-500') }}>{{ __('Never') }}</span>
@else
    @php
        $label = match (true) {
            $at->isToday() => __('Today, :time', ['time' => $at->format('H:i')]),
            $at->isYesterday() => __('Yesterday, :time', ['time' => $at->format('H:i')]),
            $at->greaterThan(now()->subWeek()) => $at->diffForHumans(),
            $at->isCurrentYear() => $at->format('j M'),
            default => $at->format('j M Y'),
        };
        $exact = $at->format('j M Y, H:i T');
    @endphp

    <flux:tooltip :content="$exact">
        <time datetime="{{ $at->toIso8601String() }}" tabindex="0" {{ $attributes->class('rounded-sm whitespace-nowrap focus-visible:outline-2 focus-visible:outline-brand-600') }}>
            {{ $label }}<span class="sr-only"> ({{ $exact }})</span>
        </time>
    </flux:tooltip>
@endif
