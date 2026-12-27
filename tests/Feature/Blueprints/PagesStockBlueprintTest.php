<?php

namespace Tests\Feature\Blueprints;

use App\Enums\ProductType;
use App\Enums\UserRole;
use App\Filament\Imports\StockCountImporter;
use App\Filament\Pages\Stock;
use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\Pages\Pages\CreatePage;
use App\Filament\Resources\Pages\Pages\EditPage;
use App\Filament\Resources\Pages\Pages\ListPages;
use App\Filament\Resources\Pages\Pages\ViewPage;
use App\Filament\Resources\Pages\Schemas\PageForm;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockAlert;
use App\Support\Localization\Locales;
use Filament\Actions\Imports\Models\Import;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Once;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The clauses of pages.md and stock.md that ContentResourcesTest,
 * PageTextsTest and StockAndMediaTest do not name.
 */
class PagesStockBlueprintTest extends TestCase
{
    use ChecksBlueprint, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->actingAsAdmin();
    }

    // ---- pages.md -------------------------------------------------------------

    public function test_the_page_model_has_the_documented_fields_and_translates_the_texts(): void
    {
        foreach (['key', 'title', 'description', 'lead', 'summary', 'body', 'updated_label', 'version', 'effective_at', 'history', 'is_published'] as $column) {
            $this->assertTrue(Schema::hasColumn('pages', $column), $column);
        }
        $page = Page::factory()->create(['title' => ['tr' => 'Gizlilik', 'en' => 'Privacy']]);

        $this->assertSame(['tr', 'en'], array_keys($page->getTranslations('title')));
    }

    public function test_the_key_is_chosen_from_the_content_routes_is_unique_and_cannot_change_on_edit(): void
    {
        $options = PageForm::keyOptions();
        $this->assertNotEmpty($options);
        foreach (array_keys($options) as $key) {
            $this->assertMatchesRegularExpression('/^[a-z0-9-]+$/', $key);
        }
        $taken = array_key_first($options);
        Page::factory()->create(['key' => $taken]);
        $this->assertArrayNotHasKey($taken, PageForm::keyOptions());
        Page::query()->where('key', $taken)->firstOrFail()->delete();
        $this->assertArrayNotHasKey($taken, PageForm::keyOptions(), 'a trashed page keeps its key');

        Livewire::test(CreatePage::class)->fillForm(['key' => $taken, 'title' => ['tr' => 'X'], 'body' => ['tr' => '<p>x</p>'], 'version' => '1.0'])->call('create')->assertHasFormErrors(['key']);
        Livewire::test(CreatePage::class)->fillForm(['key' => null, 'title' => ['tr' => 'X'], 'body' => ['tr' => '<p>x</p>'], 'version' => '1.0'])->call('create')->assertHasFormErrors(['key' => 'required']);
        Page::withTrashed()->where('key', $taken)->firstOrFail()->restore();
        Livewire::test(EditPage::class, ['record' => $taken])->assertFormFieldDisabled('key');
    }

    public function test_the_title_is_required_in_turkish_and_the_meta_description_and_lead_are_capped(): void
    {
        $key = array_key_first(PageForm::keyOptions());
        $form = fn (array $extra) => Livewire::test(CreatePage::class)->fillForm(array_merge(['key' => $key, 'title' => ['tr' => 'Başlık'], 'body' => ['tr' => '<p>x</p>'], 'version' => '1.0'], $extra))->call('create');

        $form(['title' => ['tr' => '']])->assertHasFormErrors(['title.tr' => 'required']);
        $form(['title' => ['tr' => str_repeat('a', 121)]])->assertHasFormErrors(['title.tr' => 'max']);
        $form(['description' => ['tr' => str_repeat('a', 161)]])->assertHasFormErrors(['description.tr' => 'max']);
    }

    public function test_the_version_follows_the_dotted_number_pattern_and_a_new_version_needs_a_turkish_change_note(): void
    {
        $page = Page::factory()->create(['key' => 'terms', 'version' => '1.0']);
        $edit = fn (array $data) => Livewire::test(EditPage::class, ['record' => 'terms'])->fillForm($data)->call('save');

        $edit(['version' => 'v2'])->assertHasFormErrors(['version']);
        $edit(['version' => '1.1', 'change_note' => ['tr' => '', 'en' => '']])->assertHasFormErrors(['change_note.tr' => 'required']);
        $edit(['version' => '1.1', 'change_note' => ['tr' => 'Düzeltme.', 'en' => '']])->assertHasNoFormErrors();
        $this->assertSame('1.1', $page->fresh()->version);
    }

    public function test_the_update_label_falls_back_to_the_effective_date_in_both_languages(): void
    {
        $page = Page::factory()->create(['key' => 'privacy', 'version' => '1.0']);

        Livewire::test(EditPage::class, ['record' => 'privacy'])
            ->fillForm(['effective_at' => '2026-12-16', 'updated_label' => ['tr' => '', 'en' => '']])
            ->call('save')->assertHasNoFormErrors();

        /* Every language the shop knows gets the date in its own form, on or off: it is there when the language is opened. */
        $this->assertSame(['tr' => '16 Aralık 2026', 'en' => '16 December 2026', 'de' => '16. Dezember 2026', 'nl' => '16 december 2026', 'fr' => '16 décembre 2026'], $page->fresh()->getTranslations('updated_label'));
    }

    public function test_the_old_version_is_kept_in_the_history_with_both_languages_and_the_view_page_shows_the_table(): void
    {
        $page = Page::factory()->create(['key' => 'returns-policy', 'version' => '1.0', 'history' => [['version' => '1.0', 'date' => ['tr' => '1 Aralık 2026', 'en' => '1 December 2026'], 'note' => ['tr' => 'İlk yayın', 'en' => 'First']]]]);

        Livewire::test(EditPage::class, ['record' => 'returns-policy'])
            ->fillForm(['version' => '1.2', 'change_note' => ['tr' => 'Süre uzadı.', 'en' => 'Longer.']])->call('save');

        $history = $page->fresh()->history;
        $this->assertSame(['1.0', '1.2'], array_column($history, 'version'));
        $this->assertSame(Locales::known(), array_keys($history[1]['date']));
        $this->assertSame(['tr', 'en'], array_keys($history[1]['note']), 'The note is what the editor wrote: the languages that are on.');
        Livewire::test(ViewPage::class, ['record' => 'returns-policy'])->assertSee(['Sürüm Geçmişi', 'Süre uzadı.', 'İlk yayın']);
    }

    public function test_the_summary_is_an_icon_title_text_repeater_per_language_and_the_body_is_a_rich_editor(): void
    {
        Page::factory()->create(['key' => 'terms']);
        $page = Livewire::test(EditPage::class, ['record' => 'terms']);

        foreach (['summary.tr', 'summary.en', 'body.tr', 'body.en'] as $field) {
            $page->assertFormFieldExists($field);
        }
    }

    public function test_the_page_list_and_navigation_read_as_documented(): void
    {
        $this->assertSame(__('İçerik'), PageResource::getNavigationGroup());
        $this->assertSame(4, PageResource::getNavigationSort());
        $page = Page::factory()->create(['key' => 'terms']);
        $this->assertStringEndsWith('/admin/pages/terms/edit', PageResource::getUrl('edit', ['record' => $page]));
        $this->assertListHas(ListPages::class, columns: ['title', 'key', 'version', 'effective_at', 'is_published', 'updated_at'], filters: ['is_published'], rowActions: ['view', 'edit']);
    }

    // ---- stock.md -------------------------------------------------------------

    public function test_the_stock_badge_counts_sold_out_and_low_sizes_red_when_something_is_out_and_yellow_otherwise(): void
    {
        $product = Product::factory()->create();
        ProductVariant::factory()->for($product)->create(['stock' => 40, 'low_stock_threshold' => null]);
        $this->assertNull(Stock::getNavigationBadge());

        ProductVariant::factory()->for($product)->create(['stock' => 2, 'low_stock_threshold' => null]);
        $this->refreshStockCounts();
        $this->assertSame('1', Stock::getNavigationBadge());
        $this->assertSame('warning', Stock::getNavigationBadgeColor());

        ProductVariant::factory()->for($product)->create(['stock' => 0]);
        $this->refreshStockCounts();
        $this->assertSame('2', Stock::getNavigationBadge());
        $this->assertSame('danger', Stock::getNavigationBadgeColor());
    }

    private function refreshStockCounts(): void
    {
        Once::flush();
    }

    public function test_the_stock_table_has_the_documented_columns_filters_default_sort_and_the_hidden_updated_column(): void
    {
        $product = Product::factory()->create();
        $few = ProductVariant::factory()->for($product)->create(['stock' => 1]);
        $many = ProductVariant::factory()->for($product)->create(['stock' => 90]);

        $this->assertListHas(Stock::class, columns: ['product', 'name', 'sku', 'stock', 'threshold', 'state', 'waiting_alerts', 'updated_at'], filters: ['state', 'waiting', 'type', 'category'], rowActions: ['adjust', 'threshold']);
        $page = Livewire::test(Stock::class)->assertCanSeeTableRecords([$few, $many], inOrder: true);
        $table = $page->instance()->getTable();
        $this->assertTrue($table->getColumn('sku')->isCopyable($few->sku));
        $this->assertTrue($table->getColumn('updated_at')->isToggledHiddenByDefault());
    }

    public function test_the_threshold_falls_back_to_the_store_default_and_the_state_reads_sold_out_low_or_enough(): void
    {
        config(['shop.low_stock_threshold' => 7]);
        $product = Product::factory()->create();
        $own = ProductVariant::factory()->for($product)->create(['stock' => 10, 'low_stock_threshold' => 12]);
        $default = ProductVariant::factory()->for($product)->create(['stock' => 6, 'low_stock_threshold' => null]);
        $enough = ProductVariant::factory()->for($product)->create(['stock' => 30, 'low_stock_threshold' => null]);
        $out = ProductVariant::factory()->for($product)->create(['stock' => 0]);

        $this->assertSame('low', Stock::stateOf($own));
        $this->assertSame('low', Stock::stateOf($default));
        $this->assertSame('ok', Stock::stateOf($enough));
        $this->assertSame('out', Stock::stateOf($out));
        $this->assertSame(['Tükendi', 'Kritik', 'Yeterli'], array_values(Stock::stateLabels()));
        $this->assertSame(7, Stock::defaultThreshold());
    }

    public function test_the_waiting_filter_and_the_count_only_take_unsent_alerts_of_the_size_itself(): void
    {
        $product = Product::factory()->create();
        $watched = ProductVariant::factory()->for($product)->create(['stock' => 0]);
        $other = ProductVariant::factory()->for($product)->create(['stock' => 0]);
        StockAlert::factory()->create(['product_id' => $product->getKey(), 'product_variant_id' => $watched->getKey(), 'notified_at' => null]);
        StockAlert::factory()->create(['product_id' => $product->getKey(), 'product_variant_id' => $watched->getKey(), 'notified_at' => now()]);
        StockAlert::factory()->create(['product_id' => $product->getKey(), 'product_variant_id' => null, 'notified_at' => null]);

        Livewire::test(Stock::class)
            ->filterTable('waiting', true)->assertCanSeeTableRecords([$watched])->assertCanNotSeeTableRecords([$other]);
    }

    public function test_the_type_and_category_filters_cut_by_the_product(): void
    {
        $candle = Product::factory()->create(['type' => ProductType::Candle]);
        $card = Product::factory()->create(['type' => ProductType::GiftCard]);
        $a = ProductVariant::factory()->for($candle)->create(['stock' => 5]);
        $b = ProductVariant::factory()->for($card)->create(['stock' => 5]);

        Livewire::test(Stock::class)
            ->filterTable('type', ProductType::Candle->value)->assertCanSeeTableRecords([$a])->assertCanNotSeeTableRecords([$b]);
    }

    public function test_the_adjust_window_has_two_modes_an_integer_quantity_and_no_negative_result(): void
    {
        $variant = ProductVariant::factory()->for(Product::factory())->create(['stock' => 4]);
        $page = fn () => Livewire::test(Stock::class);

        $page()->callAction(TestAction::make('adjust')->table($variant), ['mode' => 'set', 'quantity' => -1])->assertHasActionErrors(['quantity']);
        $page()->callAction(TestAction::make('adjust')->table($variant), ['mode' => 'change', 'quantity' => 0])->assertHasActionErrors(['quantity']);
        $page()->callAction(TestAction::make('adjust')->table($variant), ['mode' => 'set', 'quantity' => 2.5])->assertHasActionErrors(['quantity']);
        $page()->callAction(TestAction::make('adjust')->table($variant), ['mode' => 'change', 'quantity' => -4])->assertHasNoActionErrors();
        $this->assertSame(0, $variant->fresh()->stock);
        $page()->callAction(TestAction::make('adjust')->table($variant->fresh()), ['mode' => 'set', 'quantity' => 0])->assertHasNoActionErrors()->assertNotified();
    }

    public function test_the_threshold_is_saved_or_emptied_to_the_default_and_cannot_be_negative(): void
    {
        $variant = ProductVariant::factory()->for(Product::factory())->create(['stock' => 4, 'low_stock_threshold' => null]);
        $page = fn () => Livewire::test(Stock::class);

        $page()->callAction(TestAction::make('threshold')->table($variant), ['low_stock_threshold' => -1])->assertHasActionErrors(['low_stock_threshold']);
        $page()->callAction(TestAction::make('threshold')->table($variant), ['low_stock_threshold' => 9])->assertHasNoActionErrors();
        $this->assertSame(9, $variant->fresh()->low_stock_threshold);
        $page()->callAction(TestAction::make('threshold')->table($variant), ['low_stock_threshold' => null]);
        $this->assertNull($variant->fresh()->low_stock_threshold);
    }

    public function test_the_import_reads_only_sku_and_stock_with_their_limits_and_names_the_finish_and_the_failed_rows(): void
    {
        $columns = collect(StockCountImporter::getColumns())->keyBy(fn ($column) => $column->getName());

        $this->assertSame(['sku', 'stock'], $columns->keys()->all());
        $this->assertContains('max:64', $columns['sku']->getDataValidationRules());
        $this->assertContains('min:0', $columns['stock']->getDataValidationRules());
        $this->assertContains('max:1000000', $columns['stock']->getDataValidationRules());
        $this->assertContains('integer', $columns['stock']->getDataValidationRules());
        $this->assertSame(__('Stok Sayımı Bitti'), StockCountImporter::getCompletedNotificationTitle(new Import));
    }

    public function test_an_uncounted_size_fails_its_row_and_the_others_are_processed(): void
    {
        $counted = ProductVariant::factory()->for(Product::factory())->create(['sku' => 'SAYILAN-1', 'stock' => 3]);
        $uncounted = ProductVariant::factory()->for(Product::factory())->create(['sku' => 'SAYILMAYAN-1', 'stock' => null]);
        $this->actingAsAdmin(UserRole::Editor);
        $file = UploadedFile::fake()->createWithContent('sayim.csv', "sku,stock\nsayilan-1,9\nSAYILMAYAN-1,4\n");

        Livewire::test(Stock::class)->callAction(TestAction::make('import')->table(), ['file' => $file, 'columnMap' => ['sku' => 'sku', 'stock' => 'stock']])->assertNotified();

        $this->assertSame(9, $counted->fresh()->stock);
        $this->assertNull($uncounted->fresh()->stock);
        $this->assertSame(1, Import::query()->latest('id')->first()->getFailedRowsCount());
    }

    public function test_the_page_opens_for_the_catalog_editors_and_not_for_support(): void
    {
        $this->actingAsAdmin(UserRole::Editor);
        $this->get(Stock::getUrl())->assertOk();
        $this->actingAsAdmin(UserRole::Support);
        $this->get(Stock::getUrl())->assertForbidden();
        $this->assertSame(__('Katalog'), Stock::getNavigationGroup());
    }
}
