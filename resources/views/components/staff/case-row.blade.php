{{--
    <x-staff.case-row :report="$report" :fresh="true" />
    One compact, fully clickable row in the reports list. Shows only what a
    case handler needs to choose a case: no report text beyond the subject.
    Expects assignee and department to be eager loaded, and the report to come
    from a query using withStatusChangedAt() and withReplyNeeded().
--}}
@props(['report', 'fresh' => false])

@php
    $priorityBars = match ($report->priority) {
        3 => ['class' => 'bg-red-500 dark:bg-red-400', 'filled' => 3],
        1 => ['class' => 'bg-zinc-400 dark:bg-zinc-500', 'filled' => 1],
        default => ['class' => 'bg-amber-500 dark:bg-amber-400', 'filled' => 2],
    };
@endphp

<a
    href="{{ route('staff.reports.show', $report) }}"
    wire:navigate
    data-case-row
    {{ $attributes->class('group flex flex-wrap items-center gap-x-3 gap-y-1.5 px-4 py-2.5 text-sm outline-none transition hover:bg-zinc-50 focus-visible:bg-brand-50 focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-brand-600 dark:hover:bg-zinc-800/60 dark:focus-visible:bg-brand-950/30') }}
>
    <span class="flex min-w-0 basis-full items-center gap-3 sm:min-w-64 sm:flex-1 sm:basis-80">
        <span class="flex h-3.5 shrink-0 items-end gap-0.5" title="{{ __(':priority priority', ['priority' => $report->priorityLabel()]) }}">
            @foreach ([1, 2, 3] as $bar)
                <span @class([
                    'w-[3px] rounded-sm',
                    'h-1.5' => $bar === 1,
                    'h-2.5' => $bar === 2,
                    'h-3.5' => $bar === 3,
                    $priorityBars['class'] => $bar <= $priorityBars['filled'],
                    'bg-zinc-200 dark:bg-zinc-700' => $bar > $priorityBars['filled'],
                ])></span>
            @endforeach
            <span class="sr-only">{{ __(':priority priority', ['priority' => $report->priorityLabel()]) }}</span>
        </span>

        <span class="w-24 shrink-0 font-mono text-xs whitespace-nowrap text-zinc-500 tabular-nums dark:text-zinc-400">{{ $report->reference }}</span>

        <span class="truncate font-medium text-zinc-900 dark:text-zinc-100" title="{{ $report->subject }}">{{ $report->subject }}</span>

        @if ($fresh)
            <span class="size-2 shrink-0 rounded-full bg-brand-500" title="{{ __('New activity since you opened this list') }}" data-new-activity>
                <span class="sr-only">{{ __('New activity') }}</span>
            </span>
        @endif
    </span>

    <span class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1 ps-[calc(0.75rem+11px)] text-xs text-zinc-500 sm:ms-auto sm:justify-end sm:ps-0 dark:text-zinc-400">
        @if ($report->needsReply())
            <flux:badge size="sm" color="amber" icon="chat-bubble-left-right">{{ __('Reply needed') }}</flux:badge>
        @endif

        <span class="max-w-56 truncate">
            {{ $report->category->label() }}@if ($report->department) · {{ $report->department->name }}@endif
        </span>

        <x-staff.status-age :report="$report" class="text-xs" />

        @if ($report->assignee)
            <span class="flex items-center gap-1.5" title="{{ __('Assigned to :name', ['name' => $report->assignee->full_name]) }}">
                <flux:avatar size="xs" :initials="$report->assignee->initials()" />
                <span class="sr-only">{{ __('Assigned to :name', ['name' => $report->assignee->full_name]) }}</span>
            </span>
        @else
            <span class="flex items-center gap-1" title="{{ __('Unassigned') }}">
                <span class="inline-flex size-6 items-center justify-center rounded-md border border-dashed border-zinc-300 dark:border-zinc-600">
                    <flux:icon.user variant="micro" class="size-3.5 text-zinc-400" />
                </span>
                <span class="sr-only">{{ __('Unassigned') }}</span>
            </span>
        @endif

        <time class="w-24 text-end tabular-nums" datetime="{{ $report->created_at->toIso8601String() }}" title="{{ __('Received :date', ['date' => $report->created_at->format('j M Y, H:i')]) }}">
            {{ $report->created_at->diffForHumans(short: true) }}
        </time>
    </span>
</a>
