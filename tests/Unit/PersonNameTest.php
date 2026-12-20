<?php

namespace Tests\Unit;

use App\Support\PersonName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PersonNameTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function names(): array
    {
        return [
            'lower case' => ['tendai moyo', 'Tendai Moyo'],
            'already capitalised' => ['Chipo Mutasa', 'Chipo Mutasa'],
            'hyphen' => ['mary-jane', 'Mary-Jane'],
            'apostrophe' => ["o'brien", "O'Brien"],
            'curly apostrophe' => ['o’brien', 'O’Brien'],
            'inner capitals kept' => ['mcDonald', 'McDonald'],
            'accented letter' => ['élise ndlovu', 'Élise Ndlovu'],
            'extra spaces' => ['  rudo   chari ', 'Rudo Chari'],
        ];
    }

    #[DataProvider('names')]
    public function test_the_first_letter_of_every_word_is_a_capital(string $typed, string $expected): void
    {
        $this->assertSame($expected, PersonName::format($typed));
    }

    public function test_a_missing_name_stays_missing(): void
    {
        $this->assertNull(PersonName::format(null));
    }
}
