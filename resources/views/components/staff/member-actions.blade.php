{{--
    <x-staff.member-actions :member="$member" />
    <x-staff.member-actions :member="$member" full-width />

    Edit, resend-invite and activate/deactivate buttons for a staff member, shown only where the viewer is allowed.
    The buttons call resendInvitation() and toggleActive() on the surrounding Livewire page,
    which gets them from App\Traits\ManagesStaffAccounts.
    Use with-reset to add the Reset sign-in button, which calls resetSignIn().
    Use full-width on small screens so the buttons are easy to tap.
--}}
@props(['member', 'fullWidth' => false, 'withReset' => false])

<div {{ $attributes->class(['flex gap-2', 'justify-end' => ! $fullWidth]) }}>
    @can('editStaffAccount', $member)
        <flux:button
            :size="$fullWidth ? 'sm' : 'xs'"
            variant="ghost"
            icon="pencil-square"
            :href="route('staff.users.edit', $member)"
            wire:navigate
            @class(['flex-1' => $fullWidth])
        >
            {{ __('Edit') }}
        </flux:button>
    @endcan
    @can('resendInvitation', $member)
        <flux:button
            :size="$fullWidth ? 'sm' : 'xs'"
            variant="ghost"
            wire:click="resendInvitation('{{ $member->uuid }}')"
            @class(['flex-1' => $fullWidth])
        >
            {{ __('Resend invite') }}
        </flux:button>
    @endcan
    @if ($withReset)
        @can('editStaffAccount', $member)
            <flux:button
                :size="$fullWidth ? 'sm' : 'xs'"
                variant="ghost"
                wire:click="resetSignIn('{{ $member->uuid }}')"
                wire:confirm="{{ __('Reset sign-in for this person? They will be signed out. Their password, authenticator app and passkeys will stop working, and they will get an email to set a new password.') }}"
                @class(['flex-1' => $fullWidth])
            >
                {{ __('Reset sign-in') }}
            </flux:button>
        @endcan
    @endif
    @can('deactivate', $member)
        <flux:button
            :size="$fullWidth ? 'sm' : 'xs'"
            :variant="$member->is_active ? 'danger' : 'filled'"
            wire:click="toggleActive('{{ $member->uuid }}')"
            wire:confirm="{{ $member->is_active ? __('Deactivate this account? They will be signed out immediately.') : __('Reactivate this account?') }}"
            @class(['flex-1' => $fullWidth])
        >
            {{ $member->is_active ? __('Deactivate') : __('Activate') }}
        </flux:button>
    @endcan
</div>
