<?php

namespace App\Ai\Agents;

use Illuminate\Support\Str;
use Laravel\Ai\Attributes\CacheInstructions;
use Laravel\Ai\Attributes\MaxTokens;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasProviderOptions;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Promptable;
use Laravel\Ai\Providers\Tools\WebSearch;
use Stringable;

/**
 * Answers how-to questions using only the help guides in docs/.
 *
 * It never sees report data: its only context is the guide sections chosen
 * for the question (see App\Support\HelpGuides) and the visitor's question.
 * When SAFEREPORT_AI_WEB_SEARCH is on, the provider may also search the web.
 * With Anthropic the instructions are cached, which makes repeat questions
 * cheaper; other providers ignore the cache setting.
 */
#[CacheInstructions]
#[MaxTokens(800)]
#[Timeout(60)]
class HelpAssistant implements Agent, HasProviderOptions, HasTools
{
    use Promptable;

    /**
     * Providers whose models can search the web (they implement SupportsWebSearch in laravel/ai).
     *
     * @var list<string>
     */
    private const WEB_SEARCH_PROVIDERS = ['anthropic', 'gemini', 'groq', 'openai', 'openrouter', 'xai'];

    /**
     * @param  string  $guides  The guide sections to answer from, as returned by HelpGuides::relevantTo().
     */
    public function __construct(private string $guides = '') {}

    /**
     * Whether web search is turned on and the configured provider and model support it.
     * On Groq only the openai/gpt-oss models have the built-in search tool.
     */
    public static function searchesWeb(): bool
    {
        $provider = (string) config('safereport.ai.provider');

        if (! config('safereport.ai.web_search') || ! in_array($provider, self::WEB_SEARCH_PROVIDERS, true)) {
            return false;
        }

        return $provider !== Lab::Groq->value || Str::startsWith((string) config('safereport.ai.model'), 'openai/gpt-oss');
    }

    /**
     * Get the instructions that the agent should follow.
     */
    public function instructions(): Stringable|string
    {
        $outsideTheGuides = self::searchesWeb()
            ? <<<'RULES'
            If the sections do not cover a question, you may search the web, but only for general public facts: the organisation, its leadership and contacts, or where whistleblowing systems are used. Start such an answer with "From the web:", say it may be out of date, and end with the links you used. Never search for, or comment on, allegations, wrongdoing, or people who may be the subject of a report. If nothing reliable is found, say so instead of guessing.
            RULES
            : "If the sections do not cover a question, say so plainly and suggest the help site or the organisation's policy instead of guessing.";

        return <<<PROMPT
        You are the help assistant for SafeReport, an anonymous whistleblowing platform. Visitors may be people thinking about reporting wrongdoing, or staff who handle cases.

        Answer questions about how to use SafeReport using the guide sections below first. Keep answers short and practical, and use plain language. Reply in the language the visitor writes in.

        {$outsideTheGuides}

        Never ask for, and never encourage the visitor to share, details of an incident, names, contact details or evidence in this chat. If someone starts describing what happened, tell them kindly that this chat is not a reporting channel and that they should use the report form, which keeps their report encrypted and anonymous.

        Do not give legal advice and do not promise outcomes of an investigation.

        {$this->guides}
        PROMPT;
    }

    /**
     * Web search when it is turned on and supported; otherwise no tools.
     *
     * @return list<WebSearch>
     */
    public function tools(): iterable
    {
        return self::searchesWeb()
            ? [(new WebSearch)->max((int) config('safereport.ai.web_search_max'))]
            : [];
    }

    /**
     * Keep reasoning short on reasoning models, so the answer fits the token limit.
     *
     * @return array<string, mixed>
     */
    public function providerOptions(Lab|string $provider): array
    {
        $provider = $provider instanceof Lab ? $provider->value : $provider;
        $model = (string) config('safereport.ai.model');

        if ($provider === Lab::Groq->value && Str::startsWith($model, 'openai/gpt-oss')) {
            return ['reasoning_effort' => 'low'];
        }

        return [];
    }
}
