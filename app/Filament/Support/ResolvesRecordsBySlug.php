<?php

namespace App\Filament\Support;

use App\Models\SlugRedirect;
use BackedEnum;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Readable record addresses in the panel: /admin/products/amber-ve-sedir/edit
 * instead of /admin/products/12/edit.
 *
 * Filament's $recordRouteKeyName cannot name a JSON path ("slug->tr"): the
 * page reads it back with getAttribute() between Livewire requests, which
 * the strict models refuse. So every URL the resource builds swaps a record
 * for its address (the first column of recordAddressColumns()), and route
 * binding tries those columns in order, then a root slug's old addresses
 * (slug_redirects), then the numeric key (old links, Livewire round trips).
 *
 * @mixin \Filament\Resources\Resource
 */
trait ResolvesRecordsBySlug
{
    /**
     * Columns that hold the record's address, the canonical one first; a
     * translatable column is named with its language ("slug->tr").
     *
     * @return list<string>
     */
    protected static function recordAddressColumns(): array
    {
        return ['slug->tr', 'slug->en'];
    }

    /**
     * @param  array<mixed>  $parameters
     */
    public static function getUrl(?string $name = null, array $parameters = [], bool $isAbsolute = true, ?string $panel = null, ?Model $tenant = null, bool $shouldGuessMissingParameters = false, ?string $configuration = null): string
    {
        if (($parameters['record'] ?? null) instanceof Model) {
            $parameters['record'] = static::getRecordAddress($parameters['record']);
        }

        return parent::getUrl($name, $parameters, $isAbsolute, $panel, $tenant, $shouldGuessMissingParameters, $configuration);
    }

    /** The attribute the address is read from ("slug", "key"). */
    public static function getRecordAddressAttribute(): string
    {
        return explode('->', static::recordAddressColumns()[0], 2)[0];
    }

    /** The record's address: its canonical slug (or key), else its id. */
    public static function getRecordAddress(Model $record): int|string
    {
        [$attribute, $locale] = array_pad(explode('->', static::recordAddressColumns()[0], 2), 2, null);

        if (! array_key_exists($attribute, $record->getAttributes())) {
            return $record->getKey();
        }

        $value = $locale !== null && method_exists($record, 'getTranslations')
            ? ($record->getTranslations($attribute)[$locale] ?? null)
            : $record->getAttribute($attribute);

        if ($value instanceof BackedEnum) {
            $value = $value->value;
        }

        return is_scalar($value) && filled($value) ? (string) $value : $record->getKey();
    }

    public static function resolveRecordRouteBinding(int|string $key, ?Closure $modifyQuery = null): ?Model
    {
        $query = function () use ($modifyQuery): Builder {
            $query = static::getRecordRouteBindingEloquentQuery();

            return $modifyQuery instanceof Closure ? ($modifyQuery($query) ?? $query) : $query;
        };

        $key = (string) $key;

        foreach (static::recordAddressColumns() as $column) {
            $record = $query()->where($column, $key)->first();

            if ($record !== null) {
                return $record;
            }
        }

        $model = app(static::getModel());

        if (method_exists($model, 'slugRedirects')) {
            $redirectedTo = SlugRedirect::query()
                ->where('slug', $key)
                ->where('sluggable_type', $model->getMorphClass())
                ->value('sluggable_id');

            if ($redirectedTo !== null && ($record = $query()->whereKey($redirectedTo)->first()) !== null) {
                return $record;
            }
        }

        return ctype_digit($key) ? $query()->whereKey((int) $key)->first() : null;
    }
}
