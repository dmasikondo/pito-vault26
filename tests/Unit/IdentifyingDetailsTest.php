<?php

namespace Tests\Unit;

use App\Support\IdentifyingDetails;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IdentifyingDetailsTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function identifyingText(): array
    {
        return [
            'email' => ['Write to me at tendai.moyo@example.ac.zw', 'an email address'],
            'local mobile' => ['Call 077 123 4567 after work', 'a phone number'],
            'international mobile' => ['My number is +263 77 123 4567', 'a phone number'],
            'foreign number' => ['Reach me on +44 20 7946 0958', 'a phone number'],
            'national ID' => ['ID 63-123456A42 was used on the form', 'a national ID number'],
            'name' => ['My name is Tendai and I work in stores', 'your name or staff/student number'],
            'student number' => ['my student number is on the list', 'your name or staff/student number'],
            'only witness' => ["I'm the only one who saw the transfer", 'your name or staff/student number'],
        ];
    }

    #[DataProvider('identifyingText')]
    public function test_it_finds_identifying_details(string $text, string $expected): void
    {
        $this->assertContains($expected, IdentifyingDetails::find($text));
    }

    public function test_ordinary_report_text_is_not_flagged(): void
    {
        $text = 'In March 2026 the procurement officer paid USD 12,500 for 300 desks that never arrived. '
            .'Order 2026-0457 was approved on 14/03/2026 by the head of department.';

        $this->assertSame([], IdentifyingDetails::find($text));
    }

    public function test_it_reports_each_kind_of_detail_once(): void
    {
        $found = IdentifyingDetails::find('Email a@b.co or c@d.co, or call 0771234567');

        $this->assertSame(['an email address', 'a phone number'], $found);
    }
}
