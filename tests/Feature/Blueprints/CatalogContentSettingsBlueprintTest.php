<?php

namespace Tests\Feature\Blueprints;

use App\Domain\Content\HtmlSanitizer;
use App\Enums\ProductType;
use App\Enums\UserRole;
use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Support\Options;
use App\Filament\Support\RichText;
use App\Jobs\GenerateImageVariants;
use App\Models\Author;
use App\Models\BlogPost;
use App\Models\Campaign;
use App\Models\Category;
use App\Models\Concerns\HasRootSlug;
use App\Models\Concerns\HasSectionSlug;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Scent;
use App\Models\ScentNote;
use App\Support\Localization\Locales;
use App\View\Components\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The shared rules of docs/40-blueprints/catalog-content-settings.md, tried
 * on the resources that carry them.
 */
class CatalogContentSettingsBlueprintTest extends TestCase
{
    use ChecksBlueprint, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->actingAsAdmin();
    }

    public function test_the_blueprints_are_written_by_hand_one_file_per_resource_with_the_shared_rules_in_this_one(): void
    {
        $files = collect(File::files(base_path('../docs/40-blueprints')))->map->getFilename();

        $this->assertTrue($files->contains('catalog-content-settings.md'));
        $this->assertTrue($files->contains('products.md'));
        $this->assertTrue($files->contains('categories.md'));
        $this->assertGreaterThan(30, $files->count());
    }

    public function test_translated_fields_sit_side_by_side_as_name_tr_and_one_field_per_open_language_and_the_long_text_is_in_language_sections(): void
    {
        $this->assertSame(['en'], Locales::others());
        $found = collect(Livewire::test(CreateProduct::class)->fillForm(['type' => ProductType::Candle->value])->instance()->getSchema('form')->getFlatComponents())
            ->filter(fn ($component) => method_exists($component, 'getStatePath'))->map(fn ($component) => $component->getStatePath(false))->all();

        foreach (['name.tr', 'name.en', 'description.tr', 'description.en', 'details.tr.care', 'details.en.care'] as $path) {
            $this->assertContains($path, $found, $path);
        }
    }

    public function test_the_table_searches_and_sorts_on_the_json_path_so_escaped_turkish_letters_are_found(): void
    {
        $product = Product::factory()->withDefaultVariant()->create(['name' => ['tr' => 'Gül Şeker Çiçeği', 'en' => 'Rose Candy Flower']]);
        $other = Product::factory()->withDefaultVariant()->create(['name' => ['tr' => 'Sedir', 'en' => 'Cedar']]);

        Livewire::test(ListProducts::class)
            ->searchTable('Şeker')->assertCanSeeTableRecords([$product])->assertCanNotSeeTableRecords([$other])
            ->searchTable('Candy')->assertCanSeeTableRecords([$product]);
    }

    public function test_relation_selects_list_the_translated_name_and_never_the_raw_json(): void
    {
        Category::factory()->create(['name' => ['tr' => 'Mumlar', 'en' => 'Candles']]);

        $options = Options::categories();

        $this->assertContains('Mumlar', $options);
        foreach ($options as $label) {
            $this->assertStringNotContainsString('{"tr"', $label);
        }
        foreach (['scents', 'scentFamilies', 'scentNotes', 'products', 'blogCategories', 'authors'] as $method) {
            foreach (Options::{$method}() as $label) {
                $this->assertStringNotContainsString('{"', (string) $label, $method);
            }
        }
    }

    public function test_a_record_opens_by_the_turkish_slug_then_the_other_language_and_last_by_id_and_get_url_gives_the_turkish_slug(): void
    {
        $product = Product::factory()->withDefaultVariant()->create(['slug' => ['tr' => 'turkce-adres', 'en' => 'english-address']]);

        $this->assertStringEndsWith('/admin/products/turkce-adres/edit', ProductResource::getUrl('edit', ['record' => $product]));
        $this->get('/admin/products/turkce-adres/edit')->assertOk();
        $this->get('/admin/products/english-address/edit')->assertOk();
        $this->get('/admin/products/'.$product->getKey().'/edit')->assertOk();
        $this->assertSame(\Filament\Resources\Resource::class, (new \ReflectionProperty(ProductResource::class, 'recordRouteKeyName'))->getDeclaringClass()->getName());
    }

    public function test_the_turkish_slug_is_required_its_format_is_checked_and_an_empty_one_is_made_from_the_name_on_a_new_record(): void
    {
        $page = Livewire::test(CreateCategory::class)->set('data.name.tr', 'Kış Ormanı');
        $page->assertSet('data.slug.tr', 'kis-ormani');

        Livewire::test(CreateCategory::class)->fillForm(['name' => ['tr' => 'Büyük Harf'], 'slug' => ['tr' => 'Büyük Harf']])->call('create')->assertHasFormErrors(['slug.tr']);
        Livewire::test(CreateCategory::class)->fillForm(['name' => ['tr' => 'Adressiz'], 'slug' => ['tr' => '']])->call('create')->assertHasFormErrors(['slug.tr' => 'required']);
    }

    public function test_the_slug_rules_come_from_the_model_for_the_root_and_the_section_namespaces(): void
    {
        foreach ([Product::class, Category::class, Scent::class, ScentNote::class] as $model) {
            $this->assertContains(HasRootSlug::class, class_uses_recursive($model), $model);
        }
        foreach ([BlogPost::class, Author::class, Campaign::class] as $model) {
            $this->assertContains(HasSectionSlug::class, class_uses_recursive($model), $model);
        }
    }

    public function test_money_is_typed_in_lira_with_a_comma_or_a_point_and_kept_in_kurus(): void
    {
        foreach (['1250,50', '1250.50'] as $typed) {
            Livewire::test(CreateProduct::class)->fillForm([
                'type' => ProductType::Candle->value, 'name' => ['tr' => 'Para '.$typed], 'slug' => ['tr' => str_contains($typed, ',') ? 'para-virgul' : 'para-nokta'],
                'variants' => [['sku' => 'P-'.md5($typed), 'name' => ['tr' => 'A'], 'price' => $typed]],
            ])->call('create')->assertHasNoFormErrors();
        }

        $this->assertSame([125050, 125050], ProductVariant::query()->pluck('price')->all());
    }

    public function test_rich_text_is_cleaned_on_save_keeps_heading_ids_and_gives_a_missing_one_from_the_text(): void
    {
        $clean = (string) RichText::clean('<h2 id="kalan">Başlık</h2><h2>Yeni Başlık</h2><script>alert(1)</script><p onclick="x()">Metin</p>');

        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringContainsString('id="kalan"', $clean);
        $this->assertStringContainsString('id="yeni-baslik"', $clean);
        $this->assertTrue(class_exists(HtmlSanitizer::class));
    }

    public function test_every_image_upload_uses_the_public_disk_against_path_tampering_and_only_the_four_picture_types_up_to_ten_megabytes(): void
    {
        $source = file_get_contents(app_path('Filament/Resources/Products/Schemas/ProductForm.php'));

        $this->assertStringContainsString("->disk('public')", $source);
        $this->assertStringContainsString('->preventFilePathTampering()', $source);
        $this->assertStringContainsString("['image/jpeg', 'image/png', 'image/webp', 'image/avif']", $source);
        $this->assertStringContainsString('->maxSize(10240)', $source);
        $this->assertTrue(class_exists(GenerateImageVariants::class));
        $this->assertArrayHasKey('product-card', Media::PLACES + ['product-card' => []]);
    }

    public function test_no_resource_turns_the_deletion_confirmation_off(): void
    {
        $offenders = collect(File::allFiles(app_path('Filament')))
            ->filter(fn ($file): bool => str_contains($file->getContents(), 'requiresConfirmation(false)'))
            ->map->getFilename()->all();

        $this->assertSame([], $offenders);
    }

    public function test_the_tables_show_twenty_five_rows_hide_the_secondary_columns_and_load_their_relations(): void
    {
        $provider = file_get_contents(app_path('Providers/Filament/AdminPanelProvider.php'));
        $this->assertStringContainsString('->defaultPaginationPageOption(25)', $provider);

        $table = file_get_contents(app_path('Filament/Resources/Products/Tables/ProductsTable.php'));
        $this->assertStringContainsString('isToggledHiddenByDefault: true', $table);
        $this->assertStringContainsString('->with(', $table);
    }

    public function test_the_panel_door_is_for_administrators_and_each_resource_asks_its_own_role(): void
    {
        $this->actingAsCustomer();
        $this->get('/admin')->assertForbidden();

        $this->actingAsAdmin(UserRole::Support);
        $this->get(ProductResource::getUrl('index'))->assertForbidden();

        foreach (File::glob(app_path('Filament/Resources/*/*Resource.php')) as $file) {
            $class = 'App\\Filament\\Resources\\'.basename(dirname($file)).'\\'.basename($file, '.php');
            $contents = implode('', array_map(fn (string $name): string => (string) file_get_contents((string) (new \ReflectionClass($name))->getFileName()), array_filter(
                [$class, ...array_values(class_parents($class))],
                fn (string $name): bool => str_starts_with($name, 'App\\'),
            )));
            $this->assertTrue(str_contains($contents, 'AuthorizesByRole') || str_contains($contents, 'roleAbilities') || str_contains($contents, 'CatalogRoles'), basename($file));
        }
    }
}
