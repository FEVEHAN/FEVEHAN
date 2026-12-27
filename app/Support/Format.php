<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use IntlDateFormatter;
use IntlDatePatternGenerator;
use NumberFormatter;

/**
 * Number, money and date formats of the shop's languages
 * (docs/20-architecture/40-urls-and-i18n.md › Biçimler): Turkish and
 * English by hand, every other language as the intl extension writes it.
 */
final class Format
{
    public const NBSP = "\u{00A0}";

    /** The languages that write every noun with a capital letter. */
    private const CAPITAL_NOUNS = ['de', 'lb'];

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

    /** A T.C. kimlik no. on screen, “••••••••146”: the last three digits only. */
    public static function maskedIdentity(?string $number): ?string
    {
        return filled($number) ? str_repeat('•', max(0, mb_strlen($number) - 3)).mb_substr($number, -3) : null;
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

    /**
     * An approximate amount in a display currency (decision 0065), beside
     * a price in Turkish lira: "≈ 35,20 USD" (Turkish), "≈ USD 35.20"
     * (English); another language puts the code where it puts a currency.
     * The amount is already converted; two decimals always.
     */
    public static function approx(float $value, string $currency, ?string $locale = null): string
    {
        $locale = self::locale($locale);
        $number = self::number($value, 2, $locale);

        return self::codeFirst($locale)
            ? '≈'.self::NBSP.$currency.self::NBSP.$number
            : '≈'.self::NBSP.$number.self::NBSP.$currency;
    }

    /** Whether a language writes the currency before the amount ("TRY 1,250" in English and Dutch). */
    public static function codeFirst(?string $locale = null): bool
    {
        $locale = self::locale($locale);

        if (! self::intl($locale)) {
            return $locale === 'en';
        }

        static $first = [];

        return $first[$locale] ??= str_starts_with((new NumberFormatter($locale, NumberFormatter::CURRENCY))->getPattern(), '¤');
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

        return self::percentOf(self::number($value, $decimals, $locale), $locale);
    }

    /** The percent sign beside a number already written: "%99,95" in Turkish, "99.95%" in English, "99,95 %" in German and French. */
    public static function percentOf(string $number, ?string $locale = null): string
    {
        $locale = self::locale($locale);

        if ($locale === 'tr') {
            return '%'.$number;
        }

        if (! self::intl($locale)) {
            return $number.'%';
        }

        static $spaced = [];

        $spaced[$locale] ??= str_contains((new NumberFormatter($locale, NumberFormatter::PERCENT))->getPattern(), self::NBSP.'%');

        return $number.($spaced[$locale] ? self::NBSP : '').'%';
    }

    /**
     * A range of prices in the shop's currency: "0–100 TL" in Turkish,
     * "TRY 0–100" where the code comes first, "0–100 TRY" elsewhere.
     */
    public static function moneyRange(int $low, int $high, ?string $locale = null): string
    {
        $locale = self::locale($locale);
        $range = self::number($low, 0, $locale).'–'.self::number($high, 0, $locale);

        if ($locale === 'tr') {
            return $range.self::NBSP.'TL';
        }

        return self::codeFirst($locale) ? 'TRY'.self::NBSP.$range : $range.self::NBSP.'TRY';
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
     * Short month names, 1 to 12: Turkish as TDK writes them, English the
     * first three letters, another language its own ("Dez", "déc").
     *
     * @return array<int, string>
     */
    public static function shortMonths(?string $locale = null): array
    {
        $locale = self::locale($locale);

        if ($locale === 'tr') {
            return [1 => 'Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'];
        }

        if (! self::intl($locale)) {
            return array_map(fn (string $month): string => mb_substr($month, 0, 3), self::months($locale));
        }

        $names = [];

        for ($month = 1; $month <= 12; $month++) {
            $names[$month] = rtrim(self::pattern(CarbonImmutable::create(2027, $month, 1), 'LLL', $locale), '.');
        }

        return $names;
    }

    /**
     * Short weekday names, 1 (Monday) to 7 (Sunday): "Pzt", "Mon", "Mo", "lun".
     *
     * @return array<int, string>
     */
    public static function shortDays(?string $locale = null): array
    {
        $locale = self::locale($locale);

        if ($locale === 'tr') {
            return [1 => 'Pzt', 'Sal', 'Çar', 'Per', 'Cum', 'Cmt', 'Paz'];
        }

        if (! self::intl($locale)) {
            return array_map(fn (string $day): string => mb_substr($day, 0, 3), self::days($locale));
        }

        $names = [];

        for ($day = 1; $day <= 7; $day++) {
            $names[$day] = rtrim(self::pattern(CarbonImmutable::create(2027, 1, 3 + $day), 'ccc', $locale), '.');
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

    /**
     * The pattern a language writes a set of date fields in ("yMMMMd" →
     * "d. MMMM y" in German, "d MMMM y" in French).
     */
    private static function best(string $locale, string $skeleton, string $fallback): string
    {
        static $patterns = [];

        if (! class_exists(IntlDatePatternGenerator::class)) {
            return $fallback;
        }

        return $patterns[$locale][$skeleton] ??= ((new IntlDatePatternGenerator($locale))->getBestPattern($skeleton) ?: $fallback);
    }

    private static function upperFirst(string $text): string
    {
        return mb_strtoupper(mb_substr($text, 0, 1)).mb_substr($text, 1);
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
            'MMMM y', 'LLLL y' => 'F Y',
            'LLL' => 'M',
            'ccc' => 'D',
            'EEEE d MMMM' => 'l j F',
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
            /* The language's own order and marks: "17. Dezember 2026", "jeudi 17 décembre", "17-12-2026". */
            return match ($style) {
                'short' => self::pattern($date, self::best($locale, 'yMMdd', 'dd.MM.y'), $locale),
                'day' => self::firstOfMonth(self::pattern($date, self::best($locale, 'MMMMd', 'd MMMM'), $locale), $date, $locale),
                'weekday' => self::firstOfMonth(self::pattern($date, self::best($locale, 'MMMMEEEEd', 'EEEE d MMMM'), $locale), $date, $locale),
                'month' => self::upperFirst(self::pattern($date, str_replace('MMMM', 'LLLL', self::best($locale, 'yMMMM', 'MMMM y')), $locale)),
                'iso' => $date->toDateString(),
                default => self::firstOfMonth(self::pattern($date, self::best($locale, 'yMMMMd', 'd MMMM y'), $locale), $date, $locale),
            };
        }

        $months = self::months($locale);
        $days = self::days($locale);

        return match ($style) {
            'short' => $locale !== 'tr' ? $date->format('d/m/Y') : $date->format('d.m.Y'),
            'day' => $date->day.' '.$months[$date->month],
            /* Turkish says the weekday last ("17 Aralık Perşembe"), English first ("Thursday 17 December"). */
            'weekday' => $locale !== 'tr'
                ? $days[$date->dayOfWeekIso].' '.$date->day.' '.$months[$date->month]
                : $date->day.' '.$months[$date->month].' '.$days[$date->dayOfWeekIso],
            'month' => $months[$date->month].' '.$date->year,
            'iso' => $date->toDateString(),
            default => $date->day.' '.$months[$date->month].' '.$date->year,
        };
    }

    /**
     * A window of days the way the language writes it: "18–19 Aralık",
     * "18–19 December", "18.–19. Dezember", "1er–2 janvier". Across two
     * months each end is written whole ("31 Aralık–4 Ocak"); $between is what
     * stands between the two ends then.
     */
    public static function dayRange(DateTimeInterface $from, DateTimeInterface $to, ?string $locale = null, string $between = '–'): string
    {
        $locale = self::locale($locale);
        $from = CarbonImmutable::instance($from);
        $to = CarbonImmutable::instance($to);

        if ($from->isSameDay($to)) {
            return self::date($to, 'day', $locale);
        }

        if ($from->month !== $to->month || $from->year !== $to->year) {
            return self::date($from, 'day', $locale).$between.self::date($to, 'day', $locale);
        }

        /* The first day as the language writes a day before its month ("18.", "1er"); a language that says the month first keeps the whole date. */
        $first = self::date($from, 'day', $locale);

        return (preg_match('/^\d+\S*(?=\s)/u', $first, $day) === 1 ? $day[0] : $first).'–'.self::date($to, 'day', $locale);
    }

    /** French writes the first of a month as an ordinal: "1er janvier", never "1 janvier". */
    private static function firstOfMonth(string $text, CarbonImmutable $date, string $locale): string
    {
        if ($date->day !== 1 || ! str_starts_with($locale, 'fr')) {
            return $text;
        }

        return (string) preg_replace('/(?<!\d)1(?= \p{L})/u', '1er', $text, 1);
    }

    /** The weekday's name alone ("Perşembe", "Thursday"). */
    public static function weekday(DateTimeInterface|string $date, ?string $locale = null): string
    {
        $date = $date instanceof DateTimeInterface ? CarbonImmutable::instance($date) : CarbonImmutable::parse($date);

        return self::days($locale)[$date->dayOfWeekIso];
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
     * A word or phrase as it is written inside a sentence ("Notalar:
     * lavanta, sedir"): lower case, Turkish with its dotted and dotless i.
     * German keeps the text as it is, because its nouns carry a capital
     * ("Noten: Lavendel, Zeder").
     */
    public static function inSentence(string $text, ?string $locale = null): string
    {
        $locale = self::locale($locale);

        if ($locale === 'tr') {
            return self::lower($text);
        }

        return in_array($locale, self::CAPITAL_NOUNS, true) ? $text : mb_strtolower($text);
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
