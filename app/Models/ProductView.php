<?php

namespace App\Models;

use Database\Factories\ProductViewFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A product page seen: "recently viewed" and the browse-abandonment e-mail. */
#[Fillable(['user_id', 'session_id', 'product_id', 'viewed_at'])]
#[Table(timestamps: false)]
class ProductView extends Model
{
    /** @use HasFactory<ProductViewFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'viewed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @param  Builder<ProductView>  $query */
    public function scopeRecent(Builder $query, int $days = 30): void
    {
        $query->where('viewed_at', '>=', now()->subDays($days))->latest('viewed_at');
    }
}
