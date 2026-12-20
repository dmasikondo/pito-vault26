{{--
    <x-report.conversation :report="$report" :messages="$messages" :draft="$draft" :sent="$messageSent" :errors="$errors" />

    The reporter's side of the conversation on the tracking page. Staff are
    only ever shown as "Case handler". The form works without JavaScript; with
    it, new messages appear while the page is open, files can be previewed and
    removed before sending, and the typed message stays on the page if sending
    fails.
--}}
@props(['report', 'messages', 'draft' => '', 'sent' => false, 'errors'])

@php
    $maxLength = \App\Models\ReportMessage::MAX_LENGTH;
    $maxFiles = (int) config('pitovault.attachments.max_files');
    $proof = \App\Support\PublicFormLimits::proofFor($report->tracking_token);
@endphp

<section
    id="messages"
    class="mb-8 scroll-mt-20"
    aria-labelledby="messages-title"
    x-data="{
        latestId: {{ (int) $messages->max('id') }},
        open: @js($report->isOpen()),
        sent: @js((bool) $sent),
        checking: false,
        stopped: false,
        announcement: '',
        message: @js($draft),
        sending: false,
        problems: [],
        ...evidenceFiles({
            maxFiles: {{ $maxFiles }},
            maxBytes: {{ (int) config('pitovault.attachments.max_kilobytes') * 1024 }},
            messages: @js(\App\Support\EvidenceMessages::all()),
        }),
        t: @js([
            'newMessage' => __('New message from the case handler.'),
            'newMessages' => __(':count new messages from the case handler.'),
            'listAnd' => __(':items and :last'),
            'identityWarning' => __('Your message seems to include :list. Details like this could identify you. Remove them unless you are happy to be identified.'),
            'tooLarge' => __('Your files are too large to send. Each file must be 2 MB or smaller.'),
            'expired' => __('This page has expired, so your message was not sent. Copy your message, then track your report again.'),
            'failed' => __('Something went wrong and your message was not sent. Please try again.'),
            'offline' => __('Your message was not sent. Check your connection and try again. Keep this page open so you don\'t lose what you wrote.'),
        ]),
        {{-- Checked in the browser only, as on the report form. --}}
        identityPatterns: @js(\App\Support\IdentifyingDetails::patterns()),

        init() {
            const timer = setInterval(() => this.checkForMessages(), 10000);
            const onVisible = () => this.checkForMessages();

            document.addEventListener('visibilitychange', onVisible);
            window.addEventListener('pagehide', () => {
                clearInterval(timer);
                document.removeEventListener('visibilitychange', onVisible);
                this.stopped = true;
                this.clearFiles();
            });
        },
        {{-- Ask for messages newer than the newest shown. Sent in the body, like every form here, so the token never appears in an address. --}}
        async checkForMessages() {
            if (this.stopped || this.checking || document.visibilityState !== 'visible') return;

            this.checking = true;

            try {
                const data = new FormData(document.getElementById('refresh-messages'));
                data.set('after', this.latestId);

                const response = await fetch(@js(route('report.track.messages.latest')), {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    body: data,
                });

                {{-- The page has expired or the report is gone: stop quietly. Check for new messages still works. --}}
                if (!response.ok) {
                    if (response.status !== 429) this.stopped = true;
                    return;
                }

                const result = await response.json();

                if (result.html !== undefined) this.showMessages(result.html, result.latest_id);
                this.open = result.open;
            } catch (error) {
                {{-- Offline for a moment: try again next time. --}}
            } finally {
                this.checking = false;
            }
        },
        showMessages(html, latestId) {
            const fromCaseHandler = [...new DOMParser().parseFromString(html, 'text/html').querySelectorAll('[data-message=staff]')]
                .filter((item) => Number(item.dataset.messageId) > this.latestId).length;

            this.$refs.messageList.innerHTML = html;
            this.latestId = latestId;

            if (fromCaseHandler) {
                this.announcement = fromCaseHandler === 1 ? this.t.newMessage : this.t.newMessages.replace(':count', fromCaseHandler);
            }
        },
        identityWarning() {
            const found = Object.entries(this.identityPatterns)
                .filter(([, pattern]) => new RegExp(pattern, 'i').test(this.message))
                .map(([label]) => label);
            if (!found.length) return '';

            const list = found.length === 1 ? found[0] : this.t.listAnd.replace(':items', found.slice(0, -1).join(', ')).replace(':last', found[found.length - 1]);

            return this.t.identityWarning.replace(':list', list);
        },
        async send(form) {
            if (this.sending || !this.open) return;

            this.sending = true;
            this.sent = false;
            this.problems = [];

            try {
                const data = new FormData(form);
                this.appendFilesTo(data);

                const response = await fetch(form.action, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    body: data,
                });
                const result = await response.json().catch(() => ({}));

                if (response.ok && result.sent) {
                    this.message = '';
                    this.clearFiles();
                    form.elements.submission_id.value = result.submission_id;
                    this.sent = true;
                    this.sending = false;
                    await this.checkForMessages();
                    return;
                }

                this.problems = result.errors ? [...new Set(Object.values(result.errors).flat())] : [({
                    413: this.t.tooLarge,
                    419: this.t.expired,
                })[response.status] ?? this.t.failed];

                if (response.status === 409) this.open = false;
            } catch (error) {
                this.problems = [this.t.offline];
            }

            this.sending = false;
        },
    }"
