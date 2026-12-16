<?php

use App\Models\IntegritySeal;
use App\Support\Integrity\IntegrityChain;
use App\Support\Integrity\IntegrityCheckHistory;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Integrity')] class extends Component {
    /** Also decrypt every evidence file and compare it with its fingerprint. */
    public bool $includeFiles = false;

    public function mount(): void
    {
        $this->authorize('viewAny', IntegritySeal::class);
    }

    /**
     * Check the whole chain now and keep the result as the latest check.
     */
    public function runCheck(IntegrityChain $chain, IntegrityCheckHistory $history): void
    {
        $this->authorize('viewAny', IntegritySeal::class);

        $result = $chain->verify(checkFiles: $this->includeFiles);
        $history->record($result, $this->includeFiles, Auth::user());

        unset($this->lastCheck);

        $result->passed()
            ? Flux::toast(variant: 'success', text: __('Check complete. All :count sealed records are unchanged.', ['count' => $result->sealsChecked]))
            : Flux::toast(variant: 'danger', text: trans_choice('Check complete. :count problem was found.|Check complete. :count problems were found.', count($result->problems), ['count' => count($result->problems)]));
    }

    /**
     * The latest check, from this page, the command line or the daily schedule.
     *
     * @return array{checked_at: string, checked_by: ?string, files_checked: bool, seals_checked: int, latest_sequence: ?int, latest_hash: ?string, problems: list<array{message: string, case_reference: ?string, report_uuid: ?string}>}|null
     */
    #[Computed]
    public function lastCheck(): ?array
    {
        return app(IntegrityCheckHistory::class)->latest();
    }
}; ?>

<div class="flex max-w-3xl flex-col gap-6">
    <div>
        <flux:heading size="xl" level="1">{{ __('Record integrity') }}</flux:heading>
        <flux:text class="mt-1">
            {{ __('Every report, evidence file, message and case update is sealed the moment it is saved. Each seal is linked to the one before it, like the links of a chain. A check recalculates every seal: if anyone changed, deleted or slipped in a record outside PitoVault, for example directly in the database, the check finds it.') }}
        </flux:text>
    </div>

    {{-- Latest result --}}
    @php $check = $this->lastCheck; @endphp
    @if ($check === null)
        <flux:callout icon="information-circle" data-integrity-status="none">
            <flux:callout.heading>{{ __('No check has been run yet') }}</flux:callout.heading>
            <flux:callout.text>{{ __('Select "Check now" below. Records are also checked automatically every day.') }}</flux:callout.text>
        </flux:callout>
    @elseif ($check['problems'] === [])
        <flux:callout variant="success" icon="check-badge" data-integrity-status="passed">
            <flux:callout.heading>{{ __('All records are unchanged') }}</flux:callout.heading>
            <flux:callout.text>
                {{ __('All :count sealed records matched their seals', ['count' => number_format($check['seals_checked'])]) }}{{ $check['files_checked'] ? __(', including the evidence files') : '' }}.
                {{ __('Checked :when by :who.', [
                    'when' => \Illuminate\Support\Facades\Date::parse($check['checked_at'])->diffForHumans(),
                    'who' => $check['checked_by'] ?? __('the daily automatic check'),
                ]) }}
            </flux:callout.text>
        </flux:callout>
    @else
        <flux:callout variant="danger" icon="exclamation-triangle" data-integrity-status="failed">
            <flux:callout.heading>
                {{ trans_choice(':count problem found|:count problems found', count($check['problems']), ['count' => count($check['problems'])]) }}
            </flux:callout.heading>
            <flux:callout.text>
                {{ __('Checked :when by :who. Some records no longer match their seals, which means they were changed, deleted or added outside PitoVault.', [
                    'when' => \Illuminate\Support\Facades\Date::parse($check['checked_at'])->diffForHumans(),
                    'who' => $check['checked_by'] ?? __('the daily automatic check'),
                ]) }}
            </flux:callout.text>
        </flux:callout>

        <flux:card>
            <flux:heading>{{ __('What was found') }}</flux:heading>
            {{-- A long list scrolls in its own box, so the next steps and "Check now" stay within reach --}}
            <div
                @if (count($check['problems']) > 25)
                    role="region" tabindex="0" aria-label="{{ __('What was found') }}" data-problems-scroll
                @endif
                @class(['mt-3', 'max-h-[32rem] overflow-y-auto overscroll-contain pe-3' => count($check['problems']) > 25])
            >
                <ul class="divide-y divide-zinc-100 text-sm dark:divide-zinc-800">
                    @foreach ($check['problems'] as $problem)
                        <li wire:key="problem-{{ $loop->index }}" class="flex flex-wrap items-start justify-between gap-2 py-2.5">
                            <span>{{ $problem['message'] }}</span>
                            @if ($problem['report_uuid'])
                                <flux:link :href="route('staff.reports.show', $problem['report_uuid'])" wire:navigate class="shrink-0 font-mono text-sm">
                                    {{ $problem['case_reference'] }}
                                </flux:link>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>

            <flux:separator class="my-4" />

            <flux:heading size="sm">{{ __('What to do next') }}</flux:heading>
            <ol class="mt-2 list-decimal space-y-1 ps-5 text-sm text-zinc-600 dark:text-zinc-400">
                <li>{{ __('Do not try to correct the affected cases yourself.') }}</li>
                <li>{{ __('Tell your technical administrator straight away and share this list. The same details are in the daily integrity email.') }}</li>
                <li>{{ __('Keep the daily integrity emails: their seal codes help show when the change happened.') }}</li>
            </ol>
        </flux:card>
    @endif

    {{-- Run a check --}}
    <flux:card class="flex flex-col gap-4">
        <div>
            <flux:heading>{{ __('Check now') }}</flux:heading>
            <flux:text class="mt-1">{{ __('A check only reads the records. It never changes anything, so it is safe to run at any time.') }}</flux:text>
        </div>

        <flux:checkbox
            wire:model="includeFiles"
            :label="__('Also check the evidence files')"
            :description="__('Opens every evidence file and confirms it is the file that was uploaded. This takes longer.')"
        />

        <div>
            <flux:button variant="primary" icon="shield-check" wire:click="runCheck" wire:loading.attr="disabled" wire:target="runCheck">
                <span wire:loading.remove wire:target="runCheck">{{ __('Check now') }}</span>
                <span wire:loading wire:target="runCheck">{{ __('Checking…') }}</span>
            </flux:button>
        </div>
    </flux:card>

    {{-- Latest seal --}}
    @if ($check !== null && $check['latest_hash'] !== null)
        <flux:card>
            <flux:heading>{{ __('Latest seal') }}</flux:heading>
            <flux:text class="mt-1">
                {{ __('This code changes every time a new record is sealed, and each daily integrity email contains the latest one. If a check ever fails, comparing these codes helps your technical administrator find when the change happened.') }}
            </flux:text>
            <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-[auto_1fr]">
                <dt class="text-zinc-500">{{ __('Seal number') }}</dt>
                <dd class="tabular-nums">#{{ number_format($check['latest_sequence']) }}</dd>
                <dt class="text-zinc-500">{{ __('Seal code') }}</dt>
                <dd class="break-all font-mono text-xs">{{ $check['latest_hash'] }}</dd>
            </dl>
        </flux:card>
    @endif

    <flux:text size="sm">{{ __('Records are also checked automatically every day at 06:00, and administrators receive the result by email.') }}</flux:text>
</div>
