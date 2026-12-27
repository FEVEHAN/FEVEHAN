<?php

namespace App\Domain\Assistant;

/**
 * The words of a question, for matching: lower case in the page's
 * language, without punctuation and the small words every sentence has.
 * Two words match when the shorter (three letters at least) starts the
 * longer, so “mumlarınız” finds “mum” and “siparişim” finds “sipariş”.
 */
final class Words
{
    /** Words that say nothing about the subject. */
    private const STOP = [
        'tr' => ['ve', 'ile', 'bir', 'bu', 'şu', 'o', 'mi', 'mı', 'mu', 'mü', 'ne', 'de', 'da', 'ki', 'ben', 'beni', 'bana', 'benim', 'siz', 'size', 'sizin', 'sizi', 'var', 'yok', 'ya', 'çok', 'daha', 'en', 'gibi', 'olan', 'olarak', 'ama', 'veya', 'için', 'merhaba', 'lütfen', 'acaba', 'şey', 'bi', 'bunu', 'şunu', 'neyi', 'hiç', 'her', 'nasıl', 'hangi', 'olur', 'mısınız', 'misiniz', 'miyim', 'mıyım', 'istiyorum', 'arıyorum'],
        'en' => ['the', 'a', 'an', 'is', 'are', 'be', 'do', 'does', 'how', 'what', 'which', 'for', 'to', 'of', 'my', 'i', 'me', 'you', 'your', 'and', 'or', 'in', 'on', 'can', 'it', 'with', 'hello', 'hi', 'please', 'there', 'any', 'this', 'that', 'want', 'looking', 'would', 'should', 'could', 'will', 'get'],
        'de' => ['der', 'die', 'das', 'den', 'dem', 'ein', 'eine', 'einen', 'ist', 'sind', 'sein', 'wie', 'was', 'welche', 'welcher', 'welches', 'für', 'zu', 'von', 'mein', 'meine', 'ich', 'mich', 'mir', 'sie', 'ihr', 'ihre', 'und', 'oder', 'in', 'im', 'auf', 'kann', 'es', 'mit', 'hallo', 'bitte', 'gibt', 'dies', 'diese', 'dieser', 'möchte', 'suche', 'würde', 'sollte', 'könnte', 'wird', 'bekomme'],
        'nl' => ['de', 'het', 'een', 'is', 'zijn', 'hoe', 'wat', 'welke', 'voor', 'te', 'van', 'mijn', 'ik', 'mij', 'me', 'u', 'uw', 'je', 'jouw', 'en', 'of', 'in', 'op', 'kan', 'met', 'hallo', 'hoi', 'alstublieft', 'graag', 'er', 'dit', 'dat', 'deze', 'wil', 'zoek', 'zou', 'moet', 'zal', 'krijg'],
        'fr' => ['le', 'la', 'les', 'un', 'une', 'des', 'du', 'de', 'est', 'sont', 'être', 'comment', 'quel', 'quelle', 'quels', 'quelles', 'que', 'quoi', 'pour', 'à', 'au', 'aux', 'mon', 'ma', 'mes', 'je', 'me', 'moi', 'vous', 'votre', 'vos', 'et', 'ou', 'en', 'dans', 'sur', 'peut', 'puis', 'il', 'elle', 'avec', 'bonjour', 'salut', 'merci', 'ce', 'cet', 'cette', 'ces', 'veux', 'voudrais', 'cherche', 'faut', 'avoir'],
    ];

    /**
     * The question's words, each once.
     *
     * @return list<string>
     */
    public static function of(string $text, ?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $lower = $locale === 'tr' ? tr_lower($text) : mb_strtolower($text);
        $words = preg_split('/[^\p{L}\p{N}]+/u', $lower, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $stop = self::STOP[$locale] ?? self::STOP['en'];   // a language without a list: the English small words

        return array_values(array_unique(array_filter(
            $words,
            fn (string $word): bool => mb_strlen($word) >= 2 && ! in_array($word, $stop, true),
        )));
    }

    /** Whether two words are the same word with different endings. */
    public static function match(string $one, string $other): bool
    {
        if ($one === $other) {
            return true;
        }

        [$short, $long] = mb_strlen($one) <= mb_strlen($other) ? [$one, $other] : [$other, $one];

        return mb_strlen($short) >= 3 && str_starts_with($long, mb_substr($short, 0, 6));
    }

    /**
     * How many of the words appear among the others.
     *
     * @param  list<string>  $words
     * @param  list<string>  $among
     */
    public static function overlap(array $words, array $among): int
    {
        return count(array_filter($words, fn (string $word): bool => self::any($word, $among)));
    }

    /**
     * Whether a word appears among the others.
     *
     * @param  list<string>  $among
     */
    public static function any(string $word, array $among): bool
    {
        foreach ($among as $other) {
            if (self::match($word, $other)) {
                return true;
            }
        }

        return false;
    }
}