>
    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <h2 id="messages-title" class="text-base font-semibold text-zinc-800 dark:text-zinc-200">{{ __('Messages') }}</h2>

        <form id="refresh-messages" method="POST" action="{{ route('report.track.submit') }}#messages">
            @csrf
            <input type="hidden" name="token" value="{{ $report->tracking_token }}" />
            <input type="hidden" name="proof" value="{{ $proof }}" />
            <input type="hidden" name="sent" value="0" />
            <flux:button type="submit" variant="ghost" size="sm" icon="arrow-path">{{ __('Check for new messages') }}</flux:button>
        </form>
    </div>

    <p class="sr-only" role="status" aria-live="polite" x-text="announcement"></p>

    <div class="rounded-2xl border border-zinc-200 bg-white p-5 card-stack dark:border-zinc-700 dark:bg-zinc-900 sm:p-6">
        <p
            role="status"
            x-show="sent"
            @unless ($sent) style="display: none" @endunless
            class="mb-5 flex items-start gap-2 rounded-lg bg-green-50 p-3 text-sm text-green-800 dark:bg-green-950/40 dark:text-green-200"
        >
            <flux:icon.check-circle variant="micro" class="mt-0.5 size-4 shrink-0" />
            {{ __('Your message was sent. Replies appear here while this page is open. Otherwise, come back with your tracking token to read them.') }}
        </p>

        <div x-ref="messageList">
            <x-report.message-list :messages="$messages" />
        </div>

        @if ($report->isOpen())
            <form
                method="POST"
                action="{{ route('report.track.message') }}#messages"
                enctype="multipart/form-data"
                class="mt-6 border-t border-zinc-100 pt-5 dark:border-zinc-800"
                x-on:submit.prevent="send($el)"
            >
                @csrf
                <input type="hidden" name="token" value="{{ $report->tracking_token }}" />
                <input type="hidden" name="proof" value="{{ $proof }}" />
                <input type="hidden" name="submission_id" value="{{ Str::uuid() }}" />

                <p x-show="!open" style="display: none" role="alert" class="mb-4 rounded-lg bg-zinc-50 p-3 text-sm text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">
                    {{ __('This case has just been finished, so no more messages can be sent. If you have something to add, submit a new report and mention this one\'s subject and date.') }}
                </p>

                <label for="message" class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">{{ __('Write a message') }}</label>
                <x-rich-text
                    id="message"
                    name="message"
                    :value="$draft"
                    x-model="message"
                    rows="4"
                    required
                    :maxlength="$maxLength"
                    describedby="message-help"
                    placeholder="{{ __('Answer a question, or add something you left out') }}"
                />
                <p id="message-help" class="mt-1.5 text-xs text-zinc-500 dark:text-zinc-400">
                    {{ __('Don\'t include your name or anything that only you would know. Messages are encrypted, and can\'t be changed once sent.') }}
                </p>
                <p x-show="identityWarning()" x-text="identityWarning()" style="display: none" role="status" class="mt-2 rounded-lg bg-gold-50 p-3 text-xs text-gold-900 dark:bg-gold-900/30 dark:text-gold-100"></p>

                <label for="message-files" class="mb-1.5 mt-4 block text-sm font-medium text-zinc-700 dark:text-zinc-300">{{ __('Add evidence') }} <span class="font-normal text-zinc-500 dark:text-zinc-400">{{ __('(optional, up to :count files)', ['count' => $maxFiles]) }}</span></label>
                <x-report.evidence-picker id="message-files" disabled="sending" aria-describedby="message-files-help">
                    <p id="message-files-help" class="mt-1.5 text-xs text-zinc-500 dark:text-zinc-400">
                        {{ __('Photos (JPG, PNG, WEBP) or PDFs, 2 MB each. Hidden photo details such as GPS location are removed. PDFs are not changed, so check them for an author\'s name first.') }}
                    </p>
                </x-report.evidence-picker>

                @if ($errors->any())
                    <div role="alert" class="mt-3 space-y-1 text-sm text-red-600 dark:text-red-400" x-show="!sending && !sent && !problems.length">
                        @foreach (array_unique($errors->all()) as $problem)
                            <p>{{ $problem }}</p>
                        @endforeach
                        <p class="text-xs">{{ __('If you chose files, choose them again. They are not kept when there is a problem.') }}</p>
                    </div>
                @endif
                <div role="alert" class="mt-3 space-y-1 text-sm text-red-600 dark:text-red-400">
                    <template x-for="problem in problems" :key="problem"><p x-text="problem"></p></template>
                </div>

                <flux:button type="submit" variant="primary" class="mt-4 w-full sm:w-auto" icon="paper-airplane" x-bind:disabled="sending || !open">
                    <span x-text="sending ? @js(__('Sending…')) : @js(__('Send message'))">{{ __('Send message') }}</span>
                </flux:button>
            </form>
        @else
            <div class="mt-6 border-t border-zinc-100 pt-5 text-sm text-zinc-600 dark:border-zinc-800 dark:text-zinc-400">
                @error('message')
                    <p role="alert" class="mb-2 text-red-600 dark:text-red-400">{{ $message }}</p>
                    @if ($draft !== '')
                        <p class="mb-3 whitespace-pre-line break-words rounded-lg bg-zinc-50 p-3 dark:bg-zinc-800">{{ $draft }}</p>
                    @endif
                @enderror
                <p>{{ __('This case is finished, so no more messages can be sent. If you have something to add, submit a new report and mention this one\'s subject and date.') }}</p>
            </div>
        @endif
    </div>

    <x-report.file-preview-dialog note="Preview only. This file has not been sent yet." />
</section>
