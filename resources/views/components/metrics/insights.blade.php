{{--
    <x-metrics.insights :items="$this->scope->insights()" />

    Factual statements worked out from the page's numbers (MetricsInsights),
    most pressing first. Each has an icon and words, so colour is never the
    only signal, and links to the matching cases where there are some.
--}}
@props(['items'])

@if ($items === [])
    <div class="flex items-center gap-3 rounded-xl border border-zinc-200 bg-white px-4 py-5 dark:border-zinc-700 dark:bg-zinc-900">
        <flux:icon.check-circle class="size-5 shrink-0 text-green-600 dark:text-green-400" aria-hidden="true" />
        <flux:text>{{ __('Nothing stands out: no reports, no stale or high-priority open cases.') }}</flux:text>
    </div>
@else
    <ul class="divide-y divide-zinc-100 overflow-hidden rounded-xl border border-zinc-200 bg-white text-sm print:border-zinc-300 dark:divide-zinc-800 dark:border-zinc-700 dark:bg-zinc-900">
        @foreach ($items as $item)
            <li wire:key="insight-{{ $item['key'] }}" class="flex items-start gap-3 px-4 py-3 print:break-inside-avoid">
                <span @class([
                    'mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full',
                    'bg-amber-100 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300' => $item['tone'] === 'warning',
                    'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300' => $item['tone'] !== 'warning',
                ])>
                    <flux:icon :name="$item['icon']" variant="micro" class="size-3.5" aria-hidden="true" />
                </span>
                <span class="min-w-0 flex-1 text-zinc-700 dark:text-zinc-300">
                    @if ($item['tone'] === 'warning')
                        <span class="sr-only">{{ __('Needs attention:') }}</span>
                    @endif
                    {{ $item['text'] }}
                </span>
                @if ($item['href'])
                    <a href="{{ $item['href'] }}" wire:navigate class="shrink-0 rounded text-xs font-medium text-brand-700 hover:underline focus-visible:outline-2 focus-visible:outline-brand-600 print:hidden dark:text-brand-300">
                        {{ __('View') }}<span class="sr-only"> — {{ $item['text'] }}</span>
                    </a>
                @endif
            </li>
        @endforeach
    </ul>
@endif
