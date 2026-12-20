{{--
    <x-staff.profile-section :heading="__('System access')">…detail rows…</x-staff.profile-section>
    A titled block of details in the staff profile side panel.
--}}
@props(['heading', 'description' => null])

<section {{ $attributes->class('overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900') }}>
    <div class="border-b border-zinc-100 px-4 py-3 dark:border-zinc-800">
        <h2 class="text-xs font-semibold tracking-wider text-zinc-500 uppercase dark:text-zinc-400">{{ $heading }}</h2>
        @if ($description)
            <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">{{ $description }}</p>
        @endif
    </div>
    <dl class="flex flex-col divide-y divide-zinc-100 text-sm dark:divide-zinc-800">
        {{ $slot }}
    </dl>
</section>
