<x-layouts::public title="Report submitted">

<div class="mx-auto max-w-lg px-4 py-16 text-center">

    {{-- Success icon --}}
    <div class="mx-auto mb-6 flex size-20 items-center justify-center rounded-full bg-green-100 dark:bg-green-900/40">
        <flux:icon.check-circle class="size-10 text-green-600 dark:text-green-400" />
    </div>

    <h1 class="mb-2 text-2xl font-bold text-zinc-900 dark:text-white">Report received</h1>
    <p class="mb-10 text-zinc-500 dark:text-zinc-400">
        Thank you for speaking up. Your report has been securely submitted and will be reviewed by our team.
    </p>

    {{-- Tracking token card --}}
    <div class="mb-8 rounded-2xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 p-6 text-left card-stack">
        <p class="mb-1 text-xs font-semibold uppercase tracking-wider text-zinc-400">Your tracking token</p>
        <x-report.token-copy :token="$report->tracking_token" class="mt-2" />

        <p class="mt-4 text-sm text-zinc-500 dark:text-zinc-400">
            <strong class="font-semibold text-zinc-700 dark:text-zinc-200">Save this token.</strong>
            It is the only way to check your report and to read questions from the people handling it. We cannot
            retrieve it if lost — it is not linked to your identity in any way.
        </p>

        @if ($receipt)
            <div class="mt-5 border-t border-zinc-100 pt-5 dark:border-zinc-800">
                <p class="mb-1 flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wider text-zinc-400">
                    <flux:icon.link variant="micro" class="size-4" /> Your receipt code
                </p>
                <x-report.token-copy :token="$receipt->receiptCode()" label="receipt code" size="sm" class="mt-2" />
                <p class="mt-3 text-sm text-zinc-500 dark:text-zinc-400">
                    Your report was sealed into our tamper-evident record{{ $report->attachments()->exists() ? ', together with your evidence' : '' }}.
                    Save this code with your token. When you track your report, check that the same code is shown:
                    if anyone changed your report, the code would no longer match.
                </p>
            </div>
        @endif
    </div>

    {{-- Report summary (no body content shown) --}}
    <div class="mb-8 rounded-xl bg-zinc-50 dark:bg-zinc-800/50 border border-zinc-200 dark:border-zinc-700 divide-y divide-zinc-200 dark:divide-zinc-700 text-left overflow-hidden">
        <div class="flex items-center gap-3 px-4 py-3">
            <span class="text-xs font-semibold uppercase tracking-wider text-zinc-400 w-24 shrink-0">Category</span>
            <span class="text-sm text-zinc-700 dark:text-zinc-300 font-medium">{{ $report->category->label() }}</span>
        </div>
        <div class="flex items-center gap-3 px-4 py-3">
            <span class="text-xs font-semibold uppercase tracking-wider text-zinc-400 w-24 shrink-0">Status</span>
            <x-report.tracking-badge :report="$report" />
        </div>
        <div class="flex items-center gap-3 px-4 py-3">
            <span class="text-xs font-semibold uppercase tracking-wider text-zinc-400 w-24 shrink-0">Submitted</span>
            <span class="text-sm text-zinc-700 dark:text-zinc-300">{{ $report->created_at->format('d M Y, H:i T') }}</span>
        </div>
    </div>

    {{-- Actions --}}
    <div class="flex flex-col gap-3 sm:flex-row sm:justify-center">
        <flux:button
            :href="url()->full()"
            variant="ghost"
            class="w-full sm:w-auto"
        >
            <flux:icon.arrow-path class="mr-1.5 size-4" />
            Refresh status
        </flux:button>
        <flux:button
            :href="route('report.create')"
            variant="primary"
            class="w-full sm:w-auto"
        >
            Submit another report
        </flux:button>
    </div>

    <p class="mt-10 text-xs text-zinc-400">
        To check your report status later, go to
        <a href="{{ route('report.track') }}" class="underline hover:text-zinc-600 dark:hover:text-zinc-300">
            {{ route('report.track') }}
        </a>
        and enter your tracking token. We can't alert you, so please check back every few days:
        we may have a question for you.
    </p>

</div>

</x-layouts::public>
