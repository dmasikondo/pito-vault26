{{--
    <x-staff.translatable-text :text="$report->body" class="mt-2 text-sm">
        <x-slot:heading><h3>…</h3></x-slot:heading>
    </x-staff.translatable-text>

    Text a reporter wrote (the report description or a message), shown with a
    "Translate to English" link beside its heading. The link opens a popover
    with the steps for Chrome's own Translate and, where Chrome can do it on the
    device, a "Translate here" button (resources/js/description-translator.js).
    The translation is made in the investigator's browser, shown under the
    original and never saved or sent anywhere by PitoVault.
--}}
@props([
    'text',
])

<div
    x-data="{ ...deviceTranslation({ messages: {
        detecting: @js(__('Checking the language…')),
        alreadyEnglish: @js(__('This text already looks like English.')),
        unavailable: @js(__('Chrome can\'t translate this language on this device. Use the steps above.')),
        downloading: @js(__('Downloading Chrome\'s translation model… :percent%')),
        translating: @js(__('Translating…')),
        failed: @js(__('Translation failed. Use Chrome\'s Translate instead.')),
    } }) }"
    data-translatable-text
>
    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
        {{ $heading ?? '' }}

        <flux:dropdown position="bottom" align="end">
            <button type="button" class="inline-flex items-center gap-1 rounded text-xs font-medium text-brand-700 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 dark:text-brand-300" data-translate-link>
                <flux:icon.language variant="micro" class="size-4" />
                {{ __('Translate to English') }}
            </button>

            <div popover="manual" class="w-80 max-w-[calc(100vw-2rem)] rounded-lg border border-zinc-200 bg-white p-4 text-sm font-normal text-zinc-700 shadow-xs dark:border-zinc-600 dark:bg-zinc-700 dark:text-zinc-200" data-translate-help>
                <p class="font-semibold text-zinc-900 dark:text-white">{{ __('Translate with Chrome') }}</p>

                <p class="mt-2"><span class="font-medium">{{ __('On a computer:') }}</span> {!! __('select the text, right-click it and choose :selection, or right-click anywhere and choose :page. Chrome may also show a Translate icon in the address bar.', ['selection' => '<strong>'.e(__('Translate selection to English')).'</strong>', 'page' => '<strong>'.e(__('Translate to English')).'</strong>']) !!}</p>
                <p class="mt-2"><span class="font-medium">{{ __('On a phone:') }}</span> {!! __('tap :more and then :translate.', ['more' => '<strong>'.e(__('More')).'</strong> (⋮)', 'translate' => '<strong>'.e(__('Translate')).'</strong>']) !!}</p>

                <p class="mt-3 flex gap-1.5 text-xs text-zinc-500 dark:text-zinc-300">
                    <flux:icon.information-circle variant="micro" class="mt-px size-4 shrink-0" />
                    {{ __('Chrome\'s Translate uses Google Translate, so the page text is sent to Google.') }}
                </p>

                <div x-show="supported" style="display: none" class="mt-3 border-t border-zinc-200 pt-3 dark:border-zinc-600">
                    <flux:button size="sm" icon="language" x-on:click="translate()" x-bind:disabled="translating">{{ __('Translate here') }}</flux:button>
                    <p class="mt-1.5 text-xs text-zinc-500 dark:text-zinc-300">{{ __('Translated on this device. Nothing is sent anywhere.') }}</p>
                </div>
            </div>
        </flux:dropdown>
    </div>

    <x-formatted-text :text="$text" x-ref="original" {{ $attributes }} />

    <p x-show="status" x-text="status" style="display: none" role="status" class="mt-2 text-xs text-zinc-500 dark:text-zinc-400"></p>

    <div x-show="translated" style="display: none" lang="en" translate="no" class="mt-3 max-w-prose rounded-lg border border-brand-200 bg-brand-50/60 p-3 dark:border-brand-900 dark:bg-brand-950/30">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-xs text-zinc-600 dark:text-zinc-300">{{ __('English translation, made on this device. It may be inaccurate. The original above is the record.') }}</p>
            <button type="button" x-on:click="hideTranslation()" class="rounded text-xs font-medium text-brand-700 hover:underline focus-visible:outline-2 focus-visible:outline-brand-600 dark:text-brand-300">{{ __('Hide translation') }}</button>
        </div>
        <div wire:ignore x-ref="translation" class="mt-2 text-sm leading-relaxed text-zinc-800 dark:text-zinc-200"></div>
    </div>
</div>
