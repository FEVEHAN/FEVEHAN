<?php

namespace App\Domain\Catalog;

use App\Models\SearchLog;

/**
 * Records what is searched (search_logs) and reads it back: "Bu Hafta En
 * Çok Arananlar" are the phrases searched most in the last 7 days that found
 * something (a phrase must be searched at least twice to count, so a single
 * odd query never reaches the page); the panel lists the ones that found
 * nothing.
 */
class SearchLogger
{
    public const WEEK_DAYS = 7;

    public const MIN_SEARCHES = 2;

    public static function record(string $query, int $results): void
    {
        $phrase = SearchText::phrase($query);

        if ($phrase === '') {
            return;
        }

        SearchLog::query()->create([
            'phrase' => mb_substr($phrase, 0, 120),
            'query' => mb_substr(trim($query), 0, 120),
            'results_count' => min(65535, max(0, $results)),
            'locale' => app()->getLocale(),
        ]);
    }

    /**
     * The week's most searched in the page's language, as the shoppers
     * wrote them (the commonest spelling of each phrase): a Turkish word is
     * not a suggestion on the English page.
     *
     * @return list<string>
     */
    public static function weekly(int $limit = 8): array
    {
        $locale = app()->getLocale();
        $phrases = SearchLog::query()
            ->where('locale', $locale)
            ->where('created_at', '>=', now()->subDays(self::WEEK_DAYS))
            ->where('results_count', '>', 0)
            ->selectRaw('phrase, count(*) as searches')
            ->groupBy('phrase')
            ->havingRaw('count(*) >= ?', [self::MIN_SEARCHES])
            ->orderByDesc('searches')
            ->orderBy('phrase')
            ->limit($limit)
            ->pluck('phrase')
            ->all();

        return array_map(fn (string $phrase): string => (string) SearchLog::query()
            ->where('phrase', $phrase)
            ->where('locale', $locale)
            ->where('created_at', '>=', now()->subDays(self::WEEK_DAYS))
            ->selectRaw('query, count(*) as uses')
            ->groupBy('query')
            ->orderByDesc('uses')
            ->value('query'), $phrases);
    }
}
