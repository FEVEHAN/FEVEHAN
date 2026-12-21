<?php

namespace App\Models;

use App\Enums\NoteTier;
use App\Models\Concerns\HasRootSlug;
use App\Models\Concerns\HasTranslations;
use App\Support\Localization\HasRootPath;
use Database\Factories\ScentNoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A note (/mango/): its family, where it usually sits (tier: 0
 * top, 1 heart, 2 base) and its page. content (translatable) holds the
 * page sections of data.py › NOTE_PAGES: smell, character, season,
 * profile, sources, made, ours, pairs, home, faq.
 */
#[Fillable([
    'name', 'slug', 'scent_family_id', 'tier', 'lead', 'content', 'shape', 'tone', 'is_published', 'sort',
    'seo_title', 'seo_description',
])]
class ScentNote extends Model implements HasRootPath
{
    /** @use HasFactory<ScentNoteFactory> */
    use HasFactory, HasRootSlug, HasTranslations;

    /** @var array<int, string> */
    protected array $translatable = ['name', 'slug', 'lead', 'content', 'seo_title', 'seo_description'];

    /** Database defaults, mirrored so a new model reads them before it is refreshed. */
    protected $attributes = [
        'tier' => 1,
        'is_published' => true,
        'sort' => 0,
    ];

    protected function casts(): array
    {
        return [
            'tier' => 'integer',
            'is_published' => 'boolean',
            'sort' => 'integer',
        ];
    }

    public function rootPath(string $locale): string
    {
        return $this->slugFor($locale);
    }

    /* The panel addresses a note by its Turkish or page-language slug. */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function getRouteKey(): mixed
    {
        return $this->slugFor(app()->getLocale());
    }

    public function resolveRouteBinding($value, $field = null): ?Model
    {
        if ($field !== null && $field !== 'slug') {
            return parent::resolveRouteBinding($value, $field);
        }

        return static::query()->where('slug->'.app()->getLocale(), (string) $value)->first()
            ?? static::query()->where('slug->tr', (string) $value)->first();
    }

    /** @return BelongsTo<ScentFamily, $this> */
    public function scentFamily(): BelongsTo
    {
        return $this->belongsTo(ScentFamily::class);
    }

    /** @return BelongsToMany<Product, $this> */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_scent_note')->withPivot(['tier', 'sort']);
    }

    protected function noteTier(): Attribute
    {
        return Attribute::get(fn (): NoteTier => NoteTier::fromIndex($this->tier));
    }

    protected function url(): Attribute
    {
        return Attribute::get(fn (): string => route('scent-note', $this));
    }

    /** Has its own long page (the sections of NOTE_PAGES). */
    public function hasPage(): bool
    {
        return ! empty($this->content);
    }

    /** @param  Builder<ScentNote>  $query */
    public function scopePublished(Builder $query): void
    {
        $query->where('is_published', true);
    }
}
