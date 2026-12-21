<?php

namespace Tests\Feature\Admin\Catalog;

use App\Domain\Media\ImageVariants;
use App\Enums\UserRole;
use App\Events\StockReplenished;
use App\Filament\Pages\Stock;
use App\Jobs\GenerateImageVariants;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\StockAlert;
use Filament\Actions\Imports\Models\Import;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\TestCase;

class StockAndMediaTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_the_stock_page_counts_sold_out_low_and_waiting(): void
    {
        $product = Product::factory()->create();
        $out = ProductVariant::factory()->for($product)->create(['stock' => 0, 'low_stock_threshold' => null]);
        $low = ProductVariant::factory()->for($product)->create(['stock' => 3, 'low_stock_threshold' => null]);
        $plenty = ProductVariant::factory()->for($product)->create(['stock' => 40, 'low_stock_threshold' => null]);
        StockAlert::factory()->count(2)->create(['product_id' => $product->getKey(), 'product_variant_id' => $out->getKey(), 'notified_at' => null]);

        $this->actingAsAdmin(UserRole::Editor);

        $this->get(Stock::getUrl())->assertOk()->assertSee('1 tükendi · 1 eşik altında · 2 bekleyen stok bildirimi');

        Livewire::test(Stock::class)
            ->filterTable('state', 'out')
            ->assertCanSeeTableRecords([$out])
            ->assertCanNotSeeTableRecords([$low, $plenty])
            ->filterTable('state', 'low')
            ->assertCanSeeTableRecords([$low])
            ->assertCanNotSeeTableRecords([$out, $plenty]);

        $this->actingAsAdmin(UserRole::Support);
        $this->get(Stock::getUrl())->assertForbidden();

        $this->actingAsCustomer();
        $this->get(Stock::getUrl())->assertForbidden();
    }

    public function test_correcting_stock_from_zero_announces_the_replenishment_once(): void
    {
        Event::fake([StockReplenished::class]);
        $this->actingAsAdmin();
        $variant = ProductVariant::factory()->for(Product::factory())->create(['stock' => 0]);

        Livewire::test(Stock::class)
            ->callAction(TestAction::make('adjust')->table($variant), ['mode' => 'set', 'quantity' => 5])
            ->assertHasNoActionErrors();

        $this->assertSame(5, $variant->refresh()->stock);
        Event::assertDispatchedTimes(StockReplenished::class, 1);

        Livewire::test(Stock::class)
            ->callAction(TestAction::make('adjust')->table($variant), ['mode' => 'change', 'quantity' => 3])
            ->assertHasNoActionErrors();

        $this->assertSame(8, $variant->refresh()->stock);
        Event::assertDispatchedTimes(StockReplenished::class, 1);

        Livewire::test(Stock::class)
            ->callAction(TestAction::make('adjust')->table($variant), ['mode' => 'change', 'quantity' => -9])
            ->assertHasActionErrors(['quantity']);

        $this->assertSame(8, $variant->refresh()->stock);
    }

    public function test_the_observer_only_announces_a_way_back_from_zero(): void
    {
        Event::fake([StockReplenished::class]);
        $variant = ProductVariant::factory()->for(Product::factory())->create(['stock' => 3]);

        $variant->update(['stock' => 5]);
        Event::assertNotDispatched(StockReplenished::class);

        $variant->update(['stock' => 0]);
        $variant->update(['stock' => 2]);
        Event::assertDispatched(StockReplenished::class, fn (StockReplenished $event): bool => $event->variant->is($variant));
    }

    public function test_a_saved_product_image_queues_its_variants(): void
    {
        Queue::fake();
        Storage::fake(ImageVariants::DISK);
        Storage::disk(ImageVariants::DISK)->put('products/amber.jpg', 'jpeg');
        $image = ProductImage::factory()->for(Product::factory())->create(['path' => 'products/amber.jpg']);

        Queue::assertPushed(GenerateImageVariants::class, fn (GenerateImageVariants $job): bool => $job->path === 'products/amber.jpg');
        $this->assertNotNull($image);
    }

    public function test_the_job_writes_every_width_in_three_formats_and_the_original_size(): void
    {
        Storage::fake(ImageVariants::DISK);
        $canvas = imagecreatetruecolor(1600, 1200);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 180, 140, 90));
        ob_start();
        imagejpeg($canvas);
        Storage::disk(ImageVariants::DISK)->put('products/amber.jpg', (string) ob_get_clean());

        $image = ProductImage::withoutEvents(fn (): ProductImage => ProductImage::factory()->for(Product::factory())->create([
            'path' => 'products/amber.jpg',
            'width' => null,
            'height' => null,
        ]));

        (new GenerateImageVariants('products/amber.jpg', ['thumb-80', 'card'], $image))->handle(app(ImageVariants::class));

        foreach (ImageVariants::widthsFor(['thumb-80', 'card']) as $width) {
            foreach (['webp', 'jpg'] as $extension) {
                Storage::disk(ImageVariants::DISK)->assertExists(ImageVariants::variantPath('products/amber.jpg', $width, $extension));
            }
        }

        $small = getimagesizefromstring(Storage::disk(ImageVariants::DISK)->get(ImageVariants::variantPath('products/amber.jpg', 80, 'jpg')));

        $this->assertSame(80, $small[0]);
        $this->assertSame(1600, $image->refresh()->width);
        $this->assertSame(1200, $image->height);
    }

    public function test_a_stock_count_file_sets_the_stock_by_sku_and_skips_unknown_rows(): void
    {
        $this->actingAsAdmin(UserRole::Editor);
        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->for($product)->create(['sku' => 'MUM-AMBER-200', 'stock' => 5]);

        $file = UploadedFile::fake()->createWithContent('sayim.csv', "sku,stock\nmum-amber-200,42\nYOK-1,3\n");

        Livewire::test(Stock::class)
            ->callAction(TestAction::make('import')->table(), [
                'file' => $file,
                'columnMap' => ['sku' => 'sku', 'stock' => 'stock'],
            ])
            ->assertNotified();

        $this->assertSame(42, $variant->refresh()->stock);
        $this->assertSame('MUM-AMBER-200', $variant->sku);
        $this->assertSame(1, Import::query()->latest('id')->first()->getFailedRowsCount());
    }
}
