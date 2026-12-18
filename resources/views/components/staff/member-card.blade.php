{{--
    <x-staff.member-card :member="$member" />
    Small-screen card for one person in the staff list: who they are, their role and
    department, account status, last sign-in and the actions menu.
    Expects roles, department and supervisor to be eager loaded.
--}}
@props(['member'])

<article {{ $attributes->class('flex flex-col gap-3 px-4 py-4') }} aria-label="{{ $member->full_name }}">
    <div class="flex items-start gap-3">
        <x-staff.member-avatar :member="$member" size="sm" class="mt-0.5" />

        <div class="min-w-0 flex-1">
            <x-staff.user-link :user="$member" class="block truncate font-medium text-zinc-900 dark:text-white" />
            <div class="truncate text-sm text-zinc-500 dark:text-zinc-400">{{ $member->email }}</div>
        </div>

        <x-staff.member-menu :member="$member" class="-me-2 -mt-1.5 shrink-0" />
    </div>

    <div class="flex flex-wrap items-center gap-x-2 gap-y-1 ps-11 text-sm text-zinc-600 dark:text-zinc-300">
        <span class="font-medium">{{ $member->roleLabels() ?: '—' }}</span>
        @if ($member->department)
            <span aria-hidden="true" class="text-zinc-300 dark:text-zinc-600">·</span>
            <span class="min-w-0 truncate">{{ $member->department->name }}</span>
        @endif
    </div>

    @if ($member->isInvestigator())
        <div class="flex items-center gap-1.5 ps-11 text-sm text-zinc-600 dark:text-zinc-300">
            <x-detail-label icon="user-circle" class="text-zinc-500 dark:text-zinc-400">{{ __('Supervisor') }}</x-detail-label>
            <x-staff.supervisor :member="$member" />
        </div>
    @endif

    <div class="flex flex-wrap items-center justify-between gap-2 ps-11">
        <div class="flex flex-wrap items-center gap-1.5">
            <x-staff.status-badge :member="$member" />
            <x-staff.second-factor-badge :member="$member" />
        </div>
        <span class="text-xs text-zinc-500 dark:text-zinc-400">
            <span class="sr-only">{{ __('Last sign-in') }}:</span>
            <flux:icon.clock variant="micro" class="inline size-3.5 align-[-2px] text-zinc-400" aria-hidden="true" />
            <x-staff.last-sign-in :at="$member->last_login_at" />
        </span>
    </div>
</article>
