<?php

namespace Tests\Feature\Admin\Catalog;

use App\Domain\Product\SafetySheets;
use App\Filament\Resources\Pages\Pages\EditPage;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductVariant;
use Database\Seeders\ContentSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\TestCase;

/**
 * Safety data sheets (decision 0175): the PDF the maker gives is uploaded,
 * replaced and removed in the panel, on the product and on the Ürün
 * Güvenliği page; the shop offers a sheet only while its file is there.
 */
class SafetySheetsTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake(SafetySheets::DISK);
        $this->actingAsAdmin();
    }

    public function test_a_products_sheet_is_uploaded_on_its_edit_page_and_the_shop_serves_it(): void
    {
        $this->seed([SettingsSeeder::class, ContentSeeder::class]);
        $product = Product::factory()->reedDiffuser()->create(['slug' => ['tr' => 'amber-oda-kokusu']]);
        ProductVariant::factory()->for($product)->asDefault()->create(['sku' => 'ODA-AMBER']);

        $this->get('/urun-guvenligi/?gbf=oda-amber')->assertNotFound();

        Livewire::test(EditProduct::class, ['record' => 'amber-oda-kokusu'])
            ->callAction('safetySheets', ['files' => ['s0' => $this->pdf()]])
            ->assertHasNoActionErrors()
            ->assertNotified('Güvenlik bilgi formu kaydedildi.');

        Storage::disk(SafetySheets::DISK)->assertExists('legal/gbf/oda-amber.pdf');
        $this->assertSame('oda-amber', SafetySheets::nameFor($product->refresh()));
        $this->get('/urun-guvenligi/?gbf=oda-amber')->assertOk()->assertDownload('gbf-oda-amber.pdf');
    }

    public function test_the_stored_sheet_is_removed_with_the_switch(): void
    {
        $product = Product::factory()->reedDiffuser()->create(['slug' => ['tr' => 'amber-oda-kokusu']]);
        ProductVariant::factory()->for($product)->asDefault()->create(['sku' => 'ODA-AMBER']);
        Storage::disk(SafetySheets::DISK)->put('legal/gbf/oda-amber.pdf', '%PDF-1.7');

        Livewire::test(EditProduct::class, ['record' => 'amber-oda-kokusu'])
            ->callAction('safetySheets', ['remove' => ['s0' => true]])
            ->assertHasNoActionErrors()
            ->assertNotified('Güvenlik bilgi formu kaldırıldı.');

        Storage::disk(SafetySheets::DISK)->assertMissing('legal/gbf/oda-amber.pdf');
    }

    public function test_only_a_pdf_is_taken(): void
    {
        $product = Product::factory()->reedDiffuser()->create(['slug' => ['tr' => 'amber-oda-kokusu']]);
        ProductVariant::factory()->for($product)->asDefault()->create(['sku' => 'ODA-AMBER']);

        Livewire::test(EditProduct::class, ['record' => 'amber-oda-kokusu'])
            ->callAction('safetySheets', ['files' => ['s0' => UploadedFile::fake()->createWithContent('gbf.txt', 'Düz metin, form değil.')]])
            ->assertHasActionErrors(['files.s0']);

        Storage::disk(SafetySheets::DISK)->assertMissing('legal/gbf/oda-amber.pdf');
    }

    public function test_the_safety_page_takes_a_sheet_for_each_link_in_its_text(): void
    {
        $this->seed([SettingsSeeder::class, ContentSeeder::class]);
        $page = Page::query()->where('key', 'product-safety')->sole();
        $sheets = SafetySheets::inPage($page);

        $this->assertSame(['oda-kokusu', 'mum', 'tutsu'], array_keys($sheets));
        $this->assertSame('Kokulu Mumlar', $sheets['mum']);

        Livewire::test(EditPage::class, ['record' => 'product-safety'])
            ->callAction('safetySheets', ['files' => ['s1' => $this->pdf()]])
            ->assertHasNoActionErrors()
            ->assertNotified('Güvenlik bilgi formu kaydedildi.');

        Storage::disk(SafetySheets::DISK)->assertExists('legal/gbf/mum.pdf');
        Storage::disk(SafetySheets::DISK)->assertMissing('legal/gbf/oda-kokusu.pdf');

        $this->get('/urun-guvenligi/')
            ->assertSee('?gbf=mum"', false)
            ->assertDontSee('?gbf=oda-kokusu', false)
            ->assertSee('Hazırlanıyor');
    }

    public function test_a_record_without_a_sheet_to_name_shows_no_button(): void
    {
        $this->seed([SettingsSeeder::class, ContentSeeder::class]);
        $card = Product::factory()->giftCard()->create(['slug' => ['tr' => 'hediye-karti']]);
        ProductVariant::factory()->for($card)->asDefault()->create(['sku' => 'HK-DIJITAL']);

        Livewire::test(EditProduct::class, ['record' => 'hediye-karti'])->assertActionHidden('safetySheets');
        Livewire::test(EditPage::class, ['record' => 'terms'])->assertActionHidden('safetySheets');
        Livewire::test(EditPage::class, ['record' => 'product-safety'])->assertActionVisible('safetySheets');
    }

    public function test_a_size_whose_code_changes_takes_its_sheet_along(): void
    {
        $variant = ProductVariant::factory()->for(Product::factory()->reedDiffuser())->asDefault()->create(['sku' => 'ODA-AMBER']);
        Storage::disk(SafetySheets::DISK)->put('legal/gbf/oda-amber.pdf', '%PDF-1.7');

        $variant->update(['sku' => 'ODA-AMBER-200']);

        Storage::disk(SafetySheets::DISK)->assertMissing('legal/gbf/oda-amber.pdf');
        Storage::disk(SafetySheets::DISK)->assertExists('legal/gbf/oda-amber-200.pdf');
    }

    public function test_a_name_is_a_product_code_or_a_word_and_nothing_that_leaves_the_folder(): void
    {
        $this->assertTrue(SafetySheets::valid('oda-amber'));
        $this->assertSame('oda_amber.200', SafetySheets::nameOf(' ODA_AMBER.200 '));
        $this->assertNull(SafetySheets::nameOf('ODA--AMBER'));
        $this->assertFalse(SafetySheets::valid('../../.env'));
        $this->assertFalse(SafetySheets::valid('a/b'));
        $this->assertFalse(SafetySheets::exists(null));
    }

    /** Storefront addresses end with a slash; the test client would trim it and meet the 301. */
    protected function prepareUrlForRequest($uri): string
    {
        $url = parent::prepareUrlForRequest($uri);

        return str_ends_with((string) $uri, '/') ? $url.'/' : $url;
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('gbf.pdf', "%PDF-1.7\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n");
    }
}
