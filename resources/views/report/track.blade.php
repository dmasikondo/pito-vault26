<x-layouts::public title="{{ __('Track a report') }}">

<div class="mx-auto max-w-lg px-4 py-16">

    <div class="mb-8 text-center">
        <div class="mx-auto mb-4 flex size-14 items-center justify-center rounded-full bg-blue-100 dark:bg-blue-900/40">
            <flux:icon.magnifying-glass class="size-7 text-blue-600 dark:text-blue-400" />
        </div>
        <h1 class="text-2xl font-bold text-zinc-900 dark:text-white">{{ __('Track your report') }}</h1>
        <p class="mt-2 text-zinc-500 dark:text-zinc-400">
            {{ __('Enter the tracking token you received when you submitted your report.') }}
        </p>
    </div>

    <div class="rounded-2xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 p-6 card-stack">
        <form method="POST" action="{{ route('report.track.submit') }}" novalidate>
            @csrf

            <div class="mb-5">
                <label for="token" class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">
                    {{ __('Tracking token') }}
                </label>
                <input
                    id="token"
                    name="token"
                    type="text"
                    value="{{ old('token') }}"
                    placeholder="XXXXXXXX-XXXXXXXX"
                    autocomplete="off"
                    spellcheck="false"
                    class="w-full rounded-lg border @error('token') border-red-400 dark:border-red-600 @else border-zinc-300 dark:border-zinc-700 @enderror
                           bg-white dark:bg-zinc-800 px-3.5 py-2.5 font-mono text-sm tracking-wider
                           text-zinc-900 dark:text-zinc-100 placeholder:text-zinc-400
                           focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 outline-none transition"
                    x-data
                    @input="$el.value = $el.value.toUpperCase().replace(/[^A-Z0-9\-]/g, '')"
                />
                <x-report.field-error name="token" />
                <p class="mt-1.5 text-xs text-zinc-400">
                    {!! __('Your token was shown on the confirmation page after submission. It looks like :example.', ['example' => '<code class="font-mono">AB12CD34-EF56GH78</code>']) !!}
                </p>
            </div>

            <flux:button type="submit" variant="primary" class="w-full" icon="magnifying-glass">
                {{ __('Look up report') }}
            </flux:button>
        </form>
    </div>

    <ul class="mt-6 divide-y divide-zinc-100 rounded-2xl border border-zinc-200 bg-white dark:divide-zinc-800 dark:border-zinc-700 dark:bg-zinc-900" aria-label="{{ __('With your token you can') }}">
        @foreach ([
            ['list-bullet', 'See where your case is', 'Each stage, with when it was reached.'],
            ['chat-bubble-left-right', 'Read and reply', 'Answer questions and send more evidence, without saying who you are.'],
            ['finger-print', 'Check your receipt', 'Confirm your report has not been changed.'],
        ] as [$icon, $title, $text])
            <li class="flex items-start gap-3 px-4 py-3">
                <flux:icon :name="$icon" class="mt-0.5 size-5 shrink-0 text-blue-600 dark:text-blue-400" />
                <div>
                    <p class="text-sm font-medium text-zinc-800 dark:text-zinc-200">{{ $title }}</p>
                    <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">{{ $text }}</p>
                </div>
            </li>
        @endforeach
    </ul>

    <div class="mt-6 flex items-start gap-3 rounded-xl bg-zinc-100 dark:bg-zinc-800/60 p-4">
        <flux:icon.information-circle class="mt-0.5 size-5 shrink-0 text-zinc-400" />
        <p class="text-xs text-zinc-500 dark:text-zinc-400">
            {{ __('Tracking tokens are not stored against your identity. We cannot look up your report on your behalf — only the person who holds the token can view it.') }}
        </p>
    </div>

</div>

</x-layouts::public>
