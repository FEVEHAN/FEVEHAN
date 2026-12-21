<?php

namespace App\Models\Concerns;

use App\Rules\SlugWithoutNumber;
use App\Support\Localization\Locales;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Validation\ValidationException;

/**
 * Records addressed by a slug inside a section (/blog/<slug>/,
 * /kampanyalar/<slug>/): the slug is translatable, the
 * route key is the slug in the page's language (Turkish when the
 * translation has none) and route binding finds the record by that slug.
 * A slug may appear once among the records sharing the section
 * (sectionSlugSiblings(): posts, categories and authors share /blog/).
 *
 * @mixin Model
 */
trait HasSectionSlug
{
    public static function bootHasSectionSlug(): void
    {
        static::saving(function (Model $model): void {
            /** @var Model&HasSectionSlug $model */
            if (! $model->exists || $model->isDirty('slug')) {
                $model->validateSectionSlugs();
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function getRouteKey(): mixed
    {
        return $this->slugFor(app()->getLocale());
    }

    /** The slug in a language, falling back to Turkish. */
    public function slugFor(string $locale): string
    {
        return (string) $this->translate('slug', $locale);
    }

    /**
     * The page's language first, then any language: an English page whose
     * record has no English slug links with the Turkish one, and an old
     * link in the other language still finds the record (the controller
     * redirects to the canonical address).
     */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        if ($field !== null && $field !== 'slug') {
            return parent::resolveRouteBinding($value, $field);
        }

        return static::findBySlug((string) $value, app()->getLocale());
    }

    public static function findBySlug(string $slug, ?string $locale = null): ?static
    {
        $locale ??= app()->getLocale();

        $found = static::query()->where('slug->'.$locale, $slug)->first();

        if ($found !== null) {
            return $found;
        }

        foreach (Locales::known() as $other) {
            if ($other !== $locale && ($found = static::query()->where('slug->'.$other, $slug)->first()) !== null) {
                return $found;
            }
        }

        return null;
    }

    /** @param  Builder<static>  $query */
    public function scopeWhereSlug(Builder $query, string $slug, ?string $locale = null): void
    {
        $query->where('slug->'.($locale ?? app()->getLocale()), $slug);
    }

    /**
     * Models whose records share this section's addresses.
     *
     * @return array<int, class-string<Model>>
     */
    public static function sectionSlugSiblings(): array
    {
        return [static::class];
    }

    /**
     * @throws ValidationException
     */
    public function validateSectionSlugs(): void
    {
        $slugs = array_filter($this->getTranslations('slug'), fn ($slug): bool => is_string($slug) && $slug !== '');

        if (! isset($slugs[config('app.fallback_locale', 'tr')])) {
            throw ValidationException::withMessages(['slug.tr' => __('Türkçe adres (slug) zorunlu.')]);
        }

        foreach ($slugs as $locale => $slug) {
            if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) !== 1) {
                throw ValidationException::withMessages([
                    "slug.{$locale}" => __('Adres yalnız küçük harf, rakam ve tire içerebilir: :slug', ['slug' => $slug]),
                ]);
            }

            if (SlugWithoutNumber::hasNumber($slug)) {
                throw ValidationException::withMessages(["slug.{$locale}" => SlugWithoutNumber::message($slug)]);
            }

            foreach (static::sectionSlugSiblings() as $class) {
                $taken = $class::query()
                    ->withoutGlobalScope(SoftDeletingScope::class)
                    ->where('slug->'.$locale, $slug)
                    ->when($class === static::class && $this->exists, fn (Builder $query) => $query->whereKeyNot($this->getKey()))
                    ->first();

                if ($taken !== null) {
                    $attributes = $taken->getAttributes();
                    $label = array_key_exists('name', $attributes) ? $taken->translate('name') : (array_key_exists('title', $attributes) ? $taken->translate('title') : '');

                    throw ValidationException::withMessages([
                        "slug.{$locale}" => __('“:slug” adresi zaten kullanılıyor: :record.', [
                            'slug' => $slug,
                            'record' => class_basename($class).' “'.$label.'” (#'.$taken->getKey().')',
                        ]),
                    ]);
                }
            }
        }
    }
}
