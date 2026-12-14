<?php

namespace Tests\Unit;

use App\Support\HelpGuides;
use Tests\TestCase;

class HelpGuidesTest extends TestCase
{
    public function test_sections_come_from_the_english_guides_without_front_matter(): void
    {
        $sections = (new HelpGuides)->sections();

        $this->assertTrue($sections->contains(fn (array $section): bool => $section['file'] === 'reporting.md'
            && $section['heading'] === 'Tracking your report'));
        $this->assertFalse($sections->contains(fn (array $section): bool => str_contains($section['text'], 'title: ')));
        $this->assertSame('index.md', $sections->first()['file']);
    }

    public function test_the_most_relevant_sections_are_chosen_within_the_budget(): void
    {
        $guides = (new HelpGuides)->relevantTo('How do I track my report with the token?', 6000);

        $this->assertStringContainsString('section="Tracking your report"', $guides);
        $this->assertLessThanOrEqual(6000 + 2000, mb_strlen($guides));
    }

    public function test_a_question_matching_nothing_gets_the_introductory_guides(): void
    {
        $guides = (new HelpGuides)->relevantTo('zzzz qqqq', 4000);

        $this->assertStringContainsString('file="index.md"', $guides);
    }
}
