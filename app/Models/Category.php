<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\HasRootSlug;
use App\Models\Concerns\HasTranslations;
use App\Support\Localization\HasRootPath;
use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A product category (decision 0062): Oda Kokusu, Mum, Tütsü at the root
 * (/mum/); a subcategory one level under (/mum/kokulu-mum/). guide and
 * faq are translatable JSON sections of the category page.
 */
#[Fillable([
    'parent_id', 'name', 'slug', 'lead', 'description', 'guide', 'faq', 'shape', 'tone', 'sort', 'is_active',
    'seo_title', 'seo_description',
])]
class Category extends Model implements HasRootPath
{
    /** @use HasFactory<CategoryFactory> */
    use Audited, HasFactory, HasRootSlug, HasTranslations, SoftDeletes;

    /** @var array<int, string> */
    protected array $translatable = ['name', 'slug', 'lead', 'description', 'guide', 'faq', 'seo_title', 'seo_description'];

    /** Database defaults, mirrored so a new model reads them before it is refreshed. */
    protected $attributes = [
        'sort' => 0,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /** "mum" or, for a subcategory, "mum/kokulu-mum". */
    public function rootPath(string $locale): string
    {
        $own = $this->slugFor($locale);

        return $this->parent !== null ? $this->parent->slugFor($locale).'/'.$own : $own;
    }

    /** @return BelongsTo<Category, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    /** @return HasMany<Category, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(Category::class, 'parent_id')->orderBy('sort');
    }

    /** @return HasMany<Product, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    protected function url(): Attribute
    {
        return Attribute::get(fn (): string => route('collection', $this));
    }

    /**
     * Visible products in the category and its subcategories; read from
     * withCount('products') when loaded.
     */
    protected function productsCount(): Attribute
    {
        return Attribute::get(function (): int {
            if (array_key_exists('products_count', $this->attributes)) {
                return (int) $this->attributes['products_count'];
            }

            return Product::query()->visible()->inCategory($this)->count();
        });
    }

    /**
     * Whether the category's own address is open to search engines: it has
     * a product on sale (its subcategories' count). The one place the rule
     * is written: the page's robots (CategoryListing::robots) and every
     * list of indexable addresses (PublicAddresses: the sitemaps, llms.txt,
     * IndexNow, the HTML site map) read it, so an empty category is
     * "noindex, follow" and listed nowhere, and its first product brings it
     * back.
     */
    public function isIndexable(): bool
    {
        return $this->products_count > 0;
    }

    /** @param  Builder<Category>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @param  Builder<Category>  $query */
    public function scopeRoots(Builder $query): void
    {
        $query->whereNull('parent_id')->orderBy('sort');
    }
}
