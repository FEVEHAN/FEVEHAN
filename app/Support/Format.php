<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use IntlDateFormatter;
use NumberFormatter;

/**
 * Number, money and date formats of the two languages
 * (docs/20-architecture/40-urls-and-i18n.md › Biçimler).
 */
final class Format
{
    public const NBSP = "\u{00A0}";

    /** @var array<int, string> */
    public const MONTHS_TR = [1 => 'Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];

    /** @var array<int, string> */
    public const MONTHS_EN = [1 => 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

    /** @var array<int, string> */
    public const DAYS_TR = [1 => 'Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi', 'Pazar'];

    /** @var array<int, string> */
    public const DAYS_EN = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    public static function locale(?string $locale = null): string
    {
        return $locale ?? app()->getLocale();
    }

    /** A language's own conventions: Turkish and English by hand, any other through the intl extension. */
    private static function intl(string $locale): bool
    {
        return $locale !== 'tr' && $locale !== 'en' && extension_loaded('intl');
    }

    public static function money(int $minor, bool $decimals = true, ?string $locale = null): string
    {
        $locale = self::locale($locale);
        $value = $minor / 100;
        $places = $decimals ? 2 : 0;

        if (self::intl($locale)) {
            $formatter = new NumberFormatter($locale, NumberFormatter::CURRENCY);
            $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, $places);

            return (string) $formatter->formatCurrency($value, (string) config('shop.currency', 'TRY'));
        }

        if ($locale !== 'tr') {
            return 'TRY'.self::NBSP.number_format($value, $places, '.', ',');
        }

        return number_format($value, $places, ',', '.').self::NBSP.'TL';
    }

    public static function number(int|float $value, int $decimals = 0, ?string $locale = null): string
    {
        $locale = self::locale($locale);

        if (self::intl($locale)) {
            $formatter = new NumberFormatter($locale, NumberFormatter::DECIMAL);
            $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, $decimals);

            return (string) $formatter->format($value);
        }

        return $locale !== 'tr'
            ? number_format($value, $decimals, '.', ',')
            : number_format($value, $decimals, ',', '.');
    }

    public static function percent(int|float $value, ?string $locale = null): string
    {
        $locale = self::locale($locale);
        $decimals = is_float($value) && floor($value) != $value ? 1 : 0;

        if (self::intl($locale)) {
            $formatter = new NumberFormatter($locale, NumberFormatter::PERCENT);
            $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, $decimals);

            return (string) $formatter->format($value / 100);
        }

        $number = self::number($value, $decimals, $locale);

