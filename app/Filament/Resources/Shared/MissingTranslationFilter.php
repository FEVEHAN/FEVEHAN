<?php

namespace App\Filament\Resources\Shared;

use App\Filament\Support\Fields;
use App\Support\Localization\Locales;
use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * "İngilizce Çevirisi Eksik": the records that have a text in Turkish whose
 * translation is not written yet, one filter per language that is on
 * (Ayarlar › Diller) besides Turkish. A record is listed when any of its
 * translatable values (name, address, texts, SEO fields …) is filled in
 * Turkish and empty in that language; the storefront shows the Turkish
 * text there until it is written.
 */
final class MissingTranslationFilter
{
    /**
     * The filters of a list, one per other language; none when Turkish is
     * the only language.
     *
     * @return array<int, Filter>
     */
    public static function all(): array
    {
        return array_map(self::make(...), Locales::others());
    }

    public static function make(string $locale): Filter
    {
        return Filter::make("missing_{$locale}")
            ->label(__(':language Çevirisi Eksik', ['language' => Fields::localeLabel($locale)]))
            ->toggle()
            ->query(fn (Builder $query): Builder => self::apply($query, $locale));
    }

    /**
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    public static function apply(Builder $query, string $locale): Builder
    {
        $attributes = self::attributes($query->getModel());

        if ($attributes === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $query) use ($attributes, $locale): void {
            foreach ($attributes as $attribute) {
                $query->orWhere(fn (Builder $query): Builder => $query
                    ->whereNotNull($attribute.'->'.Locales::DEFAULT)
                    ->where($attribute.'->'.Locales::DEFAULT, '!=', '')
                    ->where(fn (Builder $query): Builder => $query
                        ->whereNull($attribute.'->'.$locale)
                        ->orWhere($attribute.'->'.$locale, '')));
            }
        });
    }

    /**
     * The translatable values of a record that Turkish has and the language
     * has not, by attribute name (for a test or a hint).
     *
     * @return list<string>
     */
    public static function missing(Model $record, string $locale): array
    {
        $missing = [];

        foreach (self::attributes($record) as $attribute) {
            $values = $record->getTranslations($attribute);

            if (filled($values[Locales::DEFAULT] ?? null) && blank($values[$locale] ?? null)) {
                $missing[] = $attribute;
            }
        }

        return $missing;
    }

    /** @return array<int, string> */
    private static function attributes(Model $model): array
    {
        return method_exists($model, 'getTranslatableAttributes') ? $model->getTranslatableAttributes() : [];
    }
}
