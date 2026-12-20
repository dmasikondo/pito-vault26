<?php

use App\Ai\Agents\HelpAssistant;
use App\Support\HelpGuides;
use App\Support\IdentifyingDetails;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::public')] #[Title('Ask a question')] class extends Component {
    /** How many earlier messages are sent with each new question (kept small for free-tier token limits). */
    private const HISTORY_LENGTH = 4;

    public string $question = '';

    /**
     * The conversation so far. It lives only in this page's state and is
     * never written to the database or the logs.
     *
     * @var list<array{role: 'user'|'assistant', content: string}>
     */
    public array $turns = [];

    public bool $unavailable = false;

    public function mount(): void
    {
        $this->ensureEnabled();
    }

    /**
     * Send the visitor's question to the help assistant.
     */
    public function ask(): void
    {
        $this->ensureEnabled();

        $this->validate(
            ['question' => ['required', 'string', 'max:'.config('pitovault.ai.max_question_length')]],
            [
                'question.required' => 'Please type a question.',
                'question.max' => 'Please keep your question under :max characters.',
            ],
        );

        $question = trim($this->question);

        $found = IdentifyingDetails::find($question);
        if ($found !== []) {
            $this->addError('question', 'Your question seems to include '.Str::of(implode(', ', $found))->replaceLast(', ', ' and ')
                .'. Please remove it before asking. This chat is not a way to report: use the report form, which keeps your report encrypted and anonymous.');

            return;
        }

        $allowed = RateLimiter::attempt(
            'help-assistant:'.session()->getId(),
            (int) config('pitovault.ai.questions_per_minute'),
            fn (): bool => true,
        );
        if (! $allowed) {
            $this->addError('question', 'You have asked a lot of questions in a short time. Please wait a minute and try again.');

            return;
        }

        // A follow-up such as "and after that?" is matched with the previous question too.
        $previousQuestion = collect($this->turns)->where('role', 'user')->last()['content'] ?? '';
        $guides = app(HelpGuides::class)->relevantTo(
            trim($previousQuestion.' '.$question),
            (int) config('pitovault.ai.context_characters'),
        );

        try {
            $answer = (string) (new HelpAssistant($guides))
                ->withMessages($this->turns)
                ->prompt($question, provider: config('pitovault.ai.provider'), model: config('pitovault.ai.model'));
        } catch (Throwable $exception) {
            // Record only what kind of failure happened, never the question. For a connection
            // failure the network error (e.g. a cURL certificate error) says what to fix.
            Log::warning('Help assistant unavailable.', array_filter([
                'exception' => class_basename($exception),
                'reason' => $exception instanceof ProviderConnectionException ? $exception->getPrevious()?->getMessage() : null,
            ]));
            $this->unavailable = true;

            return;
        }

        $this->unavailable = false;
        $this->turns[] = ['role' => 'user', 'content' => $question];
        $this->turns[] = ['role' => 'assistant', 'content' => $answer];
        $this->turns = array_values(array_slice($this->turns, -self::HISTORY_LENGTH));
        $this->question = '';
    }

    /**
     * Start a new conversation.
     */
    public function clear(): void
    {
        $this->reset('turns', 'question', 'unavailable');
        $this->resetErrorBag();
    }

    /**
     * The company that runs the configured AI provider, for the notice.
     */
    #[Computed]
    public function providerName(): string
    {
        $provider = (string) config('pitovault.ai.provider');

        return config('pitovault.ai.provider_names.'.$provider) ?? Str::headline($provider);
    }

    private function ensureEnabled(): void
    {
        abort_unless(config('pitovault.ai.help_assistant_enabled'), 404);
    }
}; ?>

<section class="mx-auto w-full max-w-3xl px-4 py-10 sm:px-6">
    <h1 class="text-2xl font-semibold tracking-tight">Ask a question</h1>
    <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
        Ask how to use PitoVault: how to report, how to track a report, or how cases are handled. Answers come from the
        <a href="{{ config('pitovault.docs_url') }}" class="font-medium text-brand-700 hover:underline dark:text-brand-300" rel="noopener" target="_blank">help guides</a>@if ($helpBackupUrl = \App\Support\HelpSite::backupUrl()) (or the <a href="{{ $helpBackupUrl }}" class="font-medium text-brand-700 hover:underline dark:text-brand-300">backup copy</a> if they don't open)@endif.
    </p>

    <div class="mt-4 flex gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm dark:border-amber-800 dark:bg-amber-950/30" data-ai-notice>
        <flux:icon.exclamation-triangle class="mt-0.5 size-5 shrink-0 text-amber-600 dark:text-amber-400" />
        <p class="text-amber-800 dark:text-amber-300">
            This assistant uses an AI service run by {{ $this->providerName }} and can make mistakes.
            @if (\App\Ai\Agents\HelpAssistant::searchesWeb())
                For questions the guides don't cover, it may search the web. Answers from the web are marked and may be out of date.
            @endif
            <strong>Don't type any details about what happened</strong>, names or contact details.
            To report something, use the <a href="{{ route('report.create') }}" class="font-medium underline">report form</a>, which keeps your report encrypted and anonymous.
        </p>
    </div>

    <div class="mt-6 space-y-4" aria-live="polite">
        @foreach ($turns as $index => $turn)
            @if ($turn['role'] === 'user')
                <div wire:key="turn-{{ $index }}" class="ml-auto max-w-[85%] rounded-xl bg-brand-600 px-4 py-2.5 text-sm text-white">
                    {{ $turn['content'] }}
                </div>
            @else
                <div wire:key="turn-{{ $index }}" class="max-w-[85%] space-y-2 rounded-xl border border-zinc-200 bg-white px-4 py-3 text-sm text-zinc-800 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200 [&_a]:underline [&_ol]:list-decimal [&_ol]:pl-5 [&_strong]:font-semibold [&_ul]:list-disc [&_ul]:pl-5">
                    {!! Str::markdown($turn['content'], ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}
                </div>
            @endif
        @endforeach

        <div wire:loading wire:target="ask" class="text-sm text-zinc-500 dark:text-zinc-400">Thinking…</div>

        @if ($unavailable)
            <p class="rounded-xl border border-zinc-200 bg-white px-4 py-3 text-sm dark:border-zinc-700 dark:bg-zinc-900" role="alert">
                The assistant isn't available right now. Please try again later, or read the
                <a href="{{ config('pitovault.docs_url') }}" class="font-medium text-brand-700 hover:underline dark:text-brand-300" rel="noopener" target="_blank">help guides</a>@if ($helpBackupUrl = \App\Support\HelpSite::backupUrl()) (or the <a href="{{ $helpBackupUrl }}" class="font-medium text-brand-700 hover:underline dark:text-brand-300">backup copy</a> if they don't open)@endif.
            </p>
        @endif
    </div>

    <form wire:submit="ask" class="mt-6 space-y-3">
        <flux:textarea
            wire:model="question"
            label="Your question"
            rows="3"
            maxlength="{{ config('pitovault.ai.max_question_length') }}"
            placeholder="e.g. How do I check the progress of my report?"
        />
        <div class="flex items-center gap-3">
            <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="ask">Ask</flux:button>
            @if ($turns !== [])
                <flux:button type="button" variant="ghost" wire:click="clear">Start again</flux:button>
            @endif
        </div>
    </form>
</section>
