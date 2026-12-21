<?php

namespace Tests\Feature\Admin\Catalog;

use App\Enums\UserRole;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Filament\Resources\Categories\Pages\ViewCategory;
use App\Filament\Resources\Pages\Pages\EditPage;
use App\Filament\Resources\Pages\Pages\ListPages;
use App\Filament\Resources\Pages\Pages\ViewPage;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ViewProduct;
use App\Models\Category;
use App\Models\OrderItem;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Slug;
use App\Models\Subscription;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\TestCase;

/**
 * Deleting a page, article, coupon, campaign, category, scent or author
 * moves it to the trash; the administrator restores or erases it.
 */
class TrashTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_a_deleted_page_waits_in_the_trash_and_comes_back(): void
    {
        $this->actingAsAdmin();
        $page = Page::factory()->create(['key' => 'terms']);

        Livewire::test(EditPage::class, ['record' => 'terms'])->callAction(DeleteAction::class);

        $this->assertSoftDeleted($page);
        $this->assertNull(Page::query()->where('key', 'terms')->first());

        Livewire::test(ListPages::class)
            ->assertCanNotSeeTableRecords([$page])
            ->filterTable('trashed', true)
            ->assertCanSeeTableRecords([$page]);

        Livewire::test(ViewPage::class, ['record' => 'terms'])->callAction(RestoreAction::class);

        $this->assertNotSoftDeleted($page);
        $this->assertNotNull(Page::query()->where('key', 'terms')->first());
    }

    public function test_a_trashed_record_cannot_be_edited_and_only_the_administrator_erases_it(): void
    {
        $this->actingAsAdmin(UserRole::Editor);
        $page = Page::factory()->create(['key' => 'terms']);
        $page->delete();

        $this->get(route('filament.admin.resources.pages.view', ['record' => 'terms']))->assertOk();
        $this->get(route('filament.admin.resources.pages.edit', ['record' => 'terms']))->assertForbidden();

        Livewire::test(ViewPage::class, ['record' => 'terms'])
            ->assertActionHidden(ForceDeleteAction::class)
            ->assertActionHidden(RestoreAction::class);

        $this->actingAsAdmin();

        Livewire::test(ViewPage::class, ['record' => 'terms'])->callAction(ForceDeleteAction::class);

        $this->assertModelMissing($page);
    }

    public function test_a_trashed_category_gives_its_address_back_and_cannot_return_over_another_one(): void
    {
        $this->actingAsAdmin();
        $category = Category::factory()->create(['slug' => ['tr' => 'mumlar', 'en' => 'candles']]);

        Livewire::test(EditCategory::class, ['record' => $category->getKey()])->callAction(DeleteAction::class);

        $this->assertSoftDeleted($category);
        $this->assertFalse(Slug::query()->where('slug', 'mumlar')->exists());

        $taker = Category::factory()->create(['slug' => ['tr' => 'mumlar', 'en' => 'wax-candles']]);

        Livewire::test(ListCategories::class)
            ->filterTable('trashed', true)
            ->callAction(TestAction::make(RestoreAction::class)->table($category));

        $this->assertSoftDeleted($category);

        $taker->update(['slug' => ['tr' => 'bambu', 'en' => 'bamboo']]);

        Livewire::test(ViewCategory::class, ['record' => $category->getKey()])->callAction(RestoreAction::class);

        $this->assertNotSoftDeleted($category);
        $this->assertTrue(Slug::query()->where('slug', 'mumlar')->exists());
    }

    public function test_a_deleted_product_keeps_its_orders_and_can_come_back(): void
    {
        $this->actingAsAdmin();
        $product = Product::factory()->create();
        $item = OrderItem::factory()->create(['product_id' => $product->id]);

        Livewire::test(EditProduct::class, ['record' => $product->slug])->callAction(DeleteAction::class);

        $this->assertSoftDeleted($product);
        $this->assertSame($product->id, $item->fresh()->product?->id);

        Livewire::test(ViewProduct::class, ['record' => $product->slug])->callAction(RestoreAction::class);

        $this->assertNotSoftDeleted($product);
    }

    public function test_a_product_with_a_subscribed_size_is_not_erased_for_good(): void
    {
        $this->actingAsAdmin();
        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
        Subscription::factory()->create(['product_variant_id' => $variant->id]);
        $product->delete();

        Livewire::test(ViewProduct::class, ['record' => $product->slug])->callAction(ForceDeleteAction::class);

        $this->assertSoftDeleted($product);
    }
}
