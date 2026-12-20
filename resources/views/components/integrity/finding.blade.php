{{--
    <x-integrity.finding :problem="$problem" :sealed-at="'3 Dec 2026, 14:05'" />

    One integrity finding: seal number, record type, kind, the check's own
    description and, where permitted, a link to the case. Technical details
    (codes and what the kind means) open on request. Never shows report content.
--}}
@props(['problem', 'sealedAt' => null, 'showReference' => true])

<li {{ $attributes->class('px-4 py-3 text-sm') }}>
    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
        @if ($problem['sequence'] ?? null)
            <span class="font-mono text-xs font-medium text-zinc-500 tabular-nums dark:text-zinc-400">#{{ number_format($problem['sequence']) }}</span>
        @endif
        @if ($problem['type_enum'])
            <flux:badge size="sm" color="zinc">{{ __($problem['type_enum']->label()) }}</flux:badge>
        @endif
        @if ($problem['kind_enum'])
            <flux:badge size="sm" color="red" :icon="$problem['kind_enum']->icon()">{{ $problem['kind_enum']->label() }}</flux:badge>
        @endif
        @if ($showReference && $problem['report_uuid'])
            <flux:link :href="route('staff.reports.show', $problem['report_uuid'])" wire:navigate class="ms-auto font-mono text-xs">{{ $problem['case_reference'] }}</flux:link>
        @elseif ($showReference && $problem['case_reference'])
            <span class="ms-auto font-mono text-xs text-zinc-500">{{ $problem['case_reference'] }}</span>
        @endif
    </div>
    <p class="mt-1 text-zinc-800 dark:text-zinc-200">{{ $problem['message'] }}</p>

    <details class="group/detail mt-1 text-xs">
        <summary class="inline-flex cursor-pointer items-center gap-1 text-zinc-500 select-none hover:text-zinc-800 focus-visible:outline-2 focus-visible:outline-brand-600 dark:hover:text-zinc-200">
            <flux:icon.chevron-right variant="micro" class="size-3.5 transition-transform group-open/detail:rotate-90" aria-hidden="true" />
            {{ __('Technical details') }}
        </summary>
        <dl class="mt-1.5 grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 rounded-md bg-zinc-50 p-2 text-zinc-600 dark:bg-zinc-800/60 dark:text-zinc-300">
            <dt class="text-zinc-500">{{ __('Seal') }}</dt>
            <dd class="font-mono">{{ ($problem['sequence'] ?? null) ? '#'.$problem['sequence'] : __('Not tied to one seal') }}</dd>
            <dt class="text-zinc-500">{{ __('Sealed') }}</dt>
            <dd>{{ $sealedAt ?? __('Not available') }}</dd>
            <dt class="text-zinc-500">{{ __('Record type') }}</dt>
            <dd class="font-mono">{{ $problem['record_type'] ?? '—' }}</dd>
            <dt class="text-zinc-500">{{ __('Finding code') }}</dt>
            <dd class="font-mono">{{ $problem['kind'] ?? __('Not labelled') }}</dd>
            @if ($problem['kind_enum'])
                <dt class="text-zinc-500">{{ __('Meaning') }}</dt>
                <dd>{{ $problem['kind_enum']->description() }}</dd>
            @endif
        </dl>
    </details>
</li>
