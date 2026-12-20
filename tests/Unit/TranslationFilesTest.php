<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TranslationFilesTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function locales(): array
    {
        $config = require __DIR__.'/../../config/pitovault.php';

        return collect($config['locales'])
            ->keys()
            ->reject(fn (string $locale): bool => $locale === 'en')
            ->mapWithKeys(fn (string $locale): array => [$locale => [$locale]])
            ->all();
    }

    #[DataProvider('locales')]
    public function test_every_english_key_is_translated(string $locale): void
    {
        $english = $this->load('en');
        $translated = $this->load($locale);

        $this->assertSame([], array_values(array_diff(array_keys($english), array_keys($translated))), "Missing from lang/{$locale}.json");
        $this->assertSame([], array_values(array_diff(array_keys($translated), array_keys($english))), 'Not in lang/en.json, so no longer used');
        $this->assertSame([], array_keys(array_filter($translated, fn (string $text): bool => trim($text) === '')), "Empty in lang/{$locale}.json");
    }

    #[DataProvider('locales')]
    public function test_placeholders_are_kept(string $locale): void
    {
        foreach ($this->load($locale) as $english => $translated) {
            preg_match_all('/:[a-z]+/', $english, $expected);
            preg_match_all('/:[a-z]+/', $translated, $actual);

            $this->assertEqualsCanonicalizing(array_unique($expected[0]), array_unique($actual[0]), "Placeholders in lang/{$locale}.json for: {$english}");
            $this->assertSame(str_contains($english, '|'), str_contains($translated, '|'), "Plural form in lang/{$locale}.json for: {$english}");
        }
    }

    /**
     * @return array<string, string>
     */
    private function load(string $locale): array
    {
        return json_decode(file_get_contents(lang_path("{$locale}.json")), true, flags: JSON_THROW_ON_ERROR);
    }
}