        return $locale !== 'tr' ? $number.'%' : '%'.$number;
    }

    /**
     * The month names of a language, 1 to 12: Turkish and English from the
     * lists above, any other from the intl extension (Carbon as a fallback).
     *
     * @return array<int, string>
     */
    public static function months(?string $locale = null): array
    {
        $locale = self::locale($locale);

        if ($locale === 'tr') {
            return self::MONTHS_TR;
        }

        if ($locale === 'en') {
            return self::MONTHS_EN;
        }

        $names = [];

        for ($month = 1; $month <= 12; $month++) {
            $names[$month] = ucfirst(self::pattern(CarbonImmutable::create(2027, $month, 1), 'LLLL', $locale));
        }

        return $names;
    }

    /**
     * The weekday names of a language, 1 (Monday) to 7 (Sunday).
     *
     * @return array<int, string>
     */
    public static function days(?string $locale = null): array
    {
        $locale = self::locale($locale);

        if ($locale === 'tr') {
            return self::DAYS_TR;
        }

        if ($locale === 'en') {
            return self::DAYS_EN;
        }

        $names = [];

        for ($day = 1; $day <= 7; $day++) {
            $names[$day] = ucfirst(self::pattern(CarbonImmutable::create(2027, 1, 3 + $day), 'EEEE', $locale));
        }

        return $names;
    }

    /** A date in an intl pattern ("d MMMM y"), in a language; Carbon's own words when intl is missing. */
    private static function pattern(CarbonImmutable $date, string $pattern, string $locale): string
    {
        if (extension_loaded('intl')) {
            $formatter = new IntlDateFormatter($locale, IntlDateFormatter::NONE, IntlDateFormatter::NONE, $date->getTimezone()->getName(), IntlDateFormatter::GREGORIAN, $pattern);
            $text = $formatter->format($date);

            if ($text !== false) {
                return $text;
            }
        }

        return $date->locale($locale)->translatedFormat(match ($pattern) {
            'LLLL' => 'F',
            'EEEE' => 'l',
            'd MMMM y' => 'j F Y',
            'd MMMM' => 'j F',
            'MMMM y' => 'F Y',
            default => 'd.m.Y',
        });
    }

    public static function date(DateTimeInterface|string|null $date, string $style = 'long', ?string $locale = null): string
    {
        if ($date === null || $date === '') {
            return '';
        }

        $date = $date instanceof DateTimeInterface ? CarbonImmutable::instance($date) : CarbonImmutable::parse($date);
        $locale = self::locale($locale);

        if (self::intl($locale)) {
            return match ($style) {
                'short' => (new IntlDateFormatter($locale, IntlDateFormatter::SHORT, IntlDateFormatter::NONE, $date->getTimezone()->getName()))->format($date) ?: $date->format('Y-m-d'),
                'day' => self::pattern($date, 'd MMMM', $locale),
                'weekday' => self::pattern($date, 'd MMMM EEEE', $locale),
                'month' => self::pattern($date, 'LLLL y', $locale),
                'iso' => $date->toDateString(),
                default => self::pattern($date, 'd MMMM y', $locale),
            };
        }

        $months = self::months($locale);
        $days = self::days($locale);

        return match ($style) {
            'short' => $locale !== 'tr' ? $date->format('d/m/Y') : $date->format('d.m.Y'),
            'day' => $date->day.' '.$months[$date->month],
            'weekday' => $date->day.' '.$months[$date->month].' '.$days[$date->dayOfWeekIso],
            'month' => $months[$date->month].' '.$date->year,
            'iso' => $date->toDateString(),
            default => $date->day.' '.$months[$date->month].' '.$date->year,
        };
    }

    public static function time(DateTimeInterface|string|null $date, ?string $locale = null): string
    {
        if ($date === null || $date === '') {
            return '';
        }

        $date = $date instanceof DateTimeInterface ? CarbonImmutable::instance($date) : CarbonImmutable::parse($date);

        return $date->format('H:i');
    }

    public static function lower(string $text): string
    {
        return mb_strtolower(str_replace(['I', 'İ'], ['ı', 'i'], $text));
    }

    /**
     * The Turkish case suffix after a word, number, date or time, with
     * the apostrophe (TDK: after proper names, numbers and dates):
     * "12 Ocak 2027" + locative → "’de", "14:00" + dative → "’e",
     * "22 Aralık" + ablative → "’tan". Empty in English, where the
     * sentence carries a preposition instead; the translation keys keep
     * the suffix as a placeholder: "<0>:date</0>:suffix kargoda".
     *
     * @param  'locative'|'ablative'|'dative'  $case
     */
    public static function suffix(string $text, string $case = 'locative', ?string $locale = null): string
    {
        if (self::locale($locale) !== 'tr') {
            return '';
        }

        $word = self::lastSpokenWord(trim($text));
        $back = (bool) preg_match('/[aıou][^aıoueiöü]*$/u', $word);
        $endsInVowel = (bool) preg_match('/[aıoueiöü]$/u', $word);
        $hard = (bool) preg_match('/[fstkçşhp]$/u', $word);

        return match ($case) {
            'dative' => '’'.($endsInVowel ? 'y' : '').($back ? 'a' : 'e'),
            'ablative' => '’'.($hard ? 't' : 'd').($back ? 'an' : 'en'),
            default => '’'.($hard ? 't' : 'd').($back ? 'a' : 'e'),
        };
    }

    /**
     * The last word as it is read aloud: "2027" → "yedi", "30" → "otuz",
     * "14:00" → "dört" (on dört), "09:30" → "otuz", "Aralık" → "aralık".
     */
    private static function lastSpokenWord(string $text): string
    {
        if (preg_match('/(\d{1,2})[.:](\d{2})$/', $text, $time)) {
            $text = (int) $time[2] === 0 ? $time[1] : $time[2];
        }

        if (preg_match('/(\d+)$/', str_replace('.', '', $text), $digits)) {
            $number = (int) $digits[1];
            $ones = ['', 'bir', 'iki', 'üç', 'dört', 'beş', 'altı', 'yedi', 'sekiz', 'dokuz'];
            $tens = ['', 'on', 'yirmi', 'otuz', 'kırk', 'elli', 'altmış', 'yetmiş', 'seksen', 'doksan'];

            return match (true) {
                $number === 0 => 'sıfır',
                $number % 10 !== 0 => $ones[$number % 10],
                $number % 100 !== 0 => $tens[intdiv($number % 100, 10)],
                $number % 1000 !== 0 => 'yüz',
                $number % 1000000 !== 0 => 'bin',
                $number % 1000000000 !== 0 => 'milyon',
                default => 'milyar',
            };
        }

        $words = preg_split('/\s+/u', self::lower($text)) ?: [''];

        return preg_replace('/[^\p{L}]/u', '', (string) end($words)) ?? '';
    }

    /** "Elif Demir" → "Elif D." (public reviewer names). */
    public static function shortName(string $first, ?string $last): string
    {
        $initial = $last ? mb_substr(trim($last), 0, 1).'.' : '';

        return trim($first.' '.$initial);
    }
}
