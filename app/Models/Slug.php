<?php

namespace App\Models;

use App\Support\Localization\Locales;
use Database\Factories\SlugFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * The root namespace index: which product, category or scent answers
 * /<slug>/ in a language. Written by Concerns\HasRootSlug, read by
 * SlugController.
 */
#[Fillable(['locale', 'slug', 'sluggable_type', 'sluggable_id'])]
class Slug extends Model
{
    /** @use HasFactory<SlugFactory> */
    use HasFactory;

    /** @return MorphTo<Model, $this> */
    public function sluggable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @param  Builder<Slug>  $query */
    public function scopeFor(Builder $query, string $slug, ?string $locale = null): void
    {
        $query->where('locale', $locale ?? app()->getLocale())->where('slug', $slug);
    }

    /**
     * The record at /<slug>/ in a language, or null. The language's own slug
     * first; then the same word as a slug of another language (Turkish
     * first): an address written with the other language's slug shows the
     * record in the language of the address (SlugController: 200, no
     * redirect; the page names the record's own address in that language as
     * canonical). A record of the address's own language is never displaced
     * by another language's slug.
     */
    public static function resolve(string $slug, ?string $locale = null): ?Model
    {
        $locale ??= app()->getLocale();
        $rows = static::query()->where('slug', $slug)->with('sluggable')->orderBy('id')->get()
            ->filter(fn (Slug $row): bool => $row->sluggable !== null);

        return ($rows->firstWhere('locale', $locale) ?? $rows->firstWhere('locale', Locales::DEFAULT) ?? $rows->first())?->sluggable;
    }
}
