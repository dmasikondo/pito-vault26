@php
    $current = app()->getLocale();
    $locales = \App\Support\Locales::all();
@endphp

{{--
    Language menu for the reporting pages. A <details> disclosure with plain
    form buttons, so it works with JavaScript turned off (Tor Browser's
    "Safest" setting). The choice is saved in the session only.
--}}
<details {{ $attributes->class('group relative') }} data-language-menu>
    <summary class="flex cursor-pointer list-none items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-medium text-zinc-600 transition hover:bg-brand-50 hover:text-brand-800 focus-visible:outline-2 focus-visible:outline-brand-500 dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-white [&::-webkit-details-marker]:hidden">
        <flux:icon.language variant="micro" class="size-4" />
        <span class="sr-only">{{ __('Language') }}:</span>
        <span lang="{{ $current }}" class="hidden sm:inline">{{ $locales[$current]['name'] ?? strtoupper($current) }}</span>
        <span lang="{{ $current }}" class="sm:hidden" aria-hidden="true">{{ strtoupper($current) }}</span>
        <span lang="{{ $current }}" class="sr-only sm:hidden">{{ $locales[$current]['name'] ?? strtoupper($current) }}</span>
        <flux:icon.chevron-down variant="micro" class="size-3.5 transition group-open:rotate-180" />
    </summary>

    <form method="POST" action="{{ route('language.update') }}"
          class="absolute end-0 z-50 mt-2 w-48 rounded-xl border border-zinc-200 bg-white p-1 shadow-lg dark:border-zinc-700 dark:bg-zinc-900">
        @csrf
        <ul class="flex flex-col">
            @foreach ($locales as $code => $locale)
                <li>
                    <button type="submit" name="locale" value="{{ $code }}" lang="{{ $code }}"
                            @if ($code === $current) aria-current="true" @endif
                            class="flex w-full items-center justify-between gap-2 rounded-lg px-3 py-2 text-start text-sm text-zinc-700 hover:bg-brand-50 hover:text-brand-800 focus-visible:outline-2 focus-visible:outline-brand-500 dark:text-zinc-200 dark:hover:bg-zinc-800 dark:hover:text-white {{ $code === $current ? 'font-semibold' : '' }}">
                        <span>
                            {{ $locale['name'] }}
                            @if ($locale['draft'])
                                <span class="text-xs font-normal text-zinc-500 dark:text-zinc-400">({{ __('draft', [], $code) }})</span>
                            @endif
                        </span>
                        @if ($code === $current)
                            <flux:icon.check variant="micro" class="size-4 text-brand-600 dark:text-brand-300" />
                        @endif
                    </button>
                </li>
            @endforeach
        </ul>
    </form>
</details>
