<?php

namespace Tests\Unit;

use App\Support\RichText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RichTextTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function formattedText(): array
    {
        return [
            'plain' => ['The invoice was dated 3 March.', '<p>The invoice was dated 3 March.</p>'],
            'bold' => ['It was **twice** the price.', '<p>It was <strong>twice</strong> the price.</p>'],
            'italic' => ['Marked __urgent__ again', '<p>Marked <em>urgent</em> again</p>'],
            'underline' => ['Signed by ++the head++', '<p>Signed by <u>the head</u></p>'],
            'combined' => ['++**__all three__**++', '<p><u><strong><em>all three</em></strong></u></p>'],
            'side by side' => ['**a** and __b__', '<p><strong>a</strong> and <em>b</em></p>'],
            'lines' => ["First line\nSecond line", '<p>First line<br>Second line</p>'],
            'paragraphs' => ["First\n\nSecond", '<p>First</p><p>Second</p>'],
            'windows line breaks' => ["First\r\nSecond", '<p>First<br>Second</p>'],
            'bullets' => ["Items:\n- one\n- **two**\nAfter", '<p>Items:</p><ul><li>one</li><li><strong>two</strong></li></ul><p>After</p>'],
            'numbers' => ["1. first\n2. second", '<ol><li>first</li><li>second</li></ol>'],
            'list types change' => ["- a\n1. b", '<ul><li>a</li></ul><ol><li>b</li></ol>'],
            'unmatched marker' => ['Price 2**3 is odd', '<p>Price 2**3 is odd</p>'],
            'marker before a space' => ['** not bold**', '<p>** not bold**</p>'],
            'marker after a space' => ['**not bold **', '<p>**not bold **</p>'],
            'markers on different lines' => ["**start\nend**", '<p>**start<br>end**</p>'],
            'crossed markers' => ['**a __b** c__', '<p>**a <em>b** c</em></p>'],
            'escaped markers' => ['\*\*not bold\*\* and a\\\\b', '<p>**not bold** and a\b</p>'],
            'escaped bullet' => ['\- not a bullet', '<p>- not a bullet</p>'],
            'escaped number' => ['2025\. was the year', '<p>2025. was the year</p>'],
            'html is escaped' => ['<script>alert(1)</script> **<img src=x onerror=alert(1)>**', '<p>&lt;script&gt;alert(1)&lt;/script&gt; <strong>&lt;img src=x onerror=alert(1)&gt;</strong></p>'],
            'quotes are escaped' => ['"quoted" & \'single\'', '<p>&quot;quoted&quot; &amp; &#039;single&#039;</p>'],
            'empty' => ['', ''],
        ];
    }

    #[DataProvider('formattedText')]
    public function test_it_renders_only_safe_formatting(string $text, string $expected): void
    {
        $this->assertSame($expected, RichText::toHtml($text)->toHtml());
    }

    public function test_plain_text_drops_the_markers(): void
    {
        $this->assertSame(
            "Was it **this**? yes\n- one\n3. three",
            RichText::toPlainText("Was it \\*\\*this\\*\\*? **yes**\n- __one__\n3. ++three++"),
        );
    }
}
