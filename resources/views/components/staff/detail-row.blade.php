{{--
    <x-staff.detail-row icon="envelope" :label="__('Email')">{{ $member->email }}</x-staff.detail-row>
    One label and value in a profile side panel section. Place inside a <dl>.
--}}
@props(['icon', 'label'])

<div {{ $attributes->class('flex items-start justify-between gap-4 px-4 py-2.5') }}>
    <dt class="shrink-0 text-zinc-500 dark:text-zinc-400"><x-detail-label :icon="$icon">{{ $label }}</x-detail-label></dt>
    <dd class="min-w-0 text-end break-words text-zinc-900 dark:text-zinc-100">{{ $slot }}</dd>
</div>
