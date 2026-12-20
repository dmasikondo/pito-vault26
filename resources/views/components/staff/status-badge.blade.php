{{--
    <x-staff.status-badge :member="$member" />
    Shows whether a staff account is active, still waiting for its invitation
    to be accepted (no sign-in yet), or deactivated.
--}}
@props(['member'])

@php($status = $member->accountStatus())

<flux:badge size="sm" :color="$status->color()" :icon="$status->icon()" icon:variant="micro" {{ $attributes }}>
    {{ $status->label() }}
</flux:badge>
