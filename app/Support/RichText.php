<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * The simple formatting used in report descriptions, messages and case notes.
 *
 * Formatted text is stored as plain text with a few markers, never as HTML, so
 * nothing written by one side can load images, links or scripts on the other
 * side's screen. The editor (resources/js/rich-text.js) writes this format and
 * mirrors these rules to show it while typing; keep the two in step.
 *
 * - Each line is a line of text. "- " starts a bullet, "1. " (any number) a
 *   numbered item, and neighbouring items form one list.
 * - **bold**, __italic__ and ++underline++ pair up within one line. A marker
 *   opens only before a non-space and closes only after one; any marker
 *   without a partner is shown as typed.
 * - A backslash shows the next \ * _ + - or . as typed.
 *
 * Plain text written before formatting existed shows as it always did.
 */
class RichText
{
    /**
     * @var array<string, string>
     */
    private const MARKS = [
        '**' => 'strong',
        '__' => 'em',
        '++' => 'u',
    ];

    private const ESCAPABLE = '\\*_+-.';

    /**
     * Safe HTML for the text. Every character of the text is escaped; only
     * p, br, ul, ol, li, strong, em and u are ever added.
     */
    public static function toHtml(string $text): HtmlString
    {
        $html = '';
        $paragraph = [];
        $list = null;
        $items = [];

        $flushParagraph = function () use (&$html, &$paragraph): void {
            if ($paragraph !== []) {
                $html .= '<p>'.implode('<br>', $paragraph).'</p>';
                $paragraph = [];
            }
        };
        $flushList = function () use (&$html, &$list, &$items): void {
            if ($list !== null) {
                $html .= "<{$list}>".implode('', array_map(fn (string $item): string => "<li>{$item}</li>", $items))."</{$list}>";
                $list = null;
                $items = [];
            }
        };

        foreach (self::lines($text) as $line) {
            [$type, $content] = self::classify($line);

            if ($type === 'p') {
                $flushList();

                if (trim($content) === '') {
                    $flushParagraph();
                } else {
                    $paragraph[] = self::inline($content);
                }

                continue;
            }

            $flushParagraph();

            if ($list !== $type) {
                $flushList();
                $list = $type;
            }

            $items[] = self::inline($content);
        }

        $flushParagraph();
        $flushList();

        return new HtmlString($html);
    }

    /**
     * The text without its markers, e.g. for a short preview.
     */
    public static function toPlainText(string $text): string
    {
        return implode("\n", array_map(function (string $line): string {
            [$type, $content] = self::classify($line);
            $prefix = match ($type) {
                'ul' => '- ',
                'ol' => preg_replace('/^(\d+)\. .*/s', '$1. ', $line),
                default => '',
            };

            return $prefix.implode('', array_map(
                fn (array $token): string => $token['role'] === 'text' ? $token['text'] : '',
                self::resolve(self::tokens($content)),
            ));
        }, self::lines($text)));
    }

    /**
     * @return list<string>
     */
    private static function lines(string $text): array
    {
        return explode("\n", str_replace(["\r\n", "\r"], "\n", $text));
    }

    /**
     * @return array{0: 'p'|'ul'|'ol', 1: string}
     */
    private static function classify(string $line): array
    {
        if (str_starts_with($line, '- ')) {
            return ['ul', substr($line, 2)];
        }

        if (preg_match('/^\d+\. (.*)$/s', $line, $match)) {
            return ['ol', $match[1]];
        }

        return ['p', $line];
    }

    private static function inline(string $content): string
    {
        return implode('', array_map(
            fn (array $token): string => match ($token['role']) {
                'open' => '<'.self::MARKS[$token['text']].'>',
                'close' => '</'.self::MARKS[$token['text']].'>',
                default => e($token['text']),
            },
            self::resolve(self::tokens($content)),
        ));
    }

    /**
     * Split a line into text and possible markers, applying backslash escapes.
     *
     * @return list<array{text: string, role: string}>
     */
    private static function tokens(string $content): array
    {
        $tokens = [];
        $text = '';
        $length = strlen($content);

        for ($i = 0; $i < $length; $i++) {
            $char = $content[$i];

            if ($char === '\\' && $i + 1 < $length && str_contains(self::ESCAPABLE, $content[$i + 1])) {
                $text .= $content[++$i];

                continue;
            }

            $pair = substr($content, $i, 2);

            if (isset(self::MARKS[$pair])) {
                if ($text !== '') {
                    $tokens[] = ['text' => $text, 'role' => 'text'];
                    $text = '';
                }
                $tokens[] = ['text' => $pair, 'role' => 'mark'];
                $i++;

                continue;
            }

            $text .= $char;
        }

        if ($text !== '') {
            $tokens[] = ['text' => $text, 'role' => 'text'];
        }

        return $tokens;
    }

    /**
     * Decide which markers open or close formatting. The rest become text.
     *
     * @param  list<array{text: string, role: string}>  $tokens
     * @return list<array{text: string, role: string}>
     */
    private static function resolve(array $tokens): array
    {
        $open = [];

        foreach ($tokens as $index => $token) {
            if ($token['role'] !== 'mark') {
                continue;
            }

            $previous = $tokens[$index - 1] ?? null;
            $next = $tokens[$index + 1] ?? null;
            $top = end($open);

            if ($top !== false && $tokens[$top]['text'] === $token['text']
                && $previous !== null && ! ($previous['role'] === 'text' && preg_match('/\s$/u', $previous['text']))) {
                $tokens[$top]['role'] = 'open';
                $tokens[$index]['role'] = 'close';
                array_pop($open);

                continue;
            }

            $alreadyOpen = in_array($token['text'], array_map(fn (int $i): string => $tokens[$i]['text'], $open), true);

            if (! $alreadyOpen && $next !== null && ! ($next['role'] === 'text' && preg_match('/^\s/u', $next['text']))) {
                $open[] = $index;
                $tokens[$index]['role'] = 'pending';

                continue;
            }

            $tokens[$index]['role'] = 'text';
        }

        // Markers that never found a partner are shown as typed.
        return array_map(
            fn (array $token): array => in_array($token['role'], ['mark', 'pending'], true) ? ['text' => $token['text'], 'role' => 'text'] : $token,
            $tokens,
        );
    }
}
