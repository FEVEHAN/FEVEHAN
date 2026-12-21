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
        $stop = self::STOP[$locale] ?? self::STOP['en'];   // any other language: the English small words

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
