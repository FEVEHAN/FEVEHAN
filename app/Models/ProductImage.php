<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Database\Factories\ProductImageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A product photo; path is relative to public/ (assets/media/amber-ve-sedir-1.png). */
#[Fillable(['product_id', 'path', 'alt', 'width', 'height', 'sort'])]
class ProductImage extends Model
{
    /** @use HasFactory<ProductImageFactory> */
    use HasFactory, HasTranslations;

    /** @var array<int, string> */
    protected array $translatable = ['alt'];

    protected function casts(): array
    {
        return [
            'width' => 'integer',
            'height' => 'integer',
            'sort' => 'integer',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    protected function url(): Attribute
    {
        return Attribute::get(fn (): string => str_starts_with($this->path, 'http') ? $this->path : asset($this->path));
    }
}
