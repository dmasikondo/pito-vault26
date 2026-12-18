{{--
    <x-staff.evidence-preview-button :report="$report" :attachment="$attachment" :number="1" />
    <x-staff.evidence-preview-button :report="$report" :attachment="$attachment" :number="1" link />

    Opens an evidence file in the page's <x-report.file-preview-dialog>. The
    file is fetched from the download route and shown from a local blob: URL,
    so it is never served inline by this site. Only photos and PDFs are offered.
--}}
@props(['report', 'attachment', 'number', 'link' => false])

@php
    $detail = [
        'src' => route('staff.reports.attachments.show', [$report, $attachment]),
        'name' => __('Evidence :number', ['number' => $number]),
        'type' => $attachment->mime_type,
        'size' => $attachment->size,
    ];
@endphp

@if ($attachment->isImage() || $attachment->isPdf())
    @if ($link)
        <button
            type="button"
            x-data
            x-on:click="$dispatch('preview-file', {{ \Illuminate\Support\Js::from($detail) }})"
            data-evidence-preview
            {{ $attributes->class('font-medium text-zinc-800 underline decoration-zinc-800/20 underline-offset-[6px] hover:decoration-current dark:text-white dark:decoration-white/20') }}
        >{{ __('Preview') }}</button>
    @else
        <flux:button
            size="sm"
            icon="eye"
            x-data
            x-on:click="$dispatch('preview-file', {{ \Illuminate\Support\Js::from($detail) }})"
            data-evidence-preview
            {{ $attributes }}
        >{{ __('Preview') }}</flux:button>
    @endif
@endif
