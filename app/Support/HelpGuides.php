<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;

/**
 * Picks the parts of the help guides in docs/ that relate to a question.
 *
 * Free AI tiers allow only a few thousand tokens a minute, so the help
 * assistant is given the most relevant sections rather than every guide.
 * Sections are scored by how often the question's keywords appear in them:
 * simple, predictable, and needing no extra service.
 */
class HelpGuides
{
    /**
     * Guides in the order they are offered when a question matches nothing.
     *
     * @var list<string>
     */
    private const FILE_ORDER = [
        'index.md',
        'reporting.md',
        'privacy-security.md',
        'glossary.md',
        'case-handling.md',
        'admin-guide.md',
        'organisation.md',
        'operations.md',
    ];

    /**
     * @var list<string>
     */
    private const STOP_WORDS = [
        'about', 'after', 'and', 'any', 'are', 'can', 'could', 'does', 'for', 'from', 'get', 'has', 'have',
        'how', 'into', 'its', 'not', 'safereport', 'should', 'that', 'the', 'their', 'then', 'there', 'this',
        'was', 'what', 'when', 'where', 'which', 'who', 'why', 'will', 'with', 'would', 'you', 'your',
    ];

    /**
     * Every "##" section of the English guides, in reading order.
     *
     * @return Collection<int, array{file: string, heading: string, text: string}>
     */
    public function sections(): Collection
    {
        return collect(File::glob(base_path('docs/*.md')))
            ->sortBy(function (string $path): int {
                $position = array_search(basename($path), self::FILE_ORDER, true);

                return $position === false ? PHP_INT_MAX : $position;
            })
            ->flatMap(function (string $path): array {
                $markdown = trim(preg_replace('/\A---\R.*?\R---\R/s', '', File::get($path)) ?? '');

                return collect(preg_split('/^(?=## )/m', $markdown) ?: [])
                    ->map(fn (string $part): string => trim($part))
                    ->filter()
                    ->map(fn (string $part): array => [
                        'file' => basename($path),
                        'heading' => preg_match('/^#{1,2}\s+(.+)$/m', $part, $match) === 1 ? trim($match[1]) : basename($path),
                        'text' => $part,
                    ])
                    ->all();
            })
            ->values();
    }

    /**
     * The most relevant sections for the question, formatted for the assistant
     * and kept within the given number of characters.
     */
    public function relevantTo(string $question, int $maxCharacters): string
    {
        $keywords = $this->keywords($question);

        $sections = $this->sections()
            ->map(fn (array $section, int $order): array => $section + [
                'order' => $order,
                'score' => $this->score($section, $keywords),
            ]);

        $anyMatch = $sections->contains(fn (array $section): bool => $section['score'] > 0);

        $ranked = $anyMatch
            ? $sections->filter(fn (array $section): bool => $section['score'] > 0)->sortByDesc('score')
            : $sections;

        $chosen = [];
        $used = 0;

        foreach ($ranked as $section) {
            $length = mb_strlen($section['text']);

            if ($used + $length > $maxCharacters) {
                continue;
            }

            $chosen[] = $section;
            $used += $length;
        }

        return collect($chosen)
            ->sortBy('order')
            ->map(fn (array $section): string => sprintf(
                "<guide file=\"%s\" section=\"%s\">\n%s\n</guide>",
                $section['file'],
                $section['heading'],
                $section['text'],
            ))
            ->implode("\n\n");
    }

    /**
     * Lower-case word stems from the question, without common words.
     *
     * @return list<string>
     */
    private function keywords(string $question): array
    {
        return collect(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($question)) ?: [])
            ->filter(fn (string $word): bool => mb_strlen($word) >= 3 && ! in_array($word, self::STOP_WORDS, true))
            ->map(fn (string $word): string => mb_strlen($word) > 5 ? mb_substr($word, 0, 5) : $word)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * How strongly a section matches the keywords. Matches in the heading count three times.
     *
     * @param  array{file: string, heading: string, text: string}  $section
     * @param  list<string>  $keywords
     */
    private function score(array $section, array $keywords): int
    {
        $heading = mb_strtolower($section['heading']);
        $text = mb_strtolower($section['text']);

        return collect($keywords)->sum(
            fn (string $keyword): int => 3 * substr_count($heading, $keyword) + substr_count($text, $keyword),
        );
    }
}
