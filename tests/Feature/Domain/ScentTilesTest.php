<?php

namespace Tests\Feature\Domain;

use App\Domain\Product\ProductPage;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScentTilesTest extends TestCase
{
    use RefreshDatabase;

    public function test_six_scents_are_all_listed_and_more_end_with_a_count(): void
    {
        $category = Category::factory()->create();
        $products = Product::factory()->count(6)->create([
            'category_id' => $category->id, 'type' => 'candle', 'kind_name' => null, 'availability' => 'available', 'status' => 'active', 'published_at' => now()->subDay(),
        ]);

        $tiles = app(ProductPage::class)->scents($products->last());
        $this->assertCount(6, $tiles);
        $this->assertArrayNotHasKey('more', $tiles[5]);

        $eighth = Product::factory()->count(2)->create($products->first()->only(['category_id', 'kind_name']) + [
            'type' => 'candle', 'availability' => 'available', 'status' => 'active', 'published_at' => now()->subDay(),
        ])->last();

        $tiles = app(ProductPage::class)->scents($eighth);
        $this->assertCount(6, $tiles);
        $this->assertSame(3, $tiles[5]['more']);
        $this->assertContains(true, array_column(array_slice($tiles, 0, 5), 'current'));
    }
}
