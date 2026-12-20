@use('App\Enums\ReportStatusEnum')

<x-layouts::public title="{{ __('Report status') }}">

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

    $statusIcon = match ($report->status) {
        ReportStatusEnum::SUBMITTED => 'paper-airplane',
        ReportStatusEnum::RECEIVED => 'inbox-arrow-down',
        ReportStatusEnum::UNDER_REVIEW => 'magnifying-glass',
        ReportStatusEnum::INVESTIGATING => 'document-magnifying-glass',
        ReportStatusEnum::RESOLVED => 'check-circle',
        ReportStatusEnum::CLOSED => 'archive-box',
    };

    $statusTint = match ($report->status->color()) {
        'blue' => 'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300',
        'amber' => 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300',
        'violet' => 'bg-violet-100 text-violet-700 dark:bg-violet-900/40 dark:text-violet-300',
        'green' => 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300',
        default => 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300',
    };

    // A case handler wrote last and the case is still open: the reporter has something to read.
    $replyWaiting = $report->isOpen() && $messages->isNotEmpty() && ! $messages->last()->from_reporter;
@endphp

<div class="mx-auto max-w-2xl px-4 pb-28 pt-10">

    {{-- Where the case stands --}}
    <div class="mb-6">
        <p class="text-xs font-semibold uppercase tracking-wider text-zinc-400">{{ __('Report status') }}</p>
        <h1 class="mt-1 text-2xl font-bold text-zinc-900 dark:text-white">{{ $report->status->label() }}</h1>
    </div>

    <div class="mb-6 rounded-2xl border border-zinc-200 bg-white p-5 card-stack dark:border-zinc-700 dark:bg-zinc-900 sm:p-6" data-status-summary>
        <div class="flex items-start gap-4">
            <span class="flex size-12 shrink-0 items-center justify-center rounded-full {{ $statusTint }}">
                <flux:icon :name="$statusIcon" class="size-6" />
            </span>
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <x-report.tracking-badge :report="$report" />
                    <span class="text-xs text-zinc-500 dark:text-zinc-400">
                        {!! __('since :time', ['time' => '<time datetime="'.e($statusChangedAt->toIso8601String()).'" title="'.e($statusChangedAt->translatedFormat('d M Y, H:i T')).'">'.e($statusChangedAt->diffForHumans()).'</time>']) !!}
                    </span>
                </div>
                <p class="mt-2 text-sm text-zinc-700 dark:text-zinc-300">{{ $report->status->reporterDescription() }}</p>
            </div>
        </div>

        {{-- A compact view of the steps; the full progress with dates is further down. --}}
        <div class="mt-5 flex gap-1.5" aria-hidden="true">
            @foreach ($steps as $step)
                <span @class([
                    'h-1.5 flex-1 rounded-full',
                    'bg-green-500' => $step['state'] === 'done',
                    'bg-blue-600' => $step['state'] === 'current' && $step['status'] !== ReportStatusEnum::CLOSED,
                    'bg-zinc-500' => $step['state'] === 'current' && $step['status'] === ReportStatusEnum::CLOSED,
                    'bg-zinc-200 dark:bg-zinc-700' => in_array($step['state'], ['future', 'skipped'], true),
                ])></span>
            @endforeach
        </div>
        <p class="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
            @if ($isClosed)
                {{ __('This case is closed.') }}
            @else
                {{ __('Step :current of :total', ['current' => $currentIdx + 1, 'total' => count($timeline)]) }}
            @endif
        </p>
    </div>

    @if ($replyWaiting)
        <a href="#messages" class="mb-6 flex items-center gap-3 rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900 transition hover:border-blue-300 dark:border-blue-900/60 dark:bg-blue-950/40 dark:text-blue-100" data-reply-waiting>
            <flux:icon.chat-bubble-left-right class="size-5 shrink-0" />
            <span class="flex-1"><span class="font-semibold">{{ __('The case handler has written to you.') }}</span> {{ __('Read their message and reply below.') }}</span>
            <flux:icon.arrow-down variant="micro" class="size-4 shrink-0" />
        </a>
    @endif

    {{-- Jump to a section --}}
    <nav aria-label="{{ __('On this page') }}" class="mb-8 flex flex-wrap gap-2 text-xs">
        @foreach ([
            ['#messages', 'chat-bubble-left-right', 'Messages'.($messages->isNotEmpty() ? ' ('.$messages->count().')' : '')],
            ['#progress', 'list-bullet', 'Progress'],
            ['#your-report', 'document-text', 'Your report'],
            ['#keep-safe', 'key', 'Token and receipt'],
        ] as [$href, $icon, $label])
            <a href="{{ $href }}" class="inline-flex items-center gap-1.5 rounded-full border border-zinc-200 bg-white px-3 py-1.5 font-medium text-zinc-700 transition hover:border-zinc-300 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:border-zinc-600 dark:hover:bg-zinc-800">
                <flux:icon :name="$icon" variant="micro" class="size-4 text-zinc-400" />
                {{ $label }}
            </a>
        @endforeach
    </nav>

    <x-report.conversation :report="$report" :messages="$messages" :draft="$draft" :sent="$messageSent" :errors="$errors" />

    {{-- Status timeline --}}
    <h2 id="progress" class="mb-4 scroll-mt-20 text-base font-semibold text-zinc-800 dark:text-zinc-200">{{ __('Progress') }}</h2>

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
                                    @php($stepTime = '<time datetime="'.e($step['at']->toIso8601String()).'" title="'.e($step['at']->translatedFormat('d M Y, H:i T')).'">'.e($step['at']->diffForHumans()).'</time>')
                                    {!! $state === 'current' ? __('since :time', ['time' => $stepTime]) : '· '.$stepTime !!}
                                </span>
                            @elseif ($state === 'skipped')
                                <span class="text-xs text-zinc-400 dark:text-zinc-500">· {{ __('Not reached') }}</span>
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

    {{-- What the reporter sent --}}
    <h2 id="your-report" class="mb-4 scroll-mt-20 text-base font-semibold text-zinc-800 dark:text-zinc-200">{{ __('Your report') }}</h2>

    <dl class="mb-8 divide-y divide-zinc-100 overflow-hidden rounded-2xl border border-zinc-200 bg-white card-stack dark:divide-zinc-800 dark:border-zinc-700 dark:bg-zinc-900">
        @foreach (array_filter([
            ['icon' => $report->category->icon(), 'label' => __('Category'), 'value' => $report->category->label()],
            ['icon' => 'document-text', 'label' => __('Subject'), 'value' => $report->subject],
            $report->organisation_involved ? ['icon' => 'user-circle', 'label' => __('Person or office involved'), 'value' => $report->organisation_involved] : null,
        ]) as $row)
            <div class="grid gap-1 px-5 py-3.5 sm:grid-cols-[13rem_1fr] sm:gap-4">
                <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-400"><x-detail-label :icon="$row['icon']">{{ $row['label'] }}</x-detail-label></dt>
                <dd class="text-sm text-zinc-700 break-words dark:text-zinc-300">{{ $row['value'] }}</dd>
            </div>
        @endforeach
        <div class="grid gap-1 px-5 py-3.5 sm:grid-cols-[13rem_1fr] sm:gap-4">
            <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-400"><x-detail-label icon="paper-airplane">{{ __('Submitted') }}</x-detail-label></dt>
            <dd><x-timestamp :at="$report->created_at" format="d M Y, H:i T" class="text-sm text-zinc-700 dark:text-zinc-300" /></dd>
        </div>
        <div class="grid gap-1 px-5 py-3.5 sm:grid-cols-[13rem_1fr] sm:gap-4">
            <dt class="text-xs font-semibold uppercase tracking-wider text-zinc-400"><x-detail-label icon="clock">{{ __('Status last changed') }}</x-detail-label></dt>
            <dd><time datetime="{{ $statusChangedAt->toIso8601String() }}" title="{{ $statusChangedAt->translatedFormat('d M Y, H:i T') }}" class="text-sm text-zinc-700 dark:text-zinc-300">{{ $statusChangedAt->diffForHumans() }}</time></dd>
        </div>
    </dl>

    {{-- The two codes the reporter needs to keep --}}
    <h2 id="keep-safe" class="mb-4 scroll-mt-20 text-base font-semibold text-zinc-800 dark:text-zinc-200">{{ __('Token and receipt') }}</h2>

    <div class="mb-8 grid gap-4 {{ $receipt ? 'sm:grid-cols-2' : '' }}">
        <div class="rounded-2xl border border-zinc-200 bg-white p-5 card-stack dark:border-zinc-700 dark:bg-zinc-900">
            <p class="mb-2 text-xs font-semibold uppercase tracking-wider text-zinc-400"><x-detail-label icon="key">{{ __('Your tracking token') }}</x-detail-label></p>
            <x-report.token-copy :token="$report->tracking_token" size="sm" />
            <p class="mt-2 text-xs text-zinc-500 dark:text-zinc-400">{{ __('Keep this token safe. It\'s the only way to check your report. Anyone who has it can read and send messages here.') }}</p>
        </div>

        @if ($receipt)
            <div class="rounded-2xl border border-zinc-200 bg-white p-5 card-stack dark:border-zinc-700 dark:bg-zinc-900">
                <p class="mb-2 text-xs font-semibold uppercase tracking-wider text-zinc-400"><x-detail-label icon="finger-print">{{ __('Receipt code') }}</x-detail-label></p>
                <x-report.token-copy :token="$receipt->receiptCode()" label="{{ __('receipt code') }}" size="sm" />
                @if ($integrity->passed())
                    <p class="mt-2 flex items-start gap-1.5 text-xs text-green-700 dark:text-green-400" data-integrity="passed">
                        <flux:icon.check-badge variant="micro" class="mt-px size-4 shrink-0" />
                        <span>{{ __('Your report matches its seal and has not been changed since you submitted it. This code should match the one you saved.') }}</span>
                    </p>
                @else
                    <p class="mt-2 flex items-start gap-1.5 text-xs text-amber-700 dark:text-amber-400" data-integrity="failed" role="alert">
                        <flux:icon.exclamation-triangle variant="micro" class="mt-px size-4 shrink-0" />
                        <span>{{ __('We could not confirm that your report is unchanged since you submitted it. Our administrators run this check every day and are alerted to problems.') }}</span>
                    </p>
                @endif
            </div>
        @endif
    </div>

    {{-- Privacy reminder --}}
    <div class="flex items-start gap-3 rounded-xl bg-zinc-100 dark:bg-zinc-800/60 p-4">
        <flux:icon.lock-closed class="mt-0.5 size-5 shrink-0 text-zinc-400" />
        <p class="text-xs text-zinc-500 dark:text-zinc-400">
            {{ __('For your safety, this page never shows staff names or internal case notes. We can\'t alert you to new messages, so please check back. If you gave a contact method, investigators may also use that.') }}
        </p>
    </div>

    @if (config('pitovault.outside_contact'))
        <p class="mt-4 text-xs text-zinc-500 dark:text-zinc-400" data-outside-contact>
            {{ __('Prefer to report outside the organisation?') }} {{ config('pitovault.outside_contact') }}
        </p>
    @endif

    {{-- Actions --}}
    <div class="mt-8 flex flex-col gap-3 sm:flex-row">
        <flux:button :href="route('report.track')" variant="ghost" class="w-full sm:w-auto">
            {{ __('Track another report') }}
        </flux:button>
        <flux:button :href="route('report.create')" variant="primary" class="w-full sm:w-auto">
            {{ __('Submit a new report') }}
        </flux:button>
    </div>

    <x-report.quick-exit standalone />

</div>

</x-layouts::public>
