<?php

namespace Tests\Feature;

use App\Ai\Agents\HelpAssistant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Providers\Tools\WebSearch;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class HelpAssistantTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['safereport.ai.help_assistant_enabled' => true]);
    }

    public function test_the_page_is_not_found_when_the_assistant_is_disabled(): void
    {
        config(['safereport.ai.help_assistant_enabled' => false]);

        $this->get(route('help.ask'))->assertNotFound();
    }

    public function test_the_page_warns_visitors_not_to_share_details(): void
    {
        $this->get(route('help.ask'))
            ->assertOk()
            ->assertSee('data-ai-notice', escape: false)
            ->assertSee('Don\'t type any details about what happened', escape: false);
    }

    public function test_a_question_gets_an_answer_from_the_assistant(): void
    {
        HelpAssistant::fake(['Use the **Track a report** page with your token.'])->preventStrayPrompts();

        Livewire::test('pages::help.ask')
            ->set('question', 'How do I check my report?')
            ->call('ask')
            ->assertHasNoErrors()
            ->assertSet('question', '')
            ->assertSee('How do I check my report?')
            ->assertSeeHtml('<strong>Track a report</strong>');

        HelpAssistant::assertPrompted('How do I check my report?');
    }

    public function test_earlier_turns_are_sent_with_a_follow_up_question(): void
    {
        HelpAssistant::fake(['First answer.', 'Second answer.'])->preventStrayPrompts();

        Livewire::test('pages::help.ask')
            ->set('question', 'How do I report?')
            ->call('ask')
            ->set('question', 'And after that?')
            ->call('ask')
            ->assertCount('turns', 4);

        HelpAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === 'And after that?'
            && count($prompt->messages ?? []) >= 2);
    }

    public function test_a_question_with_identifying_details_is_never_sent(): void
    {
        HelpAssistant::fake()->preventStrayPrompts();

        Livewire::test('pages::help.ask')
            ->set('question', 'My number is 077 123 4567, can someone call me?')
            ->call('ask')
            ->assertHasErrors('question')
            ->assertSee('a phone number');

        HelpAssistant::assertNeverPrompted();
    }

    public function test_long_questions_are_rejected(): void
    {
        HelpAssistant::fake()->preventStrayPrompts();

        Livewire::test('pages::help.ask')
            ->set('question', str_repeat('a', 501))
            ->call('ask')
            ->assertHasErrors(['question' => 'max']);

        HelpAssistant::assertNeverPrompted();
    }

    public function test_visitors_are_limited_to_a_few_questions_a_minute(): void
    {
        config(['safereport.ai.questions_per_minute' => 2]);
        HelpAssistant::fake(['One.', 'Two.', 'Three.'])->preventStrayPrompts();

        Livewire::test('pages::help.ask')
            ->set('question', 'First?')->call('ask')->assertHasNoErrors()
            ->set('question', 'Second?')->call('ask')->assertHasNoErrors()
            ->set('question', 'Third?')->call('ask')
            ->assertHasErrors('question');

        HelpAssistant::assertPromptedTimes(2);
    }

    public function test_a_provider_failure_shows_a_friendly_message(): void
    {
        HelpAssistant::fake(fn () => throw new RuntimeException('Provider down'));

        Livewire::test('pages::help.ask')
            ->set('question', 'How do I report?')
            ->call('ask')
            ->assertSet('unavailable', true)
            ->assertSee('The assistant isn\'t available right now', escape: false)
            ->assertCount('turns', 0);
    }

    public function test_the_configured_provider_and_model_are_used(): void
    {
        config(['safereport.ai.provider' => 'groq', 'safereport.ai.model' => 'openai/gpt-oss-120b', 'safereport.ai.web_search' => false]);
        HelpAssistant::fake(['Answer.'])->preventStrayPrompts();

        Livewire::test('pages::help.ask')
            ->set('question', 'How do I track my report?')
            ->call('ask');

        HelpAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->provider->driver() === 'groq'
            && $prompt->model === 'openai/gpt-oss-120b');
    }

    public function test_the_assistant_answers_from_the_guide_sections_matching_the_question(): void
    {
        HelpAssistant::fake(['Answer.'])->preventStrayPrompts();

        Livewire::test('pages::help.ask')
            ->set('question', 'How do I track my report with the token?')
            ->call('ask');

        HelpAssistant::assertPrompted(function (AgentPrompt $prompt): bool {
            $instructions = (string) $prompt->agent->instructions();

            return str_contains($instructions, 'section="Tracking your report"')
                && mb_strlen($instructions) < config('safereport.ai.context_characters') + 3000;
        });
    }

    public function test_the_notice_names_the_configured_provider(): void
    {
        config(['safereport.ai.provider' => 'groq']);
        $this->get(route('help.ask'))->assertSee('an AI service run by Groq');

        config(['safereport.ai.provider' => 'anthropic']);
        $this->get(route('help.ask'))->assertSee('an AI service run by Anthropic');
    }

    public function test_web_search_is_offered_only_when_enabled_and_supported(): void
    {
        config(['safereport.ai.provider' => 'groq', 'safereport.ai.model' => 'openai/gpt-oss-120b', 'safereport.ai.web_search' => false]);
        $this->assertSame([], (new HelpAssistant)->tools());

        config(['safereport.ai.web_search' => true]);
        $tools = (new HelpAssistant)->tools();
        $this->assertCount(1, $tools);
        $this->assertInstanceOf(WebSearch::class, $tools[0]);
        $this->assertStringContainsString('From the web:', (string) (new HelpAssistant)->instructions());

        config(['safereport.ai.model' => 'llama-3.3-70b-versatile']);
        $this->assertSame([], (new HelpAssistant)->tools());

        config(['safereport.ai.provider' => 'mistral', 'safereport.ai.model' => 'mistral-large-latest']);
        $this->assertSame([], (new HelpAssistant)->tools());
        $this->assertStringNotContainsString('From the web:', (string) (new HelpAssistant)->instructions());
    }

    public function test_the_notice_mentions_web_search_only_when_it_is_on(): void
    {
        config(['safereport.ai.provider' => 'groq', 'safereport.ai.model' => 'openai/gpt-oss-120b', 'safereport.ai.web_search' => false]);
        $this->get(route('help.ask'))->assertDontSee('it may search the web');

        config(['safereport.ai.web_search' => true]);
        $this->get(route('help.ask'))->assertSee('it may search the web');
    }

    public function test_links_to_the_assistant_appear_only_when_it_is_enabled(): void
    {
        $this->get(route('home'))->assertSee('href="'.route('help.ask').'"', escape: false);
        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertSee('href="'.route('help.ask').'"', escape: false);

        config(['safereport.ai.help_assistant_enabled' => false]);

        $this->get(route('home'))->assertDontSee('href="'.route('help.ask').'"', escape: false);
        $this->get(route('dashboard'))->assertDontSee('href="'.route('help.ask').'"', escape: false);
    }
}
