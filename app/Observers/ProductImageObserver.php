<?php

namespace App\Observers;

use App\Domain\Media\ImageVariants;
use App\Models\ProductImage;

/**
 * A product photo uploaded in the panel gets its responsive copies
 * (queued: App\Jobs\GenerateImageVariants); a replaced or deleted photo
 * takes its file and copies with it, unless another row still shows the
 * same file. Demo pictures kept in public/ are never touched.
 */
class ProductImageObserver
{
    public function __construct(private ImageVariants $variants) {}

    public function saved(ProductImage $image): void
    {
        $this->variants->track($image, 'path', ImageVariants::PRODUCT_PLACES);
    }

    public function deleted(ProductImage $image): void
    {
        $this->variants->forget($image, 'path');
    }
}
