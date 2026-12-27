<?php

namespace App\Domain\Catalog;

use App\Models\Setting;

/**
 * Search words as the shop reads them, on the server exactly as
 * resources/js/modules/search.js reads them in the browser (fold, words,
 * stem, terms, distance), so the results page finds what the palette
 * suggested:
 *
 * - Turkish folding: "GÜL", "gül" and "gul" are one word (tr_lower, then
 *   ç ğ ı ö ş ü → c g i o s u);
 * - plural and case endings dropped from five letters on (mumlar → mum,
 *   difüzörlerde → difuzor);
 * - synonyms: a word in a group also finds the others ("buhur" finds
 *   incense, "oda kokusu" sprays and diffusers); a two-word synonym counts
 *   as one term.
 *
 * Product::buildSearchText() stores names, notes, kinds and categories in
 * Turkish lower case with an ASCII-folded copy, so a folded word matches it
 * with LIKE.
 */
final class SearchText
{
    /**
     * Words that find each other (design-system/src/search_index.py ›
     * SYNONYMS). The first word of a group is the Turkish one the "Bunu mu
     * demek istediniz?" suggestion prefers. The admin may add groups in the
     * "search_synonyms" setting (a list of word lists).
     *
     * @var list<list<string>>
     */
    public const SYNONYMS = [
        ['mum', 'kokulu mum', 'candle', 'kerze', 'duftkerze', 'kaars', 'geurkaars', 'bougie'],
        ['sprey', 'oda spreyi', 'oda kokusu', 'spray', 'parfüm', 'raumspray', 'roomspray', 'parfum'],
        ['difüzör', 'çubuklu difüzör', 'oda kokusu', 'koku çubuğu', 'diffuser', 'diffusor', 'geurstokjes', 'diffuseur'],
        ['tütsü', 'buhur', 'incense', 'tütsülük', 'räucherstäbchen', 'wierook', 'encens'],
        ['dolum', 'yedek', 'refill', 'nachfüllung', 'navulling', 'recharge'],
        ['hediye', 'armağan', 'gift', 'geschenk', 'cadeau'],
        ['vanilya', 'vanilla', 'vanille'],
        ['lavanta', 'lavender', 'lavendel', 'lavande'],
        ['sedir', 'cedar', 'zeder', 'ceder', 'cèdre'],
        ['gül', 'rose', 'roos'],
        ['odunsu', 'woody', 'holzig', 'houtachtig', 'boisé'],
        ['çiçeksi', 'floral', 'blumig', 'bloemig'],
        ['isli', 'dumanlı', 'smoky', 'rauchig', 'rokerig', 'fumé'],
    ];

    /**
     * The letters a query loses, as Str::ascii() folds the stored text
     * (Product::buildSearchText): Turkish, then German, Dutch and French.
     */
    /** The languages that write a label with every word large. */
    private const TITLE_CASE = ['tr', 'en', 'de'];

    private const FOLD = [
        'ç' => 'c', 'ğ' => 'g', 'ı' => 'i', 'ö' => 'o', 'ş' => 's', 'ü' => 'u', 'â' => 'a', 'î' => 'i', 'û' => 'u', 'é' => 'e',
        'ä' => 'a', 'ß' => 'ss', 'à' => 'a', 'á' => 'a', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'ï' => 'i', 'í' => 'i', 'ô' => 'o',
        'ó' => 'o', 'ù' => 'u', 'ú' => 'u', 'ÿ' => 'y', 'ñ' => 'n', 'œ' => 'oe', 'æ' => 'ae',
    ];

    /** Turkish lower case without the Turkish letters: "Çiçeksi" → "ciceksi"; "Räucherstäbchen" → "raucherstabchen". */
    public static function fold(string $text): string
    {
        return strtr(tr_lower($text), self::FOLD);
    }

    /**
     * The folded words of a text: "Amber ve Sedir" → ["amber", "ve", "sedir"].
     *
     * @return list<string>
     */
    public static function words(string $text): array
    {
        return array_values(array_filter(
            preg_split('/[^a-z0-9]+/', self::fold($text)) ?: [],
            fn (string $word): bool => $word !== '',
        ));
    }

    /** Words a title keeps in lower case (conjunctions, prepositions and articles of the shop's languages). */
    private const SMALL_WORDS = [
        've', 'ile', 'için', 'veya', 'ya', 'da', 'de', 'and', 'or', 'for', 'of', 'the', 'in', 'to', 'with',
        'und', 'oder', 'für', 'mit', 'der', 'die', 'das', 'en', 'voor', 'met', 'het', 'et', 'ou', 'pour', 'avec', 'le', 'la', 'les',
        'du', 'des', 'au', 'aux',
    ];

    /** A conjunction or preposition in any of the languages ("ve", "and", "und"): never a spelling suggestion. */
    public static function isSmallWord(string $word): bool
    {
        return in_array(self::phrase($word), array_map(self::phrase(...), self::SMALL_WORDS), true);
    }

