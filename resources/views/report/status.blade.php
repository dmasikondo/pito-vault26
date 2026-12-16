@use('App\Enums\ReportStatusEnum')

<x-layouts::public title="Report status">

@php

    // When each stage was reached. Only status changes are shown: internal
    // staff activity (assignment, priority, notes) never reaches this page.
    $reachedAt = $report->statusTimeline();
    $statusChangedAt = $reachedAt[$report->status->value] ?? $report->created_at;
    $isClosed = $report->status === ReportStatusEnum::CLOSED;

    $timeline = ReportStatusEnum::timeline();
    $currentIdx = array_search($report->status, $timeline, true);

    /** @var array<int, array{status: ReportStatusEnum, state: string, at: ?\Illuminate\Support\Carbon}> $steps */
    $steps = [];

    foreach ($timeline as $idx => $status) {
        $state = match (true) {
            $isClosed => isset($reachedAt[$status->value]) ? 'done' : 'skipped',
            $idx < $currentIdx => 'done',
            $idx === $currentIdx => 'current',
            default => 'future',
        };

        $steps[] = [
            'status' => $status,
            'state' => $state,
            'at' => in_array($state, ['done', 'current'], true) ? ($reachedAt[$status->value] ?? null) : null,
        ];
    }

    if ($isClosed) {
        $steps[] = ['status' => ReportStatusEnum::CLOSED, 'state' => 'current', 'at' => $statusChangedAt];
    }
@endphp

