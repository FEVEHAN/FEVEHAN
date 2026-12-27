<?php

use App\Support\Currency;
use App\Support\Format;
use App\Support\Localization\Locales;
use App\Support\Localization\Paths;
use App\Support\Tagged;
use Illuminate\Contracts\Support\Htmlable;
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

if (! function_exists('money_approx')) {
    /**
     * The same amount in the currency the visitor chose, as an estimate
     * beside the lira price (decision 0065): "≈ 35,20 USD" (Turkish),
     * "≈ USD 35.20" (English). Null while prices are read in Turkish lira,
     * so the caller prints nothing. Catalogue and cart only: never at
     * checkout, in orders, invoices or e-mails (App\Support\Currency).
     */
    function money_approx(int|float|null $minor, ?string $locale = null): ?string
    {
        return Currency::approx((int) round((float) $minor), $locale);
    }
}

if (! function_exists('price_text')) {
    /**
     * A catalogue price as one line of text, with the visitor's estimate
     * in brackets when they chose another currency: "1.250,00 TL
     * (≈ 24,27 USD)" / "TRY 1,250.00 (≈ USD 24.27)"; money() alone in lira.
     * For places without room for a second line (a table cell, a menu row).
     */
    function price_text(int|float|null $minor, ?string $locale = null): string
    {
        $approx = money_approx($minor, $locale);

        return money($minor, true, $locale).($approx === null ? '' : ' ('.$approx.')');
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
     * own (/en/, /de/ …). A language other than Turkish and English takes its
     * words from lang/<code>/paths.php (Paths: 'about' => 'ueber-uns'), or from
     * the call itself: lp('hakkimizda', 'about', ['de' => 'ueber-uns']). A word
     * neither holds stays English.
     *
     * @param  array<string, string>  $others  the path in other languages, by code
     */
    function lp(string $turkish, string $english, array $others = []): string
    {
        $locale = Locales::registering();

        return match ($locale) {
            Locales::DEFAULT => $turkish,
            'en' => $english,
            default => $others[$locale] ?? Paths::localize($english, $locale),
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

if (! function_exists('labelled')) {
    /**
     * A label and its value on one line, the way the language writes the
     * colon: "Sipariş Numarası: ORD-1", French "Numéro de commande : ORD-1".
     * Never label, colon and value put together by hand: the colon belongs
     * to the translated line. One pass, so a value that reads like a
     * placeholder stays as it was written.
     */
    function labelled(string $label, string $value): string
    {
        return strtr(__(':label: :value'), [':label' => $label, ':value' => $value]);
    }
}

if (! function_exists('unbroken')) {
    /**
     * A text for a narrow place, escaped, whose one-letter prefix words stay
     * whole: "e-postayla" and "e-Arşiv" never break after their hyphen
     * ("Takip numarası e-" at the end of a row). Markup passes as it is.
     */
    function unbroken(Htmlable|string|null $text): HtmlString
    {
        if ($text instanceof Htmlable) {
            return new HtmlString($text->toHtml());
        }

        return new HtmlString((string) preg_replace(
            '/(?<![\p{L}\p{N}-])\p{L}-\p{L}+/u',
            '<span class="text-nowrap">$0</span>',
            e((string) $text),
        ));
    }
}

if (! function_exists('tr_lower')) {
    /** Turkish lower case: "İsli" → "isli", "IŞIK" → "ışık". */
    function tr_lower(string $text): string
    {
        return Format::lower($text);
    }
}

if (! function_exists('in_sentence')) {
    /** A word as it is written inside a sentence: "Lavanta" → "lavanta", "Lavender" → "lavender", "Lavendel" stays. */
    function in_sentence(string $text, ?string $locale = null): string
    {
        return Format::inSentence($text, $locale);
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
