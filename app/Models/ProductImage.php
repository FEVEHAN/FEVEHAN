<?php

namespace App\Models;

use App\Domain\Media\ImageVariants;
use App\Models\Concerns\HasTranslations;
use Database\Factories\ProductImageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A product photo; path is an upload on the media disk (products/x.webp) or a
 * demo picture relative to public/ (assets/media/amber-ve-sedir-1.png).
 */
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
        return Attribute::get(fn (): string => $this->publicUrl());
    }

    /**
     * The photo's canonical address for readers outside the page: structured
     * data, Open Graph, the product feed, the sitemap and e-mails. With a
     * width it is that JPEG copy once written (e-mail programs and some
     * share cards cannot show WebP).
     */
    public function publicUrl(?int $jpegWidth = null): string
    {
        if (Str::startsWith($this->path, ['http://', 'https://'])) {
            return $this->path;
        }

        if (Str::startsWith($this->path, ['/', 'assets/'])) {
            return shop_url($this->path);
        }

        $disk = Storage::disk(ImageVariants::DISK);
        $copy = $jpegWidth === null ? null : ImageVariants::variantPath($this->path, $jpegWidth, 'jpg');
        $path = $copy !== null && $disk->exists($copy) ? $copy : $this->path;

        return shop_url((string) parse_url($disk->url($path), PHP_URL_PATH));
    }
}
