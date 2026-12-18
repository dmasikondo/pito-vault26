{{--
    <x-rich-text id="message" name="message" :value="$draft" x-model="message" maxlength="5000" />
    <x-rich-text id="staff-message" wire:model="message" :label="__('Write to the reporter')" :description="…" />

    A text box with bold, italic, underline, bullets and numbering. What is
    typed is saved as plain text with markers (see App\Support\RichText and
    resources/js/rich-text.js), never as HTML, and shown with <x-formatted-text>.

    The value can be bound with x-model or wire:model on the component. A
    `<label for="{id}">` elsewhere on the page, or the label prop, labels it.
    Without JavaScript it is an ordinary text box with the same name.
--}}
@props([
    'id',
    'name' => null,
    'value' => '',
    'maxlength' => null,
    'rows' => 4,
    'placeholder' => null,
    'label' => null,
    'description' => null,
    'required' => false,
    'counter' => true,
    'invalid' => false,
    'describedby' => null,
])

@php
    $model = $attributes->wire('model')->value();
    $describedBy = trim(($description ? "{$id}-description " : '').($describedby ?? ''));
    $field = 'w-full rounded-lg border bg-white px-3.5 py-2.5 text-sm text-zinc-900 outline-none transition placeholder:text-zinc-400 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 dark:bg-zinc-800 dark:text-zinc-100 '
        .($invalid || ($model && $errors->has($model)) ? 'border-red-400 dark:border-red-600' : 'border-zinc-300 dark:border-zinc-700');
    $tools = [
        ['bold', 'bold', 'Bold (Ctrl+B)'],
        ['italic', 'italic', 'Italic (Ctrl+I)'],
        ['underline', 'underline', 'Underline (Ctrl+U)'],
        ['insertUnorderedList', 'list-bullet', 'Bulleted list'],
        ['insertOrderedList', 'numbered-list', 'Numbered list'],
    ];
@endphp

<div
    x-data="richText({ value: {{ \Illuminate\Support\Js::from((string) $value) }} })"
    x-modelable="value"
    data-rich-text
    {{ $attributes->class('flex flex-col') }}
>
    @if ($label)
        <label id="{{ $id }}-label" for="{{ $id }}" class="mb-1.5 block text-sm font-medium text-zinc-800 dark:text-white">{{ $label }}</label>
    @endif
    @if ($description)
        <p id="{{ $id }}-description" class="-mt-0.5 mb-2 text-sm text-zinc-500 dark:text-zinc-400">{{ $description }}</p>
    @endif

    <div wire:ignore>
        {{-- With JavaScript: toolbar and editor. --}}
        <div x-show="true" style="display: none" @class(['overflow-hidden', $field, 'p-0!'])>
            <div role="toolbar" aria-label="Formatting" aria-controls="{{ $id }}" class="flex flex-wrap gap-0.5 border-b border-zinc-200 bg-zinc-50 p-1 dark:border-zinc-700 dark:bg-zinc-900/60">
                @foreach ($tools as [$command, $icon, $toolLabel])
                    <button
                        type="button"
                        x-on:mousedown.prevent
                        x-on:click="format('{{ $command }}')"
                        x-bind:aria-pressed="active.{{ $command }} ? 'true' : 'false'"
                        x-bind:class="active.{{ $command }} ? 'bg-zinc-200 text-zinc-900 dark:bg-zinc-700 dark:text-white' : 'text-zinc-500 hover:bg-zinc-100 hover:text-zinc-800 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-white'"
                        aria-label="{{ $toolLabel }}"
                        title="{{ $toolLabel }}"
                        class="flex size-8 items-center justify-center rounded-md transition focus-visible:outline-2 focus-visible:outline-brand-500"
                    >
                        <flux:icon :name="$icon" variant="mini" class="size-4" />
                    </button>
                    @if ($loop->index === 2)
                        <span class="mx-1 my-1.5 w-px bg-zinc-200 dark:bg-zinc-700" aria-hidden="true"></span>
                    @endif
                @endforeach
            </div>
            <div
                x-ref="editor"
                contenteditable="true"
                role="textbox"
                aria-multiline="true"
                @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
                @if ($required) aria-required="true" @endif
                @if ($placeholder) data-placeholder="{{ $placeholder }}" @endif
                spellcheck="true"
                x-on:input="changed()"
                x-on:paste="paste($event)"
                x-on:drop.prevent
                x-on:dragover.prevent
                style="min-height: {{ $rows * 1.5 + 1.25 }}rem"
                class="max-h-96 overflow-y-auto px-3.5 py-2.5 text-sm text-zinc-900 outline-none dark:text-zinc-100 [&_ol]:list-decimal [&_ol]:ps-5 [&_ul]:list-disc [&_ul]:ps-5 empty:before:pointer-events-none empty:before:text-zinc-400 empty:before:content-[attr(data-placeholder)]"
            ></div>
        </div>

        {{-- Without JavaScript: a plain text box. With it, this only carries the value. --}}
        <textarea
            x-ref="source"
            id="{{ $id }}"
            @if ($name) name="{{ $name }}" @endif
            rows="{{ $rows }}"
            @if ($maxlength) maxlength="{{ $maxlength }}" @endif
            @if ($required) required @endif
            @if ($placeholder) placeholder="{{ $placeholder }}" @endif
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            x-init="$el.hidden = true"
            class="{{ $field }} resize-y"
        >{{ $value }}</textarea>
    </div>

    @if ($counter && $maxlength)
        <p x-show="true" style="display: none" class="mt-1 text-right text-xs tabular-nums text-zinc-500 dark:text-zinc-400" x-bind:class="value.length > {{ (int) $maxlength }} && 'text-red-600! dark:text-red-400!'">
            <span x-text="value.length.toLocaleString()"></span> / {{ number_format((int) $maxlength) }}
        </p>
    @endif

    @if ($model)
        <flux:error :name="$model" />
    @endif
</div>
