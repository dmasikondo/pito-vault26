{{--
    <x-staff.case-filter-tiles :tiles="$tiles" :label="__('Filter cases')" />
    <x-staff.case-filter-tiles :tiles="$tiles" :label="__('Case views')" variant="tabs" />

    Clickable count tiles for case views (open, high priority, stale…). Each tile
    is a real link, so it can be opened in a new tab or shared, and also switches
    the view in place through its Livewire action when clicked.

    Each tile: array{key: string, label: string, count: int, href: string,
    action: string, selected: bool, alertColor: ?string}
--}}
@props(['tiles', 'label', 'variant' => 'tiles'])

@if ($variant === 'tabs')
    {{-- A compact row of tabs with counts, scrolling sideways on small screens. --}}
    <nav aria-label="{{ $label }}" {{ $attributes->class('-mx-1 flex gap-1 overflow-x-auto border-b border-zinc-200 px-1 dark:border-zinc-700') }}>
        @foreach ($tiles as $tile)
            <a
                wire:key="case-tab-{{ $tile['key'] }}"
                href="{{ $tile['href'] }}"
                wire:click.prevent="{{ $tile['action'] }}"
                @if ($tile['selected']) aria-current="true" @endif
                @class([
                    '-mb-px flex shrink-0 items-center gap-2 border-b-2 px-3 py-2 text-sm whitespace-nowrap transition focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand-600',
                    'border-brand-600 font-medium text-zinc-900 dark:border-brand-400 dark:text-white' => $tile['selected'],
                    'border-transparent text-zinc-600 hover:border-zinc-300 hover:text-zinc-900 dark:text-zinc-400 dark:hover:border-zinc-600 dark:hover:text-white' => ! $tile['selected'],
                ])
            >
                {{ $tile['label'] }}
                <span @class([
                    'rounded-full px-1.5 py-0.5 text-xs font-medium tabular-nums',
                    'bg-red-100 text-red-700 dark:bg-red-950/50 dark:text-red-300' => $tile['count'] > 0 && $tile['alertColor'] === 'red',
                    'bg-amber-100 text-amber-800 dark:bg-amber-950/50 dark:text-amber-300' => $tile['count'] > 0 && $tile['alertColor'] === 'amber',
                    'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300' => $tile['count'] === 0 || $tile['alertColor'] === null,
                ])>{{ $tile['count'] }}</span>
            </a>
        @endforeach
    </nav>
@else

<nav aria-label="{{ $label }}" {{ $attributes->class('grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6') }}>
    @foreach ($tiles as $tile)
        <a
            wire:key="case-tile-{{ $tile['key'] }}"
            href="{{ $tile['href'] }}"
            wire:click.prevent="{{ $tile['action'] }}"
            @if ($tile['selected']) aria-current="true" @endif
            @class([
                'flex flex-col rounded-xl border px-4 py-3 transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600',
                'border-brand-600 bg-brand-50 ring-1 ring-brand-600 dark:bg-brand-950/30' => $tile['selected'],
                'border-zinc-200 bg-white hover:border-zinc-300 hover:shadow-sm dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-zinc-500' => ! $tile['selected'],
            ])
        >
            <span class="text-sm text-zinc-600 dark:text-zinc-400">{{ $tile['label'] }}</span>
            <span @class([
                'text-2xl font-semibold tabular-nums',
                'text-red-700 dark:text-red-300' => $tile['count'] > 0 && $tile['alertColor'] === 'red',
                'text-amber-700 dark:text-amber-300' => $tile['count'] > 0 && $tile['alertColor'] === 'amber',
            ])>{{ $tile['count'] }}</span>
        </a>
    @endforeach
</nav>
@endif
