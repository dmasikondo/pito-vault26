<?php

namespace App\Support;

/**
 * How a person's name is written everywhere in the app: the first letter of
 * every word in capitals, including after a hyphen or apostrophe
 * ("mary-jane o'brien" becomes "Mary-Jane O'Brien"). Other letters are kept
 * as typed, so names such as "McDonald" or "DeVries" are not flattened.
 * Extra spaces are removed.
 */
final class PersonName
{
    public static function format(?string $name): ?string
    {
        if ($name === null) {
            return null;
        }

        $name = trim((string) preg_replace('/\s+/u', ' ', $name));

        return (string) preg_replace_callback(
            "/(^|[\\s\\-'’])(\\p{Ll})/u",
            fn (array $match): string => $match[1].mb_strtoupper($match[2]),
            $name,
        );
    }
}
