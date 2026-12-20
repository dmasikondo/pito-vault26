{{--
    <x-report.message-list :messages="$messages" />

    The reporter's view of the conversation. Rendered on the tracking page and
    again by ReportController::latestMessages when the open page checks for
    new messages. Messages need attachments_count loaded.
--}}
@props(['messages'])

@if ($messages->isEmpty())
    <p class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('No messages yet. If the people handling your case have a question, it will appear here.') }}</p>
@else
    <ol class="space-y-4">
        @foreach ($messages as $message)
            <li @class(['flex', 'justify-end' => $message->from_reporter]) data-message="{{ $message->from_reporter ? 'reporter' : 'staff' }}" data-message-id="{{ $message->id }}">
                <div @class([
                    'max-w-[85%] rounded-2xl px-4 py-3',
                    'bg-brand-50 dark:bg-brand-950/50' => $message->from_reporter,
                    'bg-zinc-100 dark:bg-zinc-800' => ! $message->from_reporter,
                ])>
                    <p class="text-xs font-semibold text-zinc-600 dark:text-zinc-300">{{ $message->from_reporter ? __('You') : __('Case handler') }}</p>
                    <x-formatted-text :text="$message->body" class="mt-1 text-sm text-zinc-800 dark:text-zinc-100" />
                    @if ($message->attachments_count > 0)
                        <p class="mt-2 flex items-center gap-1 text-xs text-zinc-600 dark:text-zinc-300">
                            <flux:icon.paper-clip variant="micro" class="size-4" />
                            {{ trans_choice(':count file sent|:count files sent', $message->attachments_count) }}
                        </p>
                    @endif
                    <x-timestamp :at="$message->created_at" format="d M Y, H:i T" class="mt-1 block text-xs text-zinc-500 dark:text-zinc-400" />
                </div>
            </li>
        @endforeach
    </ol>
@endif
