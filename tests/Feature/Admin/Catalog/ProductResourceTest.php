<?php

namespace Tests\Feature\Admin\Catalog;

use App\Enums\Availability;
use App\Enums\ProductStatus;
use App\Enums\ProductType;
use App\Enums\UserRole;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\ProductResource;
use App\Models\AdminDraft;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ScentNote;
use App\Models\SlugRedirect;
use App\Models\Subscription;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\TestCase;

class ProductResourceTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_admin_opens_every_product_page_by_its_slug(): void
    {
        $this->actingAsAdmin();
        $product = Product::factory()->withDefaultVariant()->create([
            'name' => ['tr' => 'Amber ve Sedir', 'en' => 'Amber and Cedar'],
            'slug' => ['tr' => 'amber-ve-sedir', 'en' => 'amber-and-cedar'],
        ]);

        $this->assertStringEndsWith('/admin/products/amber-ve-sedir/edit', ProductResource::getUrl('edit', ['record' => $product]));

        $this->get(ProductResource::getUrl('index'))->assertOk()->assertSee('Amber ve Sedir');
        $this->get(ProductResource::getUrl('create'))->assertOk();
        $this->get(ProductResource::getUrl('edit', ['record' => $product]))->assertOk()->assertSee('amber-ve-sedir');
        $this->get(ProductResource::getUrl('view', ['record' => $product]))->assertOk()->assertSee('Amber and Cedar');
        $this->get('/admin/products/amber-and-cedar/edit')->assertOk();
        $this->get('/admin/products/'.$product->getKey().'/edit')->assertOk();
        $this->get('/admin/products/yok-boyle-bir-urun/edit')->assertNotFound();
    }

    public function test_a_customer_is_forbidden_and_the_editor_may_not_delete(): void
    {
        $product = Product::factory()->withDefaultVariant()->create();

        $this->actingAsCustomer();
        $this->get(ProductResource::getUrl('index'))->assertForbidden();

        $this->actingAsAdmin(UserRole::Editor);
        $this->get(ProductResource::getUrl('index'))->assertOk();
        $this->get(ProductResource::getUrl('edit', ['record' => $product]))->assertOk();

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->assertActionHidden(DeleteAction::class);

        $this->actingAsAdmin(UserRole::Support);
        $this->get(ProductResource::getUrl('index'))->assertForbidden();
    }

    public function test_a_product_is_created_with_its_size_price_in_kurus_and_note_pyramid(): void
    {
        $this->actingAsAdmin();
        $category = Category::factory()->create();
        $bergamot = ScentNote::factory()->create();
        $amber = ScentNote::factory()->create();
        $cedar = ScentNote::factory()->create();

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'name' => ['tr' => 'Kış Ormanı', 'en' => 'Winter Forest'],
                'type' => ProductType::Candle->value,
                'category_id' => $category->getKey(),
                'status' => ProductStatus::Active->value,
                'availability' => Availability::Available->value,
                'variants' => [
                    ['sku' => 'kis-220', 'name' => ['tr' => '220 g', 'en' => '220 g'], 'price' => '1250,50', 'stock' => 12],
                ],
                'notes_top' => [['scent_note_id' => $bergamot->getKey()]],
                'notes_heart' => [['scent_note_id' => $amber->getKey()]],
                'notes_base' => [['scent_note_id' => $cedar->getKey()]],
                'details' => ['tr' => ['care' => '<ul><li> Fitili kısaltın. </li></ul>', 'notes' => [['tier' => 'top', 'value' => 'Bergamot']]]],
            ])
            ->assertSchemaStateSet(['slug.tr' => 'kis-ormani', 'slug.en' => 'winter-forest'])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect(ProductResource::getUrl('edit', ['record' => 'kis-ormani']));

        $product = Product::query()->where('slug->tr', 'kis-ormani')->firstOrFail();
        $variant = $product->variants()->firstOrFail();

        $this->assertSame('KIS-220', $variant->sku);
        $this->assertSame(125050, $variant->price);
        $this->assertNull($variant->compare_at_price);
        $this->assertTrue($variant->is_default);
        $this->assertSame(['Fitili kısaltın.'], $product->getTranslations('details')['tr']['care']);
        $this->assertSame('Üst Notalar', $product->getTranslations('details')['tr']['notes'][0]['label']);
        $this->assertDatabaseHas('slugs', ['locale' => 'tr', 'slug' => 'kis-ormani', 'sluggable_id' => $product->getKey()]);
        $this->assertSame(
            [[$bergamot->getKey(), 'top', 0], [$amber->getKey(), 'heart', 1], [$cedar->getKey(), 'base', 2]],
            $product->notes()->get()->map(fn (ScentNote $note): array => [$note->getKey(), $note->pivot->tier, (int) $note->pivot->sort])->all(),
        );
    }

    public function test_a_product_saved_untouched_is_the_row_it_was(): void
    {
        $this->actingAsAdmin();
        $product = Product::factory()->create(['rooms' => null, 'occasions' => null, 'video' => null]);
        $variant = ProductVariant::factory()->for($product)->create(['burn_time' => null, 'is_default' => true, 'sort' => 1]);
        $rows = fn (): array => [
            DB::table('products')->where('id', $product->getKey())->first(['rooms', 'occasions', 'video']),
            DB::table('product_variants')->where('id', $variant->getKey())->first(['name', 'burn_time', 'sort', 'price', 'stock']),
        ];
        $before = $rows();

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals($before, $rows());
    }

    public function test_the_form_reports_slug_price_and_note_mistakes_under_the_fields(): void
    {
        $this->actingAsAdmin();
        Product::factory()->withDefaultVariant()->create(['slug' => ['tr' => 'amber-ve-sedir']]);
        $note = ScentNote::factory()->create();

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'name' => ['tr' => 'Amber'],
                'slug' => ['tr' => 'amber-ve-sedir'],
                'type' => ProductType::Candle->value,
                'variants' => [['sku' => 'AMB-1', 'name' => ['tr' => '220 g'], 'price' => '1250']],
            ])
            ->call('create')
            ->assertHasFormErrors(['slug.tr']);

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'name' => ['tr' => 'Sepet'],
                'slug' => ['tr' => 'sepet'],
                'type' => ProductType::Candle->value,
                'variants' => [['sku' => 'SEP-1', 'name' => ['tr' => '220 g'], 'price' => '12,345']],
            ])
            ->call('create')
            ->assertHasFormErrors(['slug.tr', 'variants.0.price']);

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'name' => ['tr' => 'Çift Nota'],
                'type' => ProductType::Candle->value,
                'variants' => [['sku' => 'CFT-1', 'name' => ['tr' => '220 g'], 'price' => '900']],
                'notes_top' => [['scent_note_id' => $note->getKey()]],
                'notes_base' => [['scent_note_id' => $note->getKey()]],
            ])
            ->call('create')
            ->assertHasErrors(['data.notes_base']);

        $this->assertSame(1, Product::query()->count());
    }

    public function test_a_picture_is_added_to_an_existing_product(): void
    {
        $this->actingAsAdmin();
        Storage::fake('public');
        $product = Product::factory()->withDefaultVariant()->create(['slug' => ['tr' => 'resimli-urun']]);

        Livewire::test(EditProduct::class, ['record' => 'resimli-urun'])
            ->set('data.images', ['yeni' => ['path' => [], 'alt' => ['tr' => 'Şişe', 'en' => 'Bottle']]])
            ->set('data.images.yeni.path', [UploadedFile::fake()->image('a.jpg', 1200, 1500)])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(1, $product->images()->count());
        Storage::disk('public')->assertExists($product->images()->sole()->path);
    }

    public function test_an_unsaved_picture_does_not_come_back_broken_from_the_draft(): void
    {
        $this->actingAsAdmin();
        Storage::fake('public');
        $product = Product::factory()->withDefaultVariant()->create(['slug' => ['tr' => 'taslakli-urun']]);

        Livewire::test(EditProduct::class, ['record' => 'taslakli-urun'])
            ->set('data.images', ['yeni' => ['path' => [], 'alt' => ['tr' => 'Şişe', 'en' => 'Bottle']]])
            ->set('data.images.yeni.path', [UploadedFile::fake()->image('a.jpg', 1200, 1500)])
            ->call('saveDraft');

        $this->assertSame([], AdminDraft::query()->sole()->data['images']['yeni']['path']);

        Livewire::test(EditProduct::class, ['record' => 'taslakli-urun'])
            ->call('save')
            ->assertHasNoFormErrors();
    }

    public function test_a_changed_slug_keeps_the_old_one_as_a_redirect_and_moves_the_page(): void
    {
        $this->actingAsAdmin();
        $product = Product::factory()->withDefaultVariant()->create(['slug' => ['tr' => 'eski-ad', 'en' => 'old-name']]);

        Livewire::test(EditProduct::class, ['record' => 'eski-ad'])
            ->fillForm(['slug' => ['tr' => 'yeni-ad', 'en' => 'old-name']])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect(ProductResource::getUrl('edit', ['record' => 'yeni-ad']));

        $this->assertSame('yeni-ad', $product->fresh()->translate('slug', 'tr'));
        $this->assertTrue(SlugRedirect::query()->where('slug', 'eski-ad')->where('sluggable_id', $product->getKey())->exists());
        $this->get('/admin/products/eski-ad/edit')->assertOk();
    }

    public function test_a_subscribed_size_cannot_be_removed_and_its_product_cannot_be_deleted(): void
    {
        $this->actingAsAdmin();
        $product = Product::factory()->withDefaultVariant()->create(['slug' => ['tr' => 'dolum']]);
        $kept = ProductVariant::factory()->for($product)->create(['sort' => 1]);
        $subscribed = $product->variants()->where('is_default', true)->firstOrFail();
        Subscription::factory()->create(['product_variant_id' => $subscribed->getKey()]);

        Livewire::test(EditProduct::class, ['record' => 'dolum'])
            ->set('data.variants', ["record-{$kept->getKey()}" => [
                'sku' => $kept->sku,
                'name' => ['tr' => '220 g'],
                'price' => '1250',
            ]])
            ->call('save')
            ->assertHasErrors(['data.variants']);

        $this->assertDatabaseHas('product_variants', ['id' => $subscribed->getKey()]);

        Livewire::test(EditProduct::class, ['record' => 'dolum'])
            ->callAction(DeleteAction::class)
            ->assertNotified();

        $this->assertDatabaseHas('products', ['id' => $product->getKey()]);
    }

    public function test_bulk_actions_publish_and_archive(): void
    {
        $this->actingAsAdmin();
        $drafts = Product::factory()->withDefaultVariant()->draft()->count(2)->create(['published_at' => null]);

        Livewire::test(ListProducts::class)
            ->assertCanSeeTableRecords($drafts)
            ->selectTableRecords($drafts->modelKeys())
            ->callAction(TestAction::make('publish')->table()->bulk())
            ->assertNotified();

        foreach ($drafts as $product) {
            $product->refresh();
            $this->assertSame(ProductStatus::Active, $product->status);
            $this->assertNotNull($product->published_at);
        }

        Livewire::test(ListProducts::class)
            ->selectTableRecords($drafts->modelKeys())
            ->callAction(TestAction::make('archive')->table()->bulk());

        $this->assertSame(2, Product::query()->where('status', ProductStatus::Archived)->count());
    }

    public function test_the_table_finds_a_product_by_name_or_sku_and_filters_sold_out_sizes(): void
    {
        $this->actingAsAdmin();
        $amber = Product::factory()->withDefaultVariant(stock: 0)->create(['name' => ['tr' => 'Amber ve Sedir']]);
        $fig = Product::factory()->withDefaultVariant(stock: 30)->create(['name' => ['tr' => 'Yeşil İncir']]);

        Livewire::test(ListProducts::class)
            ->searchTable('yeşil')
            ->assertCanSeeTableRecords([$fig])
            ->assertCanNotSeeTableRecords([$amber]);

        Livewire::test(ListProducts::class)
            ->searchTable(strtolower($amber->variants()->first()->sku))
            ->assertCanSeeTableRecords([$amber])
            ->assertCanNotSeeTableRecords([$fig]);

        Livewire::test(ListProducts::class)
            ->filterTable('stock_state', 'out')
            ->assertCanSeeTableRecords([$amber])
            ->assertCanNotSeeTableRecords([$fig]);
    }
}
