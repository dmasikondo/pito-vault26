{{--
    <x-report.conversation :report="$report" :messages="$messages" :draft="$draft" :sent="$messageSent" :errors="$errors" />

    The reporter's side of the conversation on the tracking page. Staff are
    only ever shown as "Case handler". The form works without JavaScript; with
    it, the typed message stays on the page if sending fails.
--}}
@props(['report', 'messages', 'draft' => '', 'sent' => false, 'errors'])

@php
    $maxLength = \App\Models\ReportMessage::MAX_LENGTH;
    $maxFiles = (int) config('pitovault.attachments.max_files');
    $proof = \App\Support\PublicFormLimits::proofFor($report->tracking_token);
@endphp

<section id="messages" class="mb-8 scroll-mt-20" aria-labelledby="messages-title">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <h2 id="messages-title" class="text-base font-semibold text-zinc-800 dark:text-zinc-200">Messages</h2>

        <form id="refresh-messages" method="POST" action="{{ route('report.track.submit') }}#messages">
            @csrf
            <input type="hidden" name="token" value="{{ $report->tracking_token }}" />
            <input type="hidden" name="proof" value="{{ $proof }}" />
            <input type="hidden" name="sent" value="0" />
            <flux:button type="submit" variant="ghost" size="sm" icon="arrow-path">Check for new messages</flux:button>
        </form>
    </div>

    <div class="rounded-2xl border border-zinc-200 bg-white p-5 card-stack dark:border-zinc-700 dark:bg-zinc-900 sm:p-6">
        @if ($sent)
            <p role="status" class="mb-5 flex items-start gap-2 rounded-lg bg-green-50 p-3 text-sm text-green-800 dark:bg-green-950/40 dark:text-green-200">
                <flux:icon.check-circle variant="micro" class="mt-0.5 size-4 shrink-0" />
                Your message was sent. Come back with your tracking token to read the reply.
            </p>
        @endif

        @if ($messages->isEmpty())
            <p class="text-sm text-zinc-500 dark:text-zinc-400">No messages yet. If the people handling your case have a question, it will appear here.</p>
        @else
            <ol class="space-y-4">
                @foreach ($messages as $message)
                    <li @class(['flex', 'justify-end' => $message->from_reporter]) data-message="{{ $message->from_reporter ? 'reporter' : 'staff' }}">
                        <div @class([
                            'max-w-[85%] rounded-2xl px-4 py-3',
                            'bg-brand-50 dark:bg-brand-950/50' => $message->from_reporter,
                            'bg-zinc-100 dark:bg-zinc-800' => ! $message->from_reporter,
                        ])>
                            <p class="text-xs font-semibold text-zinc-600 dark:text-zinc-300">{{ $message->from_reporter ? 'You' : 'Case handler' }}</p>
                            <p class="mt-1 whitespace-pre-line break-words text-sm text-zinc-800 dark:text-zinc-100">{{ $message->body }}</p>
                            @if ($message->attachments_count > 0)
                                <p class="mt-2 flex items-center gap-1 text-xs text-zinc-600 dark:text-zinc-300">
                                    <flux:icon.paper-clip variant="micro" class="size-4" />
                                    {{ $message->attachments_count }} {{ str('file')->plural($message->attachments_count) }} sent
                                </p>
                            @endif
                            <time datetime="{{ $message->created_at->toIso8601String() }}" class="mt-1 block text-xs text-zinc-500 dark:text-zinc-400">{{ $message->created_at->format('d M Y, H:i T') }}</time>
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif

        @if ($report->isOpen())
            <form
                method="POST"
                action="{{ route('report.track.message') }}#messages"
                enctype="multipart/form-data"
                class="mt-6 border-t border-zinc-100 pt-5 dark:border-zinc-800"
                x-data="{
                    message: @js($draft),
                    sending: false,
                    problems: [],
                    {{-- Checked in the browser only, as on the report form. --}}
                    identityPatterns: @js(\App\Support\IdentifyingDetails::patterns()),

                    identityWarning() {
                        const found = Object.entries(this.identityPatterns)
                            .filter(([, pattern]) => new RegExp(pattern, 'i').test(this.message))
                            .map(([label]) => label);
                        if (!found.length) return '';

                        const list = found.length === 1 ? found[0] : found.slice(0, -1).join(', ') + ' and ' + found[found.length - 1];

                        return `Your message seems to include ${list}. Details like this could identify you. Remove them unless you are happy to be identified.`;
                    },
                    async send(form) {
                        if (this.sending) return;

                        this.sending = true;
                        this.problems = [];

                        try {
                            const response = await fetch(form.action, {
                                method: 'POST',
                                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                                body: new FormData(form),
                            });
                            const result = await response.json().catch(() => ({}));

                            if (response.ok && result.sent) {
                                const refresh = document.getElementById('refresh-messages');
                                refresh.elements.sent.value = '1';
                                refresh.submit();
                                return;
                            }

                            this.problems = result.errors ? [...new Set(Object.values(result.errors).flat())] : [({
                                413: 'Your files are too large to send. Each file must be 2 MB or smaller.',
                                419: 'This page has expired, so your message was not sent. Copy your message, then track your report again.',
                            })[response.status] ?? 'Something went wrong and your message was not sent. Please try again.'];
                        } catch (error) {
                            this.problems = ['Your message was not sent. Check your connection and try again. Keep this page open so you don\'t lose what you wrote.'];
                        }

                        this.sending = false;
                    },
                }"
                x-on:submit.prevent="send($el)"
            >
                @csrf
                <input type="hidden" name="token" value="{{ $report->tracking_token }}" />
                <input type="hidden" name="proof" value="{{ $proof }}" />
                <input type="hidden" name="submission_id" value="{{ Str::uuid() }}" />

                <label for="message" class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Write a message</label>
                <textarea
                    id="message"
                    name="message"
                    rows="4"
                    required
                    maxlength="{{ $maxLength }}"
                    x-model="message"
                    aria-describedby="message-help"
                    placeholder="Answer a question, or add something you left out"
                    class="w-full rounded-lg border border-zinc-300 bg-white px-3.5 py-2.5 text-sm text-zinc-900 outline-none transition placeholder:text-zinc-400 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-100"
                >{{ $draft }}</textarea>
                <p id="message-help" class="mt-1.5 text-xs text-zinc-500 dark:text-zinc-400">
                    Don't include your name or anything that only you would know. Messages are encrypted, and can't be changed once sent.
                </p>
                <p x-show="identityWarning()" x-text="identityWarning()" style="display: none" role="status" class="mt-2 rounded-lg bg-gold-50 p-3 text-xs text-gold-900 dark:bg-gold-900/30 dark:text-gold-100"></p>

                <label for="message-files" class="mb-1.5 mt-4 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Add evidence <span class="font-normal text-zinc-500 dark:text-zinc-400">(optional, up to {{ $maxFiles }} files)</span></label>
                <input
                    id="message-files"
                    name="attachments[]"
                    type="file"
                    multiple
                    accept="image/jpeg,image/png,image/webp,application/pdf"
                    aria-describedby="message-files-help"
                    class="block w-full rounded-lg border border-zinc-300 bg-white text-sm text-zinc-700 file:mr-3 file:border-0 file:bg-brand-50 file:px-3.5 file:py-2.5 file:text-sm file:font-medium file:text-brand-700 hover:file:bg-brand-100 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-300 dark:file:bg-brand-950 dark:file:text-brand-200"
                />
                <p id="message-files-help" class="mt-1.5 text-xs text-zinc-500 dark:text-zinc-400">
                    Photos (JPG, PNG, WEBP) or PDFs, 2 MB each. Hidden photo details such as GPS location are removed. PDFs are not changed, so check them for an author's name first.
                </p>

                @if ($errors->any())
                    <div role="alert" class="mt-3 space-y-1 text-sm text-red-600 dark:text-red-400" x-show="!sending && !problems.length">
                        @foreach (array_unique($errors->all()) as $problem)
                            <p>{{ $problem }}</p>
                        @endforeach
                        <p class="text-xs">If you chose files, choose them again. They are not kept when there is a problem.</p>
                    </div>
                @endif
                <div role="alert" class="mt-3 space-y-1 text-sm text-red-600 dark:text-red-400">
                    <template x-for="problem in problems" :key="problem"><p x-text="problem"></p></template>
                </div>

                <flux:button type="submit" variant="primary" class="mt-4 w-full sm:w-auto" icon="paper-airplane" x-bind:disabled="sending">
                    <span x-text="sending ? 'Sending…' : 'Send message'">Send message</span>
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
                <p>This case is finished, so no more messages can be sent. If you have something to add, submit a new report and mention this one's subject and date.</p>
            </div>
        @endif
    </div>
</section>
