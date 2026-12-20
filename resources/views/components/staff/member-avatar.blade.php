{{--
    <x-staff.member-avatar :member="$member" />
    <x-staff.member-avatar :member="$member" size="xl" />

    A staff member's initials on a soft colour. The colour comes from the account's
    uuid, so each person keeps the same colour everywhere. Decorative: the name is
    always shown next to it.
--}}
@props(['member', 'size' => 'sm'])

<flux:avatar
    :size="$size"
    :initials="mb_strtoupper($member->initials())"
    color="auto"
    color:seed="{{ $member->uuid }}"
    circle
    aria-hidden="true"
    {{ $attributes->class(['opacity-60 grayscale' => ! $member->is_active]) }}
/>
