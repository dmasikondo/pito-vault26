{{--
    <x-report.evidence-picker id="attachments" disabled="uploading" :invalid="$errors->has('attachments')">
        Help text and server errors shown under the picker
    </x-report.evidence-picker>

    Choosing evidence files. The surrounding Alpine component must spread in
    evidenceFiles() (resources/js/evidence-files.js) and send this.files with
    appendFilesTo(). Without JavaScript this is a plain multi-file input; with
    it, files are added one at a time, listed, previewed and removed before
    sending. Previews open in <x-report.file-preview-dialog>, which the page
    must include. `disabled` is an Alpine expression.
--}}
@props([
    'id' => 'attachments',
    'name' => 'attachments[]',
    'disabled' => 'false',
    'invalid' => false,
    'previewNote' => null,
])

@php
    $previewNote ??= __('Preview only. This file has not been sent yet.');
@endphp

<input
    id="{{ $id }}"
    name="{{ $name }}"
    type="file"
    multiple
    accept="{{ implode(',', array_keys(\App\Models\ReportAttachment::MIME_EXTENSIONS)) }}"
    {{-- With JavaScript on, files are sent from the list below, not from the input. --}}
    x-init="$el.removeAttribute('name')"
    x-on:change="addFiles($event.target.files); $event.target.value = ''"
    x-bind:class="'sr-only'"
    {{ $attributes->merge(['class' => 'block w-full rounded-lg border bg-white text-sm text-zinc-700 file:mr-3 file:border-0 file:bg-brand-50 file:px-3.5 file:py-2.5 file:text-sm file:font-medium file:text-brand-700 hover:file:bg-brand-100 dark:bg-zinc-800 dark:text-zinc-300 dark:file:bg-brand-950 dark:file:text-brand-200 '.($invalid ? 'border-red-400 dark:border-red-600' : 'border-zinc-300 dark:border-zinc-700')]) }}
/>

<ul x-show="files.length" style="display: none" class="mb-2 space-y-2" data-evidence-list>
    <template x-for="(entry, index) in files" :key="entry.file.name + entry.file.size + index">
        <li class="flex items-center gap-3 rounded-lg border border-zinc-200 bg-zinc-50 p-2 dark:border-zinc-700 dark:bg-zinc-800/50">
            <button type="button" x-on:click="previewFile(index, @js($previewNote))" class="shrink-0 rounded-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-500" :aria-label="@js(__('Preview :name')).replace(':name', entry.file.name)">
                <template x-if="entry.isImage">
                    <img :src="entry.previewUrl" alt="" class="size-14 rounded-md object-cover ring-1 ring-zinc-200 transition hover:opacity-80 dark:ring-zinc-700" />
                </template>
                <template x-if="!entry.isImage">
                    <span class="flex size-14 items-center justify-center rounded-md bg-white ring-1 ring-zinc-200 transition hover:bg-brand-50 dark:bg-zinc-900 dark:ring-zinc-700">
                        <flux:icon.document-text class="size-7 text-red-500/80" />
                    </span>
                </template>
            </button>
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-medium text-zinc-800 dark:text-zinc-200" x-text="entry.file.name"></p>
                <p class="text-xs text-zinc-500 dark:text-zinc-400" x-text="(entry.isPdf ? 'PDF · ' : @js(__('Photo')) + ' · ') + formatSize(entry.file.size)"></p>
            </div>
            <flux:button type="button" variant="ghost" size="sm" icon="eye" x-on:click="previewFile(index, {{ \Illuminate\Support\Js::from($previewNote) }})">
                <span class="hidden sm:inline">{{ __('Preview') }}</span>
            </flux:button>
            <flux:button type="button" variant="ghost" size="sm" icon="x-mark" x-on:click="removeFile(index)" x-bind:disabled="{{ $disabled }}" aria-label="{{ __('Remove file') }}" />
        </li>
    </template>
</ul>

{{-- Drop zone (JavaScript only; without it the plain file input above is used) --}}
<div
    x-show="files.length < maxFiles"
    style="display: none"
    x-on:dragover.prevent="dragging = true"
    x-on:dragleave.prevent="dragging = false"
    x-on:drop.prevent="dropFiles($event, {{ $disabled }})"
    class="flex flex-col items-center gap-2 rounded-xl border-2 border-dashed px-4 py-6 text-center transition"
    :class="dragging
        ? 'border-brand-500 bg-brand-50 dark:bg-brand-950/40'
        : 'border-zinc-300 bg-zinc-50/60 dark:border-zinc-700 dark:bg-zinc-800/30'"
>
    <flux:icon.arrow-up-tray class="size-7 text-brand-500" />
    <p class="text-sm text-zinc-700 dark:text-zinc-300">
        {!! __(':drop, or', ['drop' => '<span class="font-medium">'.e(__('Drag and drop a file here')).'</span>']) !!}
    </p>
    <flux:button
        type="button"
        size="sm"
        icon="plus"
        x-on:click="document.getElementById({{ \Illuminate\Support\Js::from($id) }}).click()"
        x-bind:disabled="{{ $disabled }}"
    >
        <span x-text="files.length ? @js(__('Add another file')) : @js(__('Choose a file'))"></span>
    </flux:button>
</div>
<p x-show="true" style="display: none" class="mt-1.5 text-xs text-zinc-500 dark:text-zinc-400" x-text="@js(__(':count of :max files added')).replace(':count', files.length).replace(':max', maxFiles) + (files.length ? ' · ' + @js(__('select a file to preview it')) : '')"></p>

<p x-show="fileError" style="display: none" x-text="fileError" class="mt-1.5 text-xs text-red-600 dark:text-red-400" role="alert"></p>

{{ $slot }}
