<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\HasRootSlug;
use App\Models\Concerns\HasTranslations;
use App\Support\Localization\HasRootPath;
use Database\Factories\ScentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One scent across every format (/amber-ve-sedir-kokusu/): the page lists
 * its candle, diffuser, spray and refill. content (translatable) holds the
 * page sections (rooms, story, faq).
 */
#[Fillable(['name', 'slug', 'lead', 'content', 'scent_family_id', 'shape', 'tone', 'is_active', 'seo_title', 'seo_description'])]
class Scent extends Model implements HasRootPath
{
    /** @use HasFactory<ScentFactory> */
    use Audited, HasFactory, HasRootSlug, HasTranslations, SoftDeletes;

    /** @var array<int, string> */
    protected array $translatable = ['name', 'slug', 'lead', 'content', 'seo_title', 'seo_description'];

    /** Database defaults, mirrored so a new model reads them before it is refreshed. */
    protected $attributes = [
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function rootPath(string $locale): string
    {
        return $this->slugFor($locale);
    }

    /** @return BelongsTo<ScentFamily, $this> */
    public function scentFamily(): BelongsTo
    {
        return $this->belongsTo(ScentFamily::class);
    }

    /** @return HasMany<Product, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class)->orderBy('sort');
    }

    protected function url(): Attribute
    {
        return Attribute::get(fn (): string => route('scent', $this));
    }

    /** The kinds of product a collection needs before it has a page: with one kind the page only repeats that product. */
    public const MIN_TYPES = 2;

    /**
     * On the site: switched on and holding at least two kinds of product on sale.
     *
     * @param  Builder<Scent>  $query
     */
    public function scopeListed(Builder $query): void
    {
        $query->where('is_active', true)->whereIn($this->qualifyColumn('id'), Product::query()
            ->visible()
            ->whereNotNull('scent_id')
            ->select('scent_id')
            ->groupBy('scent_id')
            ->havingRaw('count(distinct type) >= ?', [self::MIN_TYPES]));
    }

    public function isListed(): bool
    {
        return self::query()->listed()->whereKey($this->getKey())->exists();
    }

    /** @param  Builder<Scent>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