    /**
     * A search shown as a label in title case: "hediye seti" → "Hediye Seti",
     * "mum ve difüzör" → "Mum ve Difüzör" (Turkish i and ı kept apart on
     * the Turkish pages only: "iris" is "İris" there and "Iris" in English).
     * German too, whose nouns carry a capital ("Duftkerze Vanille"); Dutch
     * and French write only the first word large ("Bougie parfumée").
     */
    public static function display(string $text): string
    {
        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $locale = app()->getLocale();
        $turkish = $locale === 'tr';
        $everyWord = in_array($locale, self::TITLE_CASE, true);

        return implode(' ', array_map(function (string $word, int $index) use ($turkish, $everyWord): string {
            $lower = $turkish ? tr_lower($word) : mb_strtolower($word);

            if ($index > 0 && (! $everyWord || in_array($lower, self::SMALL_WORDS, true))) {
                return $lower;
            }

            $first = mb_substr($lower, 0, 1);
            $first = $turkish ? strtr($first, ['i' => 'İ', 'ı' => 'I']) : $first;

            return mb_strtoupper($first).mb_substr($lower, 1);
        }, $words, array_keys($words)));
    }

    /** The folded query as one phrase: "  Kokulu MUM " → "kokulu mum". */
    public static function phrase(string $text): string
    {
        return implode(' ', self::words($text));
    }

    /**
     * Drops the plural and a case or possessive ending a shopper adds
     * (mumlar, mumlari, difuzorlerde); short words keep their letters.
     */
    public static function stem(string $word): string
    {
        if (strlen($word) < 5) {
            return $word;
        }

        $cut = (string) preg_replace('/(lar|ler)(i|in|e|a|da|de|dan|den|im|imiz)?$/', '', $word);

        return strlen($cut) >= 3 ? $cut : $word;
    }

    /**
     * The query's terms, each with what else it may match: the stemmed word
     * first, then its synonyms (folded). "oda kokusu" → one term.
     *
     * @return list<list<string>>
     */
    public static function terms(string $query): array
    {
        $words = array_map(self::stem(...), self::words($query));
        $synonyms = self::synonymMap();
        $terms = [];

        for ($i = 0, $count = count($words); $i < $count; $i++) {
            $pair = $i + 1 < $count ? $words[$i].' '.$words[$i + 1] : null;

            if ($pair !== null && isset($synonyms[$pair])) {
                $terms[] = [$pair, ...$synonyms[$pair]];
                $i++;

                continue;
            }

            $terms[] = [$words[$i], ...($synonyms[$words[$i]] ?? [])];
        }

        return $terms;
    }

    /**
     * Every synonym group, folded, the shop's own groups first.
     *
     * @return list<list<string>>
     */
    public static function synonyms(): array
    {
        $extra = collect((array) Setting::get('search_synonyms', []))
            ->filter(fn (mixed $group): bool => is_array($group) && count($group) > 1)
            ->map(fn (array $group): array => array_values(array_map('strval', $group)))
            ->values()
            ->all();

        return [...self::SYNONYMS, ...$extra];
    }

    /**
     * Optimal string alignment distance (Damerau-Levenshtein with adjacent
     * transpositions), stopped once it passes $max (search.js › distance).
     */
    public static function distance(string $a, string $b, int $max): int
    {
        if (abs(strlen($a) - strlen($b)) > $max) {
            return $max + 1;
        }

        $previousTwo = [];
        $previous = range(0, strlen($b));

        for ($i = 1, $lengthA = strlen($a); $i <= $lengthA; $i++) {
            $row = [$i];
            $best = $i;

            for ($j = 1, $lengthB = strlen($b); $j <= $lengthB; $j++) {
                $cost = $a[$i - 1] === $b[$j - 1] ? 0 : 1;
                $value = min($previous[$j] + 1, $row[$j - 1] + 1, $previous[$j - 1] + $cost);

                if ($i > 1 && $j > 1 && $a[$i - 1] === $b[$j - 2] && $a[$i - 2] === $b[$j - 1]) {
                    $value = min($value, $previousTwo[$j - 2] + 1);
                }

                $row[$j] = $value;
                $best = min($best, $value);
            }

            if ($best > $max) {
                return $max + 1;
            }

            $previousTwo = $previous;
            $previous = $row;
        }

        return $previous[strlen($b)];
    }

    /**
     * For each folded word or phrase, the others in its groups.
     *
     * @return array<string, list<string>>
     */
    private static function synonymMap(): array
    {
        $map = [];

        foreach (self::synonyms() as $group) {
            $folded = array_map(self::phrase(...), $group);

            foreach ($folded as $key) {
                $map[$key] = array_values(array_unique([
                    ...($map[$key] ?? []),
                    ...array_filter($folded, fn (string $other): bool => $other !== $key),
                ]));
            }
        }

        return $map;
    }
}
