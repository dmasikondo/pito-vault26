{{--
    <x-staff.stat-tile :label="__('Supervisors')" :value="3" icon="user-group" :hint="__('3 teams')" />
    <x-staff.stat-tile … href="#unassigned" tone="amber" />

    A compact headline number with a small icon and one line of context.
    With href the whole tile is a link. tone="amber" marks a number that needs attention.
--}}
@props(['label', 'value', 'icon', 'hint' => null, 'href' => null, 'tone' => null])

@php
    $tag = $href ? 'a' : 'div';
@endphp

<{{ $tag }}
    @if ($href) href="{{ $href }}" @endif
    {{ $attributes->class([
        'flex min-w-0 flex-col gap-1 rounded-xl border bg-white px-4 py-3 dark:bg-zinc-900',
        'border-amber-300 dark:border-amber-700/70' => $tone === 'amber',
        'border-zinc-200 dark:border-zinc-700' => $tone !== 'amber',
        'transition hover:border-zinc-300 hover:shadow-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 dark:hover:border-zinc-500' => $href,
    ]) }}
>
    <span class="flex items-start gap-1.5 text-sm text-zinc-600 dark:text-zinc-400">
        <flux:icon :name="$icon" variant="micro" @class(['mt-0.5 size-4 shrink-0', 'text-amber-600 dark:text-amber-400' => $tone === 'amber', 'text-zinc-400 dark:text-zinc-500' => $tone !== 'amber']) aria-hidden="true" />
        <span class="min-w-0">{{ $label }}</span>
    </span>
    <span @class(['text-2xl font-semibold tabular-nums', 'text-amber-700 dark:text-amber-300' => $tone === 'amber', 'text-zinc-900 dark:text-white' => $tone !== 'amber'])>{{ $value }}</span>
    @if ($hint)
        <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ $hint }}</span>
    @endif
</{{ $tag }}>
