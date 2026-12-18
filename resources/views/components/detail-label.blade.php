{{--
    <x-detail-label icon="calendar-days">{{ __('Incident date') }}</x-detail-label>
    A field label with a small, muted icon before it, so a list of details is quick to scan.
    The icon is decorative; screen readers read the label only.
--}}
@props(['icon'])

<span {{ $attributes->class('inline-flex items-center gap-1.5') }} data-icon="{{ $icon }}">
    <flux:icon :name="$icon" variant="micro" class="size-4 shrink-0 text-zinc-400 dark:text-zinc-500" aria-hidden="true" />
    <span>{{ $slot }}</span>
</span>
