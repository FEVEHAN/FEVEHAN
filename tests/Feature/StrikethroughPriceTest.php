<?php

namespace Tests\Feature;

use App\Models\PriceHistory;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The struck-through price is worked out from the price history, never
 * typed: the lowest price of the 10 days before the discount began
 * (styleguide › Katalog › Price; App\Domain\Catalog\StrikethroughPrice).
 */
class StrikethroughPriceTest extends TestCase
{
    use RefreshDatabase;

    private function variant(int $price): ProductVariant
    {
        $product = Product::factory()->create();

        return ProductVariant::factory()->for($product)->create(['price' => $price, 'compare_at_price' => null]);
    }

    public function test_a_new_size_records_its_first_price(): void
    {
        $variant = $this->variant(125000);

        $this->assertSame([125000], PriceHistory::query()->where('product_variant_id', $variant->id)->pluck('price')->all());
    }

    public function test_a_price_cut_strikes_through_the_lowest_price_of_the_last_ten_days(): void
    {
        $variant = $this->variant(125000);
        PriceHistory::query()->where('product_variant_id', $variant->id)->update(['recorded_at' => now()->subDays(12)]);
        PriceHistory::query()->create(['product_variant_id' => $variant->id, 'channel' => 'web', 'price' => 119000, 'recorded_at' => now()->subDays(5)]);

        $variant->update(['price' => 99000]);

        $this->assertSame(119000, $variant->fresh()->compare_at_price);
        $this->assertSame(99000, PriceHistory::query()->latest('id')->value('price'));
    }

    public function test_a_cheaper_price_inside_the_window_lowers_the_previous_price(): void
    {
        $variant = $this->variant(125000);
        PriceHistory::query()->create(['product_variant_id' => $variant->id, 'channel' => 'web', 'price' => 110000, 'recorded_at' => now()->subDays(4)]);

        $variant->update(['price' => 99000]);

        $this->assertSame(110000, $variant->fresh()->compare_at_price);
    }

    public function test_a_price_inside_the_window_from_another_channel_is_ignored(): void
    {
        $variant = $this->variant(125000);
        PriceHistory::query()->create(['product_variant_id' => $variant->id, 'channel' => 'store', 'price' => 80000, 'recorded_at' => now()->subDays(2)]);

        $variant->update(['price' => 99000]);

        $this->assertSame(125000, $variant->fresh()->compare_at_price);
    }

    public function test_a_further_change_keeps_the_previous_price_and_a_return_ends_the_discount(): void
    {
        $variant = $this->variant(125000);
        $variant->update(['price' => 99000]);

        $variant->update(['price' => 89000]);
        $this->assertSame(125000, $variant->fresh()->compare_at_price);

        $variant->update(['price' => 125000]);
        $this->assertNull($variant->fresh()->compare_at_price);
    }

    public function test_a_price_rise_without_a_discount_strikes_nothing(): void
    {
        $variant = $this->variant(125000);

        $variant->update(['price' => 130000]);

        $this->assertNull($variant->fresh()->compare_at_price);
    }

    public function test_a_save_that_sets_the_previous_price_itself_is_taken_as_it_is(): void
    {
        $variant = $this->variant(125000);

        $variant->update(['price' => 99000, 'compare_at_price' => 149000]);

        $this->assertSame(149000, $variant->fresh()->compare_at_price);
    }
}
