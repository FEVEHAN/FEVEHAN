<?php

namespace App\Domain\Product;

/**
 * The genitive after a person's name, the way a shared list is titled
 * (“Elif’in Favorileri”, “Ayşe’nin”, “Okan’ın”, “Gül’ün”): the apostrophe,
 * n after a vowel, then the vowel the name's last vowel calls for. Empty in
 * English, whose sentence carries “’s” itself; the translation keys keep
 * it as a placeholder (“:name:suffix Favorileri”).
 */
final class TurkishName
{
    public static function genitive(string $name, ?string $locale = null): string
    {
        if (($locale ?? app()->getLocale()) !== 'tr') {
            return '';
        }

        $lower = tr_lower(trim($name));
        preg_match_all('/[aeıioöuü]/u', $lower, $vowels);
        $last = end($vowels[0]) ?: 'e';
        $vowel = match ($last) {
            'a', 'ı' => 'ı',
            'o', 'u' => 'u',
            'ö', 'ü' => 'ü',
            default => 'i',
        };
        $afterVowel = preg_match('/[aeıioöuü]$/u', $lower) === 1;

        return '’'.($afterVowel ? 'n' : '').$vowel.'n';
    }
}
