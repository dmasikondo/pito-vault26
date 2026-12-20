{{--
    <x-staff.member-menu :member="$member" />
    <x-staff.member-menu :member="$member" :with-profile-links="false" />

    The "…" menu of actions on a staff account. Only actions the viewer may take
    are listed, and the menu is left out when there are none. Account actions open
    a confirmation first through confirmAccountAction() on the surrounding Livewire
    page (App\Traits\ManagesStaffAccounts), which also checks permission again.
    Pass :with-profile-links="false" where View profile and Edit are already on the page.
--}}
@props(['member', 'withProfileLinks' => true])

@php
    $viewer = auth()->user()->loadMissing('roles');
    $canView = $withProfileLinks && $viewer->can('view', $member);
    $canEdit = $withProfileLinks && $viewer->can('editStaffAccount', $member);
    $canResend = $viewer->can('resendInvitation', $member);
    $canReset = $member->is_active && ! $member->hasPendingInvitation() && $viewer->can('editStaffAccount', $member);
    $canChangeStatus = $viewer->can('deactivate', $member);
    $hasAccountActions = $canResend || $canReset || $canChangeStatus;
@endphp

@if ($canView || $canEdit || $hasAccountActions)
    <flux:dropdown position="bottom" align="end" {{ $attributes }}>
        <flux:button
            size="sm"
            variant="ghost"
            icon="ellipsis-horizontal"
            class="max-md:size-11"
            :aria-label="__('Actions for :name', ['name' => $member->full_name])"
            :tooltip="__('Actions')"
        />

        <flux:menu>
            @if ($canView)
                <flux:menu.item icon="user" :href="route('staff.users.show', $member)" wire:navigate>{{ __('View profile') }}</flux:menu.item>
            @endif
            @if ($canEdit)
                <flux:menu.item icon="pencil-square" :href="route('staff.users.edit', $member)" wire:navigate>{{ __('Edit account') }}</flux:menu.item>
            @endif

            @if (($canView || $canEdit) && $hasAccountActions)
                <flux:menu.separator />
            @endif

            @if ($canResend)
                <flux:menu.item icon="paper-airplane" wire:click="confirmAccountAction('resend', '{{ $member->uuid }}')">{{ __('Resend invitation') }}</flux:menu.item>
            @endif
            @if ($canReset)
                <flux:menu.item icon="key" wire:click="confirmAccountAction('reset', '{{ $member->uuid }}')">{{ __('Reset sign-in') }}</flux:menu.item>
            @endif

            @if ($canChangeStatus)
                @if ($canResend || $canReset)
                    <flux:menu.separator />
                @endif
                @if ($member->is_active)
                    <flux:menu.item icon="no-symbol" variant="danger" wire:click="confirmAccountAction('deactivate', '{{ $member->uuid }}')">{{ __('Deactivate account') }}</flux:menu.item>
                @else
                    <flux:menu.item icon="arrow-path" wire:click="confirmAccountAction('reactivate', '{{ $member->uuid }}')">{{ __('Reactivate account') }}</flux:menu.item>
                @endif
            @endif
        </flux:menu>
    </flux:dropdown>
@endif
