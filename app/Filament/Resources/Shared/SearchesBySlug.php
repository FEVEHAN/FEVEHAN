<?php

namespace App\Filament\Resources\Shared;

use App\Support\Localization\Locales;
use Filament\GlobalSearch\GlobalSearchResult;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Global search for a record whose name is stored in several languages:
 * the words are turned into an address ("Kış Mumu" → "kis-mumu") and
 * looked for in the addresses of every language, as the lists do (the
 * database keeps the names with escaped letters, so a name cannot be
 * matched as typed).
 */
trait SearchesBySlug
{
    /** @return array<int, string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['slug'];
    }

    /** @return Collection<int, GlobalSearchResult> */
    public static function getGlobalSearchResults(string $search): Collection
    {
        $term = Str::slug($search, '-', 'tr');

        if ($term === '') {
            return collect();
        }

        $query = static::getGlobalSearchEloquentQuery()->where(function ($query) use ($term): void {
            foreach (Locales::known() as $locale) {
                $query->orWhere('slug->'.$locale, 'like', '%'.$term.'%');
            }
        });

        static::modifyGlobalSearchQuery($query, $search);

        return $query
            ->limit(static::getGlobalSearchResultsLimit())
            ->get()
            ->map(function ($record): ?GlobalSearchResult {
                $url = static::getGlobalSearchResultUrl($record);

                if (blank($url)) {
                    return null;
                }

                return new GlobalSearchResult(
                    title: static::getGlobalSearchResultTitle($record),
                    url: $url,
                    details: static::getGlobalSearchResultDetails($record),
                );
            })
            ->filter();
    }
}
