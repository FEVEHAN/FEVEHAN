<?php

namespace App\Models;

use App\Enums\ReviewStatus;
use App\Models\Concerns\HasTranslations;
use Database\Factories\ReviewFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * A product review (decision 0102): one per order and product, moderated,
 * rewarded with points and, for an order's first, a coupon. author_name
 * is what the page shows ("Zeynep K."); variant_name the size bought.
 */
#[Fillable([
    'user_id', 'order_id', 'product_id', 'product_variant_id', 'variant_name', 'rating', 'delivery_rating',
    'packaging_rating', 'title', 'body', 'photos', 'video', 'status', 'reject_reason', 'reply', 'replied_at', 'published_at',
    'rewarded_points', 'reward_coupon_id', 'author_name', 'is_verified', 'helpful_count', 'unhelpful_count', 'locale',
])]
class Review extends Model
{
    /** @use HasFactory<ReviewFactory> */
    use HasFactory, HasTranslations;

    /** @var array<int, string> */
    protected array $translatable = ['variant_name'];

    /** Database defaults, mirrored so a new model reads them before it is refreshed. */
    protected $attributes = [
        'status' => 'pending',
        'rewarded_points' => 0,
        'is_verified' => false,
        'helpful_count' => 0,
        'unhelpful_count' => 0,
        'locale' => 'tr',
    ];

    protected function casts(): array
    {
        return [
            'status' => ReviewStatus::class,
            'rating' => 'integer',
            'delivery_rating' => 'integer',
            'packaging_rating' => 'integer',
            'photos' => 'array',
            'replied_at' => 'datetime',
            'published_at' => 'datetime',
            'rewarded_points' => 'integer',
            'is_verified' => 'boolean',
            'helpful_count' => 'integer',
            'unhelpful_count' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /** @return BelongsTo<Coupon, $this> */
    public function rewardCoupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class, 'reward_coupon_id')->withTrashed();
    }

    protected function hasPhotos(): Attribute
    {
        return Attribute::get(fn (): bool => ! empty($this->photos));
    }

    /** @param  Builder<Review>  $query */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', ReviewStatus::Published)->whereNotNull('published_at');
    }

    /** @param  Builder<Review>  $query */
    public function scopePending(Builder $query): void
    {
        $query->where('status', ReviewStatus::Pending);
    }

    /**
     * What the review was written for, said beside it (Değerlendirme ve
     * Yorum Kuralları › 4; Reklam Yönetmeliği: a review that brought its
     * author a benefit is marked): the points, the coupon or both; null
     * when it earned nothing. Static so the list components can ask for a
     * review that is not a model.
     */
    public static function incentiveLabel(int $points, bool $coupon): ?string
    {
        return match (true) {
            $points > 0 && $coupon => __('Puan ve kupon karşılığı yazıldı'),
            $points > 0 => __('Puan karşılığı yazıldı'),
            $coupon => __('Kupon karşılığı yazıldı'),
            default => null,
        };
    }

    /** The customer's video for the page, or null: src, poster, captions (<x-lightbox :video>). @return array{src: string, poster: null, captions: null}|null */
    public function playableVideo(): ?array
    {
        return filled($this->video) ? ['src' => Storage::disk('public')->url($this->video), 'poster' => null, 'captions' => null] : null;
    }
}
