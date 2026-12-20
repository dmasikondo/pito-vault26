{{--
    <x-report.quick-exit />
    <x-report.quick-exit standalone />

    Leaves for a neutral site and replaces this page in the browser history.
    The surrounding Alpine component must provide quickExit(), unless
    standalone is set: the button then handles leaving and the Esc key itself.
--}}
@props(['standalone' => false])

<div
    class="fixed bottom-4 right-4 z-50 flex flex-col items-end gap-1"
    @if ($standalone)
        x-data="{
            lastEscape: 0,
            quickExit() {
                document.querySelectorAll('form').forEach((form) => form.reset());

                // Don't tell the exit site where the visitor came from.
                const noReferrer = document.createElement('meta');
                noReferrer.name = 'referrer';
                noReferrer.content = 'no-referrer';
                document.head.append(noReferrer);

                window.location.replace(@js(config('pitovault.quick_exit_url')));
            },
            escapePressed() {
                // The first Esc closes an open file preview.
                if (document.querySelector('dialog[open]')) return;

                const now = Date.now();
                if (now - this.lastEscape < 800) this.quickExit();
                this.lastEscape = now;
            },
        }"
        x-on:keydown.escape.window="escapePressed()"
    @endif
>
    <a
        href="{{ config('pitovault.quick_exit_url') }}"
        x-on:click.prevent="quickExit()"
        rel="noreferrer"
        class="inline-flex items-center gap-1.5 rounded-full bg-red-600 px-4 py-2.5 text-sm font-semibold text-white shadow-lg shadow-red-900/30 transition hover:bg-red-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-500"
    >
        <flux:icon.arrow-right-start-on-rectangle variant="micro" class="size-4" />
        {{ __('Quick exit') }}
    </a>
    <span x-show="true" style="display: none" class="rounded bg-white/80 px-1.5 text-[11px] text-zinc-500 backdrop-blur dark:bg-zinc-900/80 dark:text-zinc-400">{{ __('or press Esc twice') }}</span>
</div>
