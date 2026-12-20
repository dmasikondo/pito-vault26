{{--
    <x-report.file-preview-dialog note="Preview only. This file has not been sent yet." />

    Shows a photo or PDF in a dialog. Opened by a `preview-file` window event
    whose detail is {name, size, type} plus either `file` (a File still on the
    device) or `src` (an address to fetch it from, e.g. an evidence download).
    Either way the file is shown from a local blob: URL, so nothing is uploaded,
    saved to the device or served inline by this site. The URL is revoked on close.
--}}
@props(['note' => null])

<dialog
    x-ref="dialog"
    x-data="{
        previewing: null,
        url: null,
        loading: false,
        failed: false,
        defaultNote: @js($note),

        async open(detail) {
            this.release();
            this.previewing = {
                name: detail.name,
                size: detail.size ?? null,
                note: detail.note ?? this.defaultNote,
                isImage: String(detail.type).startsWith('image/'),
                isPdf: detail.type === 'application/pdf',
            };
            this.failed = false;
            this.$refs.dialog.showModal();

            if (detail.file) {
                this.url = URL.createObjectURL(detail.file);
                return;
            }

            this.loading = true;
            const requested = this.previewing;

            try {
                const response = await fetch(detail.src, { credentials: 'same-origin', cache: 'no-store' });
                if (!response.ok) throw new Error(response.status);

                const blob = await response.blob();
                {{-- Closed or replaced while loading. --}}
                if (this.previewing !== requested) return;

                this.url = URL.createObjectURL(new Blob([blob], { type: detail.type }));
            } catch (error) {
                if (this.previewing === requested) this.failed = true;
            }

            if (this.previewing === requested) this.loading = false;
        },
        close() {
            this.$refs.dialog.close();
        },
        release() {
            if (this.url) URL.revokeObjectURL(this.url);
            this.url = null;
            this.loading = false;
        },
        formatSize(bytes) {
            return (bytes / 1024 / 1024).toFixed(2) + ' MB';
        },
    }"
    x-on:preview-file.window="open($event.detail)"
    x-on:close="release(); previewing = null"
    x-on:click.self="close()"
    aria-labelledby="preview-title"
    data-file-preview
    class="m-auto w-[min(56rem,calc(100vw-2rem))] max-h-[calc(100vh-2rem)] overflow-hidden rounded-2xl bg-white p-0 text-zinc-900 shadow-2xl backdrop:bg-zinc-950/70 backdrop:backdrop-blur-sm dark:bg-zinc-900 dark:text-zinc-100"
>
    <template x-if="previewing">
        <div class="flex max-h-[calc(100vh-2rem)] flex-col">
            <div class="flex items-center gap-3 border-b border-zinc-200 px-4 py-3 dark:border-zinc-800">
                <div class="min-w-0 flex-1">
                    <p id="preview-title" class="truncate font-semibold" x-text="previewing.name"></p>
                    <p class="text-xs text-zinc-500 dark:text-zinc-400">
                        <span x-show="previewing.size" x-text="formatSize(previewing.size)"></span>
                        <span x-show="previewing.size && previewing.note">·</span>
                        <span x-text="previewing.note"></span>
                    </p>
                </div>
                <flux:button type="button" variant="ghost" size="sm" icon="x-mark" x-on:click="close()" aria-label="{{ __('Close preview') }}" />
            </div>

            <div class="min-h-0 flex-1 overflow-auto bg-zinc-100 dark:bg-zinc-950">
                <p x-show="loading" class="flex items-center justify-center gap-2 p-10 text-sm text-zinc-500 dark:text-zinc-400" role="status">
                    <flux:icon.loading class="size-5" />
                    {{ __('Opening the file…') }}
                </p>
                <p x-show="failed" class="p-10 text-center text-sm text-red-600 dark:text-red-400" role="alert">
                    {{ __('The file could not be opened. Check your connection and try again.') }}
                </p>
                <template x-if="url && previewing.isImage">
                    <img :src="url" :alt="@js(__('Preview of :name')).replace(':name', previewing.name)" class="mx-auto max-h-[75vh] w-auto object-contain" />
                </template>
                <template x-if="url && previewing.isPdf">
                    <iframe :src="url" :title="@js(__('Preview of :name')).replace(':name', previewing.name)" class="h-[75vh] w-full border-0 bg-white"></iframe>
                </template>
            </div>

            <div x-show="url && previewing.isPdf" class="border-t border-zinc-200 px-4 py-2.5 text-xs text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                {{ __('PDF not showing?') }}
                {!! __(':link. It is not uploaded or saved.', ['link' => '<a :href="url" target="_blank" rel="noopener" class="font-medium text-brand-700 hover:underline dark:text-brand-300">'.e(__('Open it in a new tab')).'</a>']) !!}
            </div>
        </div>
    </template>
</dialog>
