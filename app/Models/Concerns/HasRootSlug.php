<?php

namespace App\Models\Concerns;

use App\Domain\Catalog\FilterPath;
use App\Domain\Catalog\SlugReferences;
use App\Models\Category;
use App\Models\Product;
use App\Models\Scent;
use App\Models\ScentFamily;
use App\Models\ScentNote;
use App\Models\Slug;
use App\Models\SlugRedirect;
use App\Rules\ReservedSlug;
use App\Rules\SlugWithoutNumber;
use App\Support\Localization\Locales;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Root namespace (decision 0058): products, categories and scents share
 * /<slug>/ and /en/<slug>/. The model keeps its slugs in a translatable
 * "slug" column; on save this trait
 *
 * - rejects a malformed slug, a long number (App\Rules\SlugWithoutNumber),
 *   a reserved word (App\Rules\ReservedSlug) and
 *   a slug another record holds in any language (the message names it): an
 *   address answers in both languages whichever language's slug it is
 *   written with (Slug::resolve), so one word belongs to one record;
 * - writes the slugs table (one row per language, unique(locale, slug)),
 *   which SlugController reads to resolve an address;
 * - keeps a changed slug (slug_redirects): the old address answers 301 to
 *   the record's current address (SlugController, decision 0184). It points
 *   at the record, not at a slug, so nothing chains; a slug taken again
 *   drops its old row;
 * - moves what the panel picked by the old Turkish slug to the new one
 *   (SlugReferences, decision 0189).
 *
 * @mixin Model
 */
trait HasRootSlug
{
    public const SLUG_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    public static function bootHasRootSlug(): void
    {
        static::saving(function (Model $model): void {
            /** @var Model&HasRootSlug $model */
            if (! $model->exists || $model->isDirty('slug')) {
                $model->validateRootSlugs();
            }
        });

        static::saved(function (Model $model): void {
            /** @var Model&HasRootSlug $model */
            if ($model->wasRecentlyCreated || $model->wasChanged('slug')) {
                $model->syncRootSlugs();
                SlugReferences::follow($model);
            }
        });

        /*
         * Trashed: the address is freed (the storefront no longer finds the
         * record) but the old-address redirects stay for the restore.
         * Erased for good: both go.
         */
        static::deleted(function (Model $model): void {
            /** @var Model&HasRootSlug $model */
            $model->rootSlugs()->delete();

            if (! method_exists($model, 'isForceDeleting') || $model->isForceDeleting()) {
                $model->slugRedirects()->delete();
            }
        });

        if (in_array(SoftDeletes::class, class_uses_recursive(static::class), true)) {
            static::restoring(function (Model $model): void {
                /** @var Model&HasRootSlug $model */
                $model->validateRootSlugs();
            });

            static::restored(function (Model $model): void {
                /** @var Model&HasRootSlug $model */
                $model->syncRootSlugs();
            });
        }
    }

    /** @return MorphMany<Slug, $this> */
    public function rootSlugs(): MorphMany
    {
        return $this->morphMany(Slug::class, 'sluggable');
    }

    /** @return MorphMany<SlugRedirect, $this> */
    public function slugRedirects(): MorphMany
    {
        return $this->morphMany(SlugRedirect::class, 'sluggable');
    }

    /** The slug in a language, falling back to Turkish. */
    public function slugFor(string $locale): string
    {
        return (string) $this->translate('slug', $locale);
    }

    /** @param  Builder<static>  $query */
    public function scopeWhereSlug(Builder $query, string $slug, ?string $locale = null): void
    {
        $query->where('slug->'.($locale ?? app()->getLocale()), $slug);
    }

    /**
     * @return array<string, string> locale => slug
     */
    public function rootSlugValues(): array
    {
        return array_filter(
            array_map(fn ($slug): string => is_string($slug) ? trim($slug) : '', $this->getTranslations('slug')),
            fn (string $slug): bool => $slug !== '',
        );
    }

