{{--
    <x-staff.notification-row :notification="$notification" :report="$reportsByUuid[$notification->data['report_uuid'] ?? ''] ?? null" />

    One notification as a link that marks it read and opens its case. Shows an
    icon for the kind of notification and, when given, the case's current status.
    An optional slot holds a trailing action such as "Mark read".
--}}
@props(['notification', 'report' => null])

@php
    $isUnread = $notification->read_at === null;

    $icon = match ($notification->type) {
        App\Notifications\CaseAssignedNotification::class => 'user-plus',
        App\Notifications\CaseStatusChangedNotification::class => 'arrow-path',
        App\Notifications\ReportMessageReceivedNotification::class => 'chat-bubble-left-right',
        App\Notifications\SensitiveReportReceivedNotification::class => 'shield-exclamation',
        App\Notifications\IntegrityCheckNotification::class => 'link-slash',
        default => 'bell',
    };
@endphp

<div {{ $attributes->class('flex items-center gap-2 border-t border-zinc-100 first:border-t-0 dark:border-zinc-700') }}>
    <a
        href="{{ route('staff.notifications.show', $notification->id) }}"
        wire:navigate
        class="-mx-2 flex min-w-0 flex-1 items-start gap-3 rounded-lg px-2 py-3 hover:bg-zinc-50 focus-visible:outline-2 focus-visible:outline-brand-600 dark:hover:bg-zinc-800/50"
    >
        <span @class(['mt-1.5 size-2 shrink-0 rounded-full', 'bg-brand-600' => $isUnread, 'bg-transparent' => ! $isUnread])>
            <span class="sr-only">{{ $isUnread ? __('Unread') : __('Read') }}</span>
        </span>
        <flux:icon :name="$icon" variant="mini" class="mt-0.5 shrink-0 text-zinc-400" />
        <span class="min-w-0 flex-1">
            <span @class(['block text-sm', 'font-medium text-zinc-900 dark:text-zinc-100' => $isUnread, 'text-zinc-500 dark:text-zinc-400' => ! $isUnread])>
                {{ $notification->data['message'] ?? '' }}
            </span>
            <span class="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-zinc-500">
                <time datetime="{{ $notification->created_at->toIso8601String() }}">{{ $notification->created_at->diffForHumans() }}</time>
                @if ($report)
                    <flux:badge size="sm" :color="$report->status->color()">{{ __('Now :status', ['status' => $report->status->label()]) }}</flux:badge>
                @endif
            </span>
        </span>
    </a>

    {{ $slot }}
</div>
