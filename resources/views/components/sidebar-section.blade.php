@props([
    'heading',
])

{{-- A headed group of sidebar links that stays visible when the sidebar is collapsed to an icon rail. --}}
<div {{ $attributes->class('flex flex-col') }} role="group" aria-label="{{ $heading }}" data-sidebar-section>
    <div class="truncate px-3 py-2 text-sm leading-none font-medium text-zinc-500 in-data-flux-sidebar-collapsed-desktop:hidden dark:text-zinc-400">
        {{ $heading }}
    </div>

    <div class="mx-auto my-2 hidden h-px w-6 bg-zinc-300 in-data-flux-sidebar-collapsed-desktop:block dark:bg-zinc-700" aria-hidden="true"></div>

    <div class="flex min-w-0 flex-col">
        {{ $slot }}
    </div>
</div>