    /**
     * @throws ValidationException
     */
    public function validateRootSlugs(): void
    {
        $slugs = $this->rootSlugValues();

        if (! isset($slugs[config('app.fallback_locale', 'tr')])) {
            throw ValidationException::withMessages([
                'slug.tr' => __('Türkçe adres (slug) zorunlu.'),
            ]);
        }

        foreach ($slugs as $locale => $slug) {
            $field = "slug.{$locale}";

            if (preg_match(self::SLUG_PATTERN, $slug) !== 1) {
                throw ValidationException::withMessages([
                    $field => __('Adres yalnız küçük harf, rakam ve tire içerebilir: :slug', ['slug' => $slug]),
                ]);
            }

            if (SlugWithoutNumber::hasNumber($slug)) {
                throw ValidationException::withMessages([$field => SlugWithoutNumber::message($slug)]);
            }

            if (ReservedSlug::isReserved($slug)) {
                throw ValidationException::withMessages([
                    $field => __('“:slug” adresi sitenin bir sayfasına ayrılmış; başka bir adres yazın.', ['slug' => $slug]),
                ]);
            }

            /* A subcategory shares its place in the address with the list's filters (/mum/<here>/). */
            if ($this instanceof Category && $this->parent_id !== null && Locales::in($locale, fn (): ?array => FilterPath::parse([$slug])) !== null) {
                throw ValidationException::withMessages([
                    $field => __('“:slug” liste filtresinin kullandığı bir kelime; alt kategori için başka bir adres yazın.', ['slug' => $slug]),
                ]);
            }

            $taken = Slug::query()
                ->where('slug', $slug)
                ->where(fn (Builder $query) => $query
                    ->where('sluggable_type', '!=', $this->getMorphClass())
                    ->orWhere('sluggable_id', '!=', $this->getKey() ?? 0))
                ->with('sluggable')
                ->first();

            if ($taken !== null) {
                throw ValidationException::withMessages([
                    $field => __('“:slug” adresi zaten kullanılıyor: :record.', [
                        'slug' => $slug,
                        'record' => self::describeSluggable($taken->sluggable, $taken->sluggable_type, $taken->sluggable_id),
                    ]),
                ]);
            }
        }
    }

    /** Writes the slugs table after a save; a changed slug becomes an old address (301 to the current one). */
    public function syncRootSlugs(): void
    {
        $slugs = $this->rootSlugValues();

        DB::transaction(function () use ($slugs): void {
            $current = $this->rootSlugs()->get()->keyBy('locale');

            foreach ($current as $locale => $row) {
                if (($slugs[$locale] ?? null) !== $row->slug) {
                    $this->keepAsRedirect($locale, $row->slug);

                    if (! isset($slugs[$locale])) {
                        $row->delete();
                    }
                }
            }

            foreach ($slugs as $locale => $slug) {
                SlugRedirect::query()->where('slug', $slug)->delete();

                $this->rootSlugs()->updateOrCreate(['locale' => $locale], ['slug' => $slug]);
            }
        });
    }

    /** "Ürün “Amber ve Sedir” (#12)": who holds a slug, for the conflict message. */
    public static function describeSluggable(?Model $model, string $type, int|string $id): string
    {
        $kind = match ($model !== null ? $model::class : $type) {
            Product::class => __('Ürün'),
            Category::class => __ctx('record', 'Kategori'),
            Scent::class => __('Koku koleksiyonu'),
            ScentFamily::class => __('Koku'),
            ScentNote::class => __('Koku notası'),
            default => class_basename($type),
        };

        $name = $model !== null && method_exists($model, 'translate') ? (string) $model->translate('name') : '';

        return trim($kind.($name !== '' ? ' “'.$name.'”' : '').' (#'.$id.')');
    }

    private function keepAsRedirect(string $locale, string $slug): void
    {
        SlugRedirect::query()->updateOrCreate(
            ['locale' => $locale, 'slug' => $slug],
            ['sluggable_type' => $this->getMorphClass(), 'sluggable_id' => $this->getKey()],
        );
    }
}
