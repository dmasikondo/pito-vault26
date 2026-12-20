<?php

namespace App\Support;

/**
 * Spots details in free text that could identify the person writing it.
 *
 * The same patterns run in the reporter's browser on the report form (so a
 * draft never leaves the device to be checked) and on the server for the help
 * assistant. Each pattern must therefore be valid in both PCRE and JavaScript:
 * no delimiters, no lookbehind, matched case-insensitively.
 */
class IdentifyingDetails
{
    /**
     * @var array<string, string>
     */
    private const PATTERNS = [
        'an email address' => '[A-Z0-9._%+-]+@[A-Z0-9-]+(?:\.[A-Z0-9-]+)*\.[A-Z]{2,}',
        'a phone number' => '(?:\+263|\b00263|\b0)[\s-]?7\d(?:[\s-]?\d){7}\b|\+\d(?:[\s-]?\d){8,13}\b',
        'a national ID number' => '\b\d{2}[\s-]?\d{6,7}[\s-]?[A-Z][\s-]?\d{2}\b',
        'your name or staff/student number' => "\\bmy name is\\b|\\bmy (?:employee|staff|student|registration|reg|ec) (?:number|no|id)\\b|\\bI(?: am|'m) the only\\b",
    ];

    /**
     * The patterns, keyed by the phrase shown to the reporter, in the
     * current language.
     *
     * @return array<string, string>
     */
    public static function patterns(): array
    {
        $patterns = [];

        foreach (self::PATTERNS as $label => $pattern) {
            $patterns[__($label)] = $pattern;
        }

        return $patterns;
    }

    /**
     * The kinds of identifying detail found in the text.
     *
     * @return list<string>
     */
    public static function find(string $text): array
    {
        $found = [];

        foreach (self::PATTERNS as $label => $pattern) {
            if (preg_match('~'.$pattern.'~iu', $text) === 1) {
                $found[] = $label;
            }
        }

        return $found;
    }
}
