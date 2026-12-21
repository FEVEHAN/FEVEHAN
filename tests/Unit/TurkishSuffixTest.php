<?php

namespace Tests\Unit;

use App\Support\Format;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TurkishSuffixTest extends TestCase
{
    /**
     * @return array<string, array{string, string, string}>
     */
    public static function cases(): array
    {
        return [
            'year seven' => ['12 Ocak 2027', 'locative', '’de'],
            'year six' => ['2 Ocak 2026', 'locative', '’da'],
            'year thirty' => ['5 Mart 2030', 'locative', '’da'],
            'month aralık' => ['22 Aralık', 'locative', '’ta'],
            'month eylül' => ['3 Eylül', 'locative', '’de'],
            'month ablative' => ['22 Aralık', 'ablative', '’tan'],
            'four ablative' => ['2024', 'ablative', '’ten'],
            'time dative' => ['14:00', 'dative', '’e'],
            'time half dative' => ['09:30', 'dative', '’a'],
            'two dative' => ['2', 'dative', '’ye'],
            'six dative' => ['6', 'dative', '’ya'],
            'hundred' => ['100', 'locative', '’de'],
            'thousand' => ['1.000', 'dative', '’e'],
            'name' => ['İstanbul', 'locative', '’da'],
        ];
    }

    #[DataProvider('cases')]
    public function test_suffix_follows_vowel_harmony_and_consonants(string $text, string $case, string $expected): void
    {
        $this->assertSame($expected, Format::suffix($text, $case, 'tr'));
    }

    public function test_english_has_no_suffix(): void
    {
        $this->assertSame('', Format::suffix('12 January 2027', 'locative', 'en'));
    }
}
