<?php

use App\Support\Format;
use App\Support\Localization\Locales;
use App\Support\Tagged;
use Illuminate\Support\HtmlString;

if (! function_exists('money')) {
    /**
     * An amount in kuruş, written the way the page's language writes money:
     * "1.250,00 TL" (Turkish) or "TRY 1,250.00" (English), with a no-break
     * space. Whole amounts (a price range, a gift card value) pass
     * $decimals = false: "1.250 TL".
     */
    function money(int|float|null $minor, bool $decimals = true, ?string $locale = null): string
    {
        return Format::money((int) round((float) $minor), $decimals, $locale);
    }
}

if (! function_exists('tagged')) {
    /**
     * A translated sentence with numbered tags: the whole text is escaped,
     * then <0>…</0> become the opening tags given (built on the server) and
     * their closing tags. Translations may move tags, never split the text.
     *
     * {{ tagged(__('Zaten hesabınız var mı? <0>Giriş Yapın</0>'), ['<a href="'.route('login').'">']) }}
     *
     * @param  array<int, string>  $tags
     */
    function tagged(string $text, array $tags = []): HtmlString
    {
        return Tagged::render($text, $tags);
    }
}

if (! function_exists('lp')) {
    /**
     * Localized path while routes are registered: lp('hakkimizda', 'about').
     * The Turkish routes have no prefix, every other language lives under its
     * own (/en/, /de/ …). A language other than Turkish and English uses the
     * English path unless its own is given: lp('hakkimizda', 'about', ['de' => 'ueber-uns']).
     *
     * @param  array<string, string>  $others  the path in other languages, by code
     */
    function lp(string $turkish, string $english, array $others = []): string
    {
        $locale = Locales::registering();

        return match ($locale) {
            Locales::DEFAULT => $turkish,
            'en' => $english,
            default => $others[$locale] ?? $english,
        };
    }
}

if (! function_exists('number_text')) {
    /**
     * A number in running text: 1240 → "1.240" (tr) or "1,240" (en);
     * with decimals: 4.8 → "4,8" (tr) or "4.8" (en).
     */
    function number_text(int|float $value, int $decimals = 0, ?string $locale = null): string
    {
        return Format::number($value, $decimals, $locale);
    }
}

if (! function_exists('percent')) {
    /** "%15" in Turkish, "15%" in English. */
    function percent(int|float $value, ?string $locale = null): string
    {
        return Format::percent($value, $locale);
    }
}

if (! function_exists('date_text')) {
    /**
     * Dates the way each language writes them: long "17 Aralık 2026" /
     * "17 December 2026", short "17.12.2026" / "17/12/2026", day "17 Aralık".
     */
    function date_text(DateTimeInterface|string|null $date, string $style = 'long', ?string $locale = null): string
    {
        return Format::date($date, $style, $locale);
    }
}

if (! function_exists('time_text')) {
    /** A time of day, "14:00", in every language. */
    function time_text(DateTimeInterface|string|null $date, ?string $locale = null): string
    {
        return Format::time($date, $locale);
    }
}

if (! function_exists('tr_lower')) {
    /** Turkish lower case: "İsli" → "isli", "IŞIK" → "ışık". */
    function tr_lower(string $text): string
    {
        return Format::lower($text);
    }
}

if (! function_exists('tr_ucfirst')) {
    /** The first letter large, "iyonon" → "İyonon" in Turkish. */
    function tr_ucfirst(string $text, ?string $locale = null): string
    {
        $first = mb_substr($text, 0, 1);

        return ($first === 'i' && ($locale ?? app()->getLocale()) === 'tr' ? 'İ' : mb_strtoupper($first)).mb_substr($text, 1);
    }
}

if (! function_exists('tr_suffix')) {
    /**
     * Turkish case suffix with apostrophe for the given text, empty in
     * English: tr_suffix(date_text($date)) → "’de" (12 Ocak 2027’de),
     * tr_suffix('14:00', 'dative') → "’e" (14:00’e kadar).
     *
     * @param  'locative'|'ablative'|'dative'  $case
     */
    function tr_suffix(string $text, string $case = 'locative', ?string $locale = null): string
    {
        return Format::suffix($text, $case, $locale);
    }
}

if (! function_exists('shop_url')) {
    /** The canonical absolute address of a path (canonical, Open Graph, e-mails, feeds). */
    function shop_url(string $path = '/'): string
    {
        return config('shop.url').'/'.ltrim($path, '/');
    }
}

if (! function_exists('locale_url')) {
    /**
     * The same page in another language: the current route with its
     * parameters, slugs resolved in that language (language menu, hreflang).
     */
    function locale_url(string $locale): string
    {
        return Locales::alternate($locale);
    }
}

if (! function_exists('__ctx')) {
    /**
     * A Turkish word with two meanings in English (“Güvenlik”: Safety on a
     * product, Security on the account): the context-marked key
     * “Güvenlik@account” in lang/en.json when it exists, else the plain
     * key. Turkish always reads the plain text.
     *
     * @param  array<string, mixed>  $replace
     */
    function __ctx(string $context, string $key, array $replace = []): string
    {
        $marked = $key.'@'.$context;

        return trans()->has($marked) ? __($marked, $replace) : __($key, $replace);
    }
}