<div class="mx-auto max-w-2xl px-4 pb-28 pt-10">

    {{-- Header --}}
    <div class="mb-8">
        <div class="mb-3 flex items-center gap-2">
            <h1 class="text-2xl font-bold text-zinc-900 dark:text-white">Report status</h1>
            <x-report.tracking-badge :report="$report" class="ml-1" />
        </div>
        <p class="mb-1.5 text-xs font-semibold uppercase tracking-wider text-zinc-400">Your tracking token</p>
        <x-report.token-copy :token="$report->tracking_token" size="sm" />
        <p class="mt-2 text-xs text-zinc-500 dark:text-zinc-400">Keep this token safe. It's the only way to check your report. Anyone who has it can read and send messages here.</p>

        @if ($receipt)
            <p class="mb-1.5 mt-5 text-xs font-semibold uppercase tracking-wider text-zinc-400">Receipt code</p>
            <x-report.token-copy :token="$receipt->receiptCode()" label="receipt code" size="sm" />
            @if ($integrity->passed())
                <p class="mt-2 flex items-start gap-1.5 text-xs text-green-700 dark:text-green-400" data-integrity="passed">
                    <flux:icon.check-badge variant="micro" class="mt-px size-4 shrink-0" />
                    <span>Your report matches its seal and has not been changed since you submitted it. This code should match the one you saved.</span>
                </p>
            @else
                <p class="mt-2 flex items-start gap-1.5 text-xs text-amber-700 dark:text-amber-400" data-integrity="failed" role="alert">
                    <flux:icon.exclamation-triangle variant="micro" class="mt-px size-4 shrink-0" />
                    <span>We could not confirm that your report is unchanged since you submitted it. Our administrators run this check every day and are alerted to problems.</span>
                </p>
            @endif
        @endif
    </div>

    {{-- Report meta card --}}
    <div class="mb-8 rounded-2xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 card-stack divide-y divide-zinc-100 dark:divide-zinc-800 overflow-hidden">
        <div class="flex items-center gap-4 px-5 py-3.5">
            <span class="w-32 shrink-0 text-xs font-semibold uppercase tracking-wider text-zinc-400">Category</span>
            <span class="text-sm text-zinc-700 dark:text-zinc-300 font-medium">{{ $report->category->label() }}</span>
        </div>
        <div class="flex items-center gap-4 px-5 py-3.5 bg-zinc-50 dark:bg-zinc-800/50">
            <span class="w-32 shrink-0 text-xs font-semibold uppercase tracking-wider text-zinc-400">Subject</span>
            <span class="text-sm text-zinc-700 dark:text-zinc-300">{{ $report->subject }}</span>
        </div>
        @if ($report->organisation_involved)
        <div class="flex items-center gap-4 px-5 py-3.5">
            <span class="w-32 shrink-0 text-xs font-semibold uppercase tracking-wider text-zinc-400">Person or office involved</span>
            <span class="text-sm text-zinc-700 dark:text-zinc-300">{{ $report->organisation_involved }}</span>
        </div>
        @endif
        <div class="flex items-center gap-4 px-5 py-3.5 bg-zinc-50 dark:bg-zinc-800/50">
            <span class="w-32 shrink-0 text-xs font-semibold uppercase tracking-wider text-zinc-400">Submitted</span>
            <span class="text-sm text-zinc-700 dark:text-zinc-300">{{ $report->created_at->format('d M Y, H:i T') }}</span>
        </div>
        <div class="flex items-center gap-4 px-5 py-3.5">
            <span class="w-32 shrink-0 text-xs font-semibold uppercase tracking-wider text-zinc-400">Status last changed</span>
            <time datetime="{{ $statusChangedAt->toIso8601String() }}" title="{{ $statusChangedAt->format('d M Y, H:i T') }}" class="text-sm text-zinc-700 dark:text-zinc-300">{{ $statusChangedAt->diffForHumans() }}</time>
        </div>
    </div>

    <x-report.conversation :report="$report" :messages="$messages" :draft="$draft" :sent="$messageSent" :errors="$errors" />

    {{-- Status timeline --}}
    <h2 class="mb-4 text-base font-semibold text-zinc-800 dark:text-zinc-200">Progress</h2>

    <div class="mb-8 rounded-2xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 card-stack p-6">
        <ol class="relative space-y-6 before:absolute before:left-[1.1875rem] before:top-2 before:h-[calc(100%-1rem)] before:w-px before:bg-zinc-200 dark:before:bg-zinc-700">
            @foreach ($steps as $step)
                @php
                    $state = $step['state'];
                    $isClosedStep = $step['status'] === ReportStatusEnum::CLOSED;
                @endphp
                <li class="relative flex items-start gap-4 pl-10" data-step="{{ $step['status']->value }}" data-state="{{ $state }}">
                    {{-- Step dot --}}
                    <span @class([
                        'absolute left-0 flex size-9.5 items-center justify-center rounded-full ring-4 ring-white dark:ring-zinc-900 transition-colors',
                        'bg-green-500 text-white' => $state === 'done',
                        'bg-blue-600 text-white shadow-md shadow-blue-200 dark:shadow-blue-900/40' => $state === 'current' && ! $isClosedStep,
                        'bg-zinc-600 text-white dark:bg-zinc-500' => $state === 'current' && $isClosedStep,
                        'bg-zinc-200 dark:bg-zinc-700 text-zinc-400 dark:text-zinc-500' => in_array($state, ['future', 'skipped'], true),
                    ])>
                        @if ($state === 'done')
                            <flux:icon.check class="size-4" />
                        @elseif ($state === 'current' && $isClosedStep)
                            <flux:icon.archive-box class="size-4" />
                        @elseif ($state === 'current')
                            <span class="size-2.5 rounded-full bg-white"></span>
                        @elseif ($state === 'skipped')
                            <flux:icon.minus class="size-4" />
                        @else
                            <span class="size-2 rounded-full bg-zinc-400 dark:bg-zinc-500"></span>
                        @endif
                    </span>

                    {{-- Label, time reached and plain explanation --}}
                    <div class="min-w-0 pt-1.5">
                        <p class="flex flex-wrap items-baseline gap-x-2">
                            <span @class([
                                'text-sm font-semibold',
                                'text-green-600 dark:text-green-400' => $state === 'done',
                                'text-blue-600 dark:text-blue-400' => $state === 'current' && ! $isClosedStep,
                                'text-zinc-800 dark:text-zinc-100' => $state === 'current' && $isClosedStep,
                                'text-zinc-400 dark:text-zinc-500' => in_array($state, ['future', 'skipped'], true),
                            ])>{{ $step['status']->label() }}</span>

                            @if ($step['at'])
                                <span class="text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ $state === 'current' ? 'since' : '·' }}
                                    <time datetime="{{ $step['at']->toIso8601String() }}" title="{{ $step['at']->format('d M Y, H:i T') }}">{{ $step['at']->diffForHumans() }}</time>
                                </span>
                            @elseif ($state === 'skipped')
                                <span class="text-xs text-zinc-400 dark:text-zinc-500">· Not reached</span>
                            @endif
                        </p>
                        <p @class([
                            'mt-0.5 text-xs',
                            'text-zinc-600 dark:text-zinc-300' => $state === 'current',
                            'text-zinc-400 dark:text-zinc-500' => $state !== 'current',
                        ])>{{ $step['status']->reporterDescription() }}</p>
                    </div>
                </li>
            @endforeach
        </ol>
    </div>

    {{-- Privacy reminder --}}
    <div class="flex items-start gap-3 rounded-xl bg-zinc-100 dark:bg-zinc-800/60 p-4">
        <flux:icon.lock-closed class="mt-0.5 size-5 shrink-0 text-zinc-400" />
        <p class="text-xs text-zinc-500 dark:text-zinc-400">
            For your safety, this page never shows staff names or internal case notes.
            We can't alert you to new messages, so please check back. If you gave a contact method, investigators may also use that.
        </p>
    </div>

    @if (config('pitovault.outside_contact'))
        <p class="mt-4 text-xs text-zinc-500 dark:text-zinc-400" data-outside-contact>
            Prefer to report outside the organisation? {{ config('pitovault.outside_contact') }}
        </p>
    @endif

    {{-- Actions --}}
    <div class="mt-8 flex flex-col gap-3 sm:flex-row">
        <flux:button :href="route('report.track')" variant="ghost" class="w-full sm:w-auto">
            Track another report
        </flux:button>
        <flux:button :href="route('report.create')" variant="primary" class="w-full sm:w-auto">
            Submit a new report
        </flux:button>
    </div>

    <x-report.quick-exit standalone />

</div>

</x-layouts::public>
