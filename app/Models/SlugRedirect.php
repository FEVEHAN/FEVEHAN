<?php

namespace App\Models;

use App\Support\Localization\Locales;
use Database\Factories\SlugRedirectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * An old root slug: /<old>/ answers 301 to the record's current address
 * in the language of the address (SlugController, decision 0184). It
 * points at the record, never at another slug, so nothing chains.
 */
#[Fillable(['locale', 'slug', 'sluggable_type', 'sluggable_id'])]
class SlugRedirect extends Model
{
    /** @use HasFactory<SlugRedirectFactory> */
    use HasFactory;

    /** @return MorphTo<Model, $this> */
    public function sluggable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @param  Builder<SlugRedirect>  $query */
    public function scopeFor(Builder $query, string $slug, ?string $locale = null): void
    {
        $query->where('locale', $locale ?? app()->getLocale())->where('slug', $slug);
    }

    /**
     * The record an old slug belonged to, or null: the language's own old
     * slugs first, then the other languages' (Turkish first), as
     * Slug::resolve reads the current ones.
     */
    public static function resolve(string $slug, ?string $locale = null): ?Model
    {
        $locale ??= app()->getLocale();
        $rows = static::query()->where('slug', $slug)->with('sluggable')->orderBy('id')->get()
            ->filter(fn (SlugRedirect $row): bool => $row->sluggable !== null);

        return ($rows->firstWhere('locale', $locale) ?? $rows->firstWhere('locale', Locales::DEFAULT) ?? $rows->first())?->sluggable;
    }
}
