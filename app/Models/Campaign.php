<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\HasSectionSlug;
use App\Models\Concerns\HasTranslations;
use Database\Factories\CampaignFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A campaign (/kampanyalar/yilbasi-2025/). An ended campaign keeps its
 * page (old links) and says so (is_ended). period_label is the card's
 * line ("31 Aralık’a kadar", "Süresiz"); cta_url per language.
 */
#[Fillable([
    'name', 'slug', 'lead', 'body', 'terms', 'period_label', 'cta_label', 'cta_url', 'starts_at', 'ends_at',
    'coupon_code', 'shape', 'tone', 'is_featured', 'is_active', 'sort', 'seo_title', 'seo_description',
])]
class Campaign extends Model
{
    /** @use HasFactory<CampaignFactory> */
    use Audited, HasFactory, HasSectionSlug, HasTranslations, SoftDeletes;

    /** @var array<int, string> */
    protected array $translatable = [
        'name', 'slug', 'lead', 'body', 'terms', 'period_label', 'cta_label', 'cta_url', 'seo_title', 'seo_description',
    ];

    /** Database defaults, mirrored so a new model reads them before it is refreshed. */
    protected $attributes = [
        'is_featured' => false,
        'is_active' => true,
        'sort' => 0,
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_featured' => 'boolean',
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /** @return BelongsTo<Coupon, $this> */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class, 'coupon_code', 'code');
    }

    protected function url(): Attribute
    {
        return Attribute::get(fn (): string => route('campaign', $this));
    }

    protected function isEnded(): Attribute
    {
        return Attribute::get(fn (): bool => $this->ends_at !== null && $this->ends_at->isPast());
    }

    /** Running now. @param  Builder<Campaign>  $query */
    public function scopeCurrent(Builder $query): void
    {
        $query->where('is_active', true)
            ->where(fn (Builder $query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->orderByDesc('is_featured')
            ->orderBy('sort');
    }

    /** @param  Builder<Campaign>  $query */
    public function scopeEnded(Builder $query): void
    {
        $query->whereNotNull('ends_at')->where('ends_at', '<=', now())->orderByDesc('ends_at');
    }
}
