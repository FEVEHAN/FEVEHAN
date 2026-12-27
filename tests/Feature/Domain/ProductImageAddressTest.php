<?php

namespace Tests\Feature\Domain;

use App\Models\ProductImage;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The address of a product photo that search engines, share cards, the
 * product feed and e-mails open (ProductImage::publicUrl()).
 */
class ProductImageAddressTest extends TestCase
{
    public function test_an_uploaded_photo_is_addressed_on_the_media_disk(): void
    {
        Storage::fake('public');
        $image = new ProductImage(['path' => 'products/amber-1.webp']);

        $this->assertSame(shop_url('storage/products/amber-1.webp'), $image->publicUrl());
        $this->assertSame($image->publicUrl(), $image->url);
    }

    public function test_the_jpeg_copy_is_used_only_once_it_is_written(): void
    {
        Storage::fake('public');
        $image = new ProductImage(['path' => 'products/amber-1.webp']);

        $this->assertSame(shop_url('storage/products/amber-1.webp'), $image->publicUrl(1200));

        Storage::disk('public')->put('products/amber-1-1200.jpg', 'jpeg');

        $this->assertSame(shop_url('storage/products/amber-1-1200.jpg'), $image->publicUrl(1200));
    }

    public function test_a_demo_picture_and_a_full_address_keep_their_place(): void
    {
        $this->assertSame(shop_url('assets/media/amber-ve-sedir-1.png'), (new ProductImage(['path' => 'assets/media/amber-ve-sedir-1.png']))->publicUrl());
        $this->assertSame('https://cdn.example.com/a.jpg', (new ProductImage(['path' => 'https://cdn.example.com/a.jpg']))->publicUrl(1200));
    }
}
