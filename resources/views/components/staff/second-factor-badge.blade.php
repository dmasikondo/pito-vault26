{{--
    <x-staff.second-factor-badge :member="$member" />
    Tells administrators that a staff member has no authenticator app or passkey yet.
    Eager load "passkeys" when showing several members.
--}}
@props(['member'])

@if (auth()->user()->isAdmin() && $member->is_active && $member->needsSecondFactor())
    <flux:badge size="sm" color="amber" :title="__('This person has not set up an authenticator app or a passkey yet.')" {{ $attributes }}>
        {{ __('No 2FA') }}
    </flux:badge>
@endif
