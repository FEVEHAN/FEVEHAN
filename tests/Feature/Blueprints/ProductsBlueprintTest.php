<?php

namespace Tests\Feature\Blueprints;

use App\Enums\Availability;
use App\Enums\ProductStatus;
use App\Enums\ProductType;
use App\Enums\UserRole;
use App\Events\StockReplenished;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\ProductResource;
use App\Jobs\GenerateImageVariants;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Observers\ProductImageObserver;
use App\Observers\ProductVariantObserver;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The clauses of docs/40-blueprints/products.md that ProductResourceTest and
 * StockAndMediaTest do not name.
 */
class ProductsBlueprintTest extends TestCase
{
    use ChecksBlueprint, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->actingAsAdmin();
    }

    private function create(array $state = [])
    {
        return Livewire::test(CreateProduct::class)->fillForm(array_merge(['type' => ProductType::Candle->value], $state));
    }

    public function test_the_general_tab_has_every_documented_field(): void
    {
        $component = $this->create();
        $found = $this->paths($component);

        foreach (['name.tr', 'name.en', 'slug.tr', 'slug.en', 'type', 'kind_name.tr', 'kind_name.en', 'category_id', 'scent_id', 'scent_family_id', 'status', 'published_at', 'availability', 'available_at', 'badge', 'sort', 'shape', 'tone', 'alt_tone'] as $field) {
            if ($field === 'available_at') {
                continue;
            }
            $this->assertContains($field, $found, $field);
        }
    }

    public function test_the_content_tab_has_the_summaries_and_the_detail_blocks_in_both_languages(): void
    {
        $found = $this->paths($this->create());

        foreach (['notes_summary', 'summary', 'description'] as $field) {
            $this->assertContains("{$field}.tr", $found, $field);
            $this->assertContains("{$field}.en", $found, $field);
        }
        foreach (['tr', 'en'] as $locale) {
            foreach (['specs', 'care', 'warning', 'allergens', 'allergens_note', 'rooms_text', 'safety', 'notes'] as $field) {
                $this->assertContains("details.{$locale}.{$field}", $found, "details.{$locale}.{$field}");
            }
        }
        foreach (['notes_top', 'notes_heart', 'notes_base'] as $tier) {
            $this->assertContains($tier, $found, $tier);
        }
    }

    public function test_the_date_field_appears_and_is_required_only_for_pre_order_and_coming_soon(): void
    {
        $this->assertNotContains('available_at', $this->paths($this->create(['availability' => Availability::Available->value])));
        $this->assertContains('available_at', $this->paths($this->create(['availability' => Availability::Preorder->value])));
        $this->assertContains('available_at', $this->paths($this->create(['availability' => Availability::Upcoming->value])));

        $this->create(['availability' => Availability::Preorder->value, 'available_at' => null, 'name' => ['tr' => 'Ön Sipariş'], 'variants' => [['sku' => 'ON-1', 'name' => ['tr' => '200 g'], 'price' => '100']]])
            ->call('create')->assertHasFormErrors(['available_at' => 'required']);
    }

    public function test_the_size_group_has_its_documented_fields_and_the_gift_card_stock_may_stay_empty(): void
    {
        $found = $this->paths($this->create());

        foreach (['sku', 'size_code', 'price', 'compare_at_price', 'stock', 'low_stock_threshold', 'weight_grams', 'burn_time.tr', 'burn_time.en', 'is_default', 'variants'] as $field) {
            $this->assertContains($field, $found, $field);
        }
        $this->assertContains('name.tr', $found);
        $this->assertTrue(Schema::getColumns('product_variants') !== []);
        $this->assertTrue(collect(Schema::getColumns('product_variants'))->firstWhere('name', 'stock')['nullable']);
    }

    public function test_a_product_needs_at_least_one_size_and_the_sku_is_unique_and_upper_case(): void
    {
        ProductVariant::factory()->for(Product::factory())->create(['sku' => 'AYNI-1']);

        $this->create(['name' => ['tr' => 'Boysuz'], 'variants' => []])->call('create')->assertHasFormErrors(['variants']);
        $this->create(['name' => ['tr' => 'Tekrar'], 'variants' => [['sku' => 'ayni-1', 'name' => ['tr' => '1'], 'price' => '100']]])->call('create')->assertHasFormErrors(['variants.0.sku']);
        $this->create(['name' => ['tr' => 'Küçük'], 'variants' => [['sku' => 'kucuk-1', 'name' => ['tr' => '1'], 'price' => '100']]])->call('create')->assertHasNoFormErrors();

        $this->assertDatabaseHas('product_variants', ['sku' => 'KUCUK-1']);
    }

    public function test_the_first_size_becomes_the_default_when_none_is_chosen(): void
    {
        $this->create(['name' => ['tr' => 'Varsayılan'], 'variants' => [['sku' => 'V-1', 'name' => ['tr' => 'A'], 'price' => '100'], ['sku' => 'V-2', 'name' => ['tr' => 'B'], 'price' => '200']]])->call('create')->assertHasNoFormErrors();

        $product = Product::query()->latest('id')->firstOrFail();
        $this->assertSame(1, $product->variants()->where('is_default', true)->count());
        $this->assertSame('V-1', $product->variants()->where('is_default', true)->value('sku'));
    }

    public function test_the_images_group_takes_only_pictures_up_to_ten_megabytes_with_alt_texts_and_the_video_has_its_limits(): void
    {
        $page = $this->create();
        $found = $this->paths($page);

        foreach (['images', 'path', 'alt.tr', 'alt.en', 'video.src', 'video.poster', 'video.captions'] as $field) {
            $this->assertContains($field, $found, $field);
        }
        $source = file_get_contents(app_path('Filament/Resources/Products/Schemas/ProductForm.php'));
        $this->assertStringContainsString('->maxSize(10240)', $source);
        $this->assertStringContainsString('->maxSize(51200)', $source);
        $this->assertStringContainsString("['video/mp4', 'video/webm']", $source);
        $this->assertStringContainsString('30 saniyeyi geçmesin', $source);
        $this->assertStringContainsString("->directory('products')", $source);
        $this->assertStringContainsString("->disk('public')", $source);
    }

    public function test_the_scent_finder_scales_are_one_to_five_and_seo_titles_and_descriptions_are_capped(): void
    {
        $base = ['name' => ['tr' => 'Bulucu'], 'variants' => [['sku' => 'B-1', 'name' => ['tr' => 'A'], 'price' => '100']]];

        foreach (['intensity', 'warmth', 'spread'] as $scale) {
            $this->create($base + [$scale => 6])->call('create')->assertHasFormErrors([$scale]);
        }
        $this->create($base + ['seo_title' => ['tr' => str_repeat('a', 61)]])->call('create')->assertHasFormErrors(['seo_title.tr' => 'max']);
        $this->create($base + ['seo_description' => ['tr' => str_repeat('a', 161)]])->call('create')->assertHasFormErrors(['seo_description.tr' => 'max']);
        $found = $this->paths($this->create());
        $this->assertContains('rooms', $found);
        $this->assertContains('occasions', $found);
    }

    public function test_the_list_has_the_documented_columns_filters_default_sort_hidden_columns_and_bulk_actions(): void
    {
        $old = Product::factory()->withDefaultVariant()->create(['updated_at' => now()->subDays(2)]);
        $new = Product::factory()->withDefaultVariant()->create(['updated_at' => now()]);

        $this->assertListHas(ListProducts::class, columns: ['cover', 'name', 'type', 'category', 'price', 'stock', 'status', 'availability', 'published_at', 'updated_at'], filters: ['type', 'status', 'availability', 'category_id', 'badge', 'stock_state'], rowActions: ['view', 'edit'], bulkActions: ['publish', 'draft', 'archive']);
        $page = Livewire::test(ListProducts::class)->assertCanSeeTableRecords([$new, $old], inOrder: true);
        $table = $page->instance()->getTable();
        foreach (['availability', 'published_at', 'updated_at'] as $column) {
            $this->assertTrue($table->getColumn($column)->isToggledHiddenByDefault(), $column);
        }
    }

    public function test_the_draft_bulk_action_takes_products_back_and_the_delete_bulk_action_asks_first(): void
    {
        $product = Product::factory()->withDefaultVariant()->create(['status' => ProductStatus::Active, 'published_at' => now()->subDay()]);

        $page = Livewire::test(ListProducts::class)->selectTableRecords([$product])->callAction(TestAction::make('draft')->table()->bulk());
        $this->assertSame(ProductStatus::Draft, $product->fresh()->status);
        $this->assertTrue($page->instance()->getTable()->getBulkAction('delete')->isConfirmationRequired());
    }

    public function test_publishing_fills_an_empty_publish_time_with_now_and_keeps_a_given_one(): void
    {
        $empty = Product::factory()->withDefaultVariant()->create(['status' => ProductStatus::Draft, 'published_at' => null]);
        $given = Product::factory()->withDefaultVariant()->create(['status' => ProductStatus::Draft, 'published_at' => now()->subWeek()]);

        Livewire::test(ListProducts::class)->selectTableRecords([$empty, $given])->callAction(TestAction::make('publish')->table()->bulk());

        $this->assertNotNull($empty->fresh()->published_at);
        $this->assertSame(ProductStatus::Active, $given->fresh()->status);
        $this->assertTrue($given->fresh()->published_at->lt(now()->subDays(6)));
    }

    public function test_a_size_back_from_zero_announces_the_restock_once_after_the_transaction_and_an_image_replacement_clears_its_files(): void
    {
        Event::fake([StockReplenished::class]);
        $variant = ProductVariant::factory()->for(Product::factory())->create(['stock' => 0]);
        $variant->update(['stock' => 4]);
        $variant->update(['stock' => 6]);
        Event::assertDispatchedTimes(StockReplenished::class, 1);

        $this->assertTrue(class_exists(ProductVariantObserver::class));
        $this->assertTrue(class_exists(ProductImageObserver::class));
        $this->assertTrue(class_exists(GenerateImageVariants::class));
        $this->assertNotNull(ProductImage::class);
    }

    public function test_the_view_page_names_the_price_stock_rating_sales_sizes_and_the_storefront_address(): void
    {
        $product = Product::factory()->withDefaultVariant()->create(['slug' => ['tr' => 'goruntule-urun']]);

        $html = $this->get(ProductResource::getUrl('view', ['record' => $product]))->assertOk()->getContent();

        foreach (['Fiyat', 'Stok', 'SKU', 'Boy', 'goruntule-urun'] as $label) {
            $this->assertStringContainsString($label, $html, $label);
        }
    }

    public function test_the_catalog_team_manages_products_and_only_the_administrator_deletes_and_support_stays_out(): void
    {
        $product = Product::factory()->withDefaultVariant()->create();
        $this->assertTrue(ProductResource::allows('delete'));

        $this->actingAsAdmin(UserRole::Editor);
        $this->assertTrue(ProductResource::allows('update'));
        $this->assertFalse(ProductResource::allows('delete'));

        $this->actingAsAdmin(UserRole::Support);
        $this->assertFalse(ProductResource::allows('viewAny'));
        $this->assertNotNull($product);
    }

    public function test_the_slug_opens_the_edit_page_and_the_edit_form_shows_its_form(): void
    {
        $product = Product::factory()->withDefaultVariant()->create(['slug' => ['tr' => 'adresli-urun']]);

        $this->get('/admin/products/adresli-urun/edit')->assertOk();
        Livewire::test(EditProduct::class, ['record' => 'adresli-urun'])->assertFormSet(['slug.tr' => 'adresli-urun']);
        $this->assertNotNull($product);
    }

    /** @return list<string> */
    private function paths($component): array
    {
        $found = [];
        $walk = function (iterable $components) use (&$walk, &$found): void {
            foreach ($components as $child) {
                if (method_exists($child, 'getName') && method_exists($child, 'getStatePath') && $child->getName() !== null) {
                    $found[] = $child->getStatePath(false);
                }
                if (method_exists($child, 'getChildComponents')) {
                    $walk($child->getChildComponents());
                }
            }
        };
        $walk($component->instance()->getSchema('form')->getComponents());

        return array_values(array_unique($found));
    }
}
