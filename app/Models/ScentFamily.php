<?php

namespace App\Models;

use App\Enums\ScentFamilyKey;
use App\Models\Concerns\HasRootSlug;
use App\Models\Concerns\HasTranslations;
use App\Support\Localization\HasRootPath;
use Database\Factories\ScentFamilyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A scent family (data.py › FAMILIES): the filter, the swatch colour
 * (family--<key>) and the family tiles. notes (translatable) is the
 * tile's example line ("Sedir, sandal ağacı, amber"); neighbours are the
 * keys of the families that sit next to it.
 */
#[Fillable(['key', 'name', 'slug', 'description', 'notes', 'neighbours', 'shape', 'tone', 'sort'])]
class ScentFamily extends Model implements HasRootPath
{
    /** @use HasFactory<ScentFamilyFactory> */
    use HasFactory, HasRootSlug, HasTranslations;

    /** @var array<int, string> */
    protected array $translatable = ['name', 'slug', 'description', 'notes'];

    /* A family saved without an address takes its name's (before HasRootSlug checks it). */
    protected static function booting(): void
    {
        static::saving(function (ScentFamily $family): void {
            if (array_filter($family->getTranslations('slug')) === []) {
                $slugs = [];

                foreach (array_filter($family->getTranslations('name')) as $locale => $name) {
                    $slugs[$locale] = Str::slug((string) $name, '-', $locale);
                }

                $family->setTranslations('slug', $slugs);
            }
        });
    }

    public function rootPath(string $locale): string
    {
        return $this->slugFor($locale);
    }

    protected function url(): Attribute
    {
        return Attribute::get(fn (): string => route('scent-family', $this));
    }

    protected function casts(): array
    {
        return [
            'key' => ScentFamilyKey::class,
            'neighbours' => 'array',
            'sort' => 'integer',
        ];
    }

    /** @return HasMany<Product, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /** @return HasMany<ScentNote, $this> */
    public function scentNotes(): HasMany
    {
        return $this->hasMany(ScentNote::class)->orderBy('sort');
    }

    /** @return HasMany<Scent, $this> */
    public function scents(): HasMany
    {
        return $this->hasMany(Scent::class);
    }
}
