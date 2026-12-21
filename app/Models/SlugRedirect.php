<?php

namespace App\Models;

use Database\Factories\SlugRedirectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * An old root slug: /<old>/ answers 301 to the record's current address.
 * It points at the record, never at another slug, so redirects never chain.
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

    /** The record an old slug belonged to, or null. */
    public static function resolve(string $slug, ?string $locale = null): ?Model
    {
        return static::query()->for($slug, $locale)->with('sluggable')->first()?->sluggable;
    }
}
