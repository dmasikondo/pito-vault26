{{--
    <x-staff.status-stepper :status="$report->status" :timeline="$report->statusTimeline()" />
    The case's path through the workflow: Submitted → Received → Under Review →
    Investigating → Resolved. Steps reached are ticked with when they were
    reached; the current step is marked. A closed case shows the steps it
    reached, then a red "Closed" end.

    timeline: array<string, CarbonInterface> keyed by status value, as Report::statusTimeline() gives it.
--}}
@use('App\Enums\ReportStatusEnum')
@props(['status', 'timeline'])

@php
    $path = [ReportStatusEnum::SUBMITTED, ReportStatusEnum::RECEIVED, ReportStatusEnum::UNDER_REVIEW, ReportStatusEnum::INVESTIGATING, ReportStatusEnum::RESOLVED];
    $closed = $status === ReportStatusEnum::CLOSED;
    $currentIndex = array_search($status, $path, strict: true);

    $steps = array_map(function (ReportStatusEnum $step, int $index) use ($closed, $currentIndex, $timeline): array {
        $state = match (true) {
            $closed => isset($timeline[$step->value]) ? 'done' : 'skipped',
            $index < $currentIndex => 'done',
            $index === $currentIndex => 'current',
            default => 'upcoming',
        };

        return ['status' => $step, 'state' => $state, 'at' => in_array($state, ['done', 'current'], strict: true) ? ($timeline[$step->value] ?? null) : null];
    }, $path, array_keys($path));

    if ($closed) {
        $steps[] = ['status' => ReportStatusEnum::CLOSED, 'state' => 'closed', 'at' => $timeline[ReportStatusEnum::CLOSED->value] ?? null];
    }
@endphp

<ol {{ $attributes->class('flex flex-col gap-2 sm:flex-row sm:items-center sm:gap-0') }} aria-label="{{ __('Case progress') }}" data-status-stepper>
    @foreach ($steps as $step)
        <li
            @class(['flex items-center gap-2 sm:flex-1', 'sm:flex-none' => $loop->last])
            data-step="{{ $step['status']->value }}" data-step-state="{{ $step['state'] }}"
            @if ($step['state'] === 'current' || $step['state'] === 'closed') aria-current="step" @endif
        >
            <span class="flex items-center gap-2" @if ($step['at']) title="{{ __(':status on :date', ['status' => $step['status']->label(), 'date' => $step['at']->format('j M Y, H:i')]) }}" @endif>
                <span @class([
                    'flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold',
                    'bg-brand-600 text-white dark:bg-brand-500' => $step['state'] === 'done',
                    'bg-white text-brand-700 ring-2 ring-brand-600 dark:bg-zinc-900 dark:text-brand-300 dark:ring-brand-400' => $step['state'] === 'current',
                    'bg-red-600 text-white' => $step['state'] === 'closed',
                    'border border-dashed border-zinc-300 text-zinc-400 dark:border-zinc-600' => in_array($step['state'], ['upcoming', 'skipped'], strict: true),
                ])>
                    @if ($step['state'] === 'done')
                        <flux:icon.check variant="micro" class="size-4" />
                    @elseif ($step['state'] === 'closed')
                        <flux:icon.x-mark variant="micro" class="size-4" />
                    @else
                        {{ $loop->iteration }}
                    @endif
                </span>
                <span class="flex flex-col leading-tight">
                    <span @class([
                        'text-sm whitespace-nowrap',
                        'font-semibold text-zinc-900 dark:text-white' => in_array($step['state'], ['current', 'closed'], strict: true),
                        'text-zinc-700 dark:text-zinc-300' => $step['state'] === 'done',
                        'text-zinc-400 dark:text-zinc-500' => in_array($step['state'], ['upcoming', 'skipped'], strict: true),
                    ])>{{ $step['status']->label() }}</span>
                    @if ($step['at'])
                        <span class="text-xs text-zinc-500 tabular-nums dark:text-zinc-400">{{ $step['at']->format('j M') }}</span>
                    @endif
                    <span class="sr-only">
                        {{ match ($step['state']) {
                            'done' => __('(done)'),
                            'current' => __('(current step)'),
                            'closed' => __('(case closed)'),
                            'skipped' => __('(not reached)'),
                            default => __('(not yet)'),
                        } }}
                    </span>
                </span>
            </span>

            @unless ($loop->last)
                <span aria-hidden="true" @class([
                    'mx-3 hidden h-px flex-1 sm:block',
                    'bg-brand-600 dark:bg-brand-500' => $step['state'] === 'done',
                    'bg-zinc-200 dark:bg-zinc-700' => $step['state'] !== 'done',
                ])></span>
            @endunless
        </li>
    @endforeach
</ol>
