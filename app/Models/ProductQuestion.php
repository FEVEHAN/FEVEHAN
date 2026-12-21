<?php

namespace App\Models;

use App\Enums\ReviewStatus;
use Database\Factories\ProductQuestionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A shopper's question on a product page and the shop's answer (pages_shop › QA). */
#[Fillable([
    'product_id', 'user_id', 'author_name', 'email', 'locale', 'question', 'answer', 'status', 'helpful_count',
    'answered_at',
])]
class ProductQuestion extends Model
{
    /** @use HasFactory<ProductQuestionFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => ReviewStatus::class,
            'helpful_count' => 'integer',
            'answered_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Answered and approved, newest answer first. @param  Builder<ProductQuestion>  $query */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', ReviewStatus::Published)->whereNotNull('answer')->latest('answered_at');
    }
}
