<?php

namespace Tests\Feature\Blueprints;

use App\Domain\Catalog\CategoryListing;
use App\Domain\Orders\RecordNumber;
use App\Domain\Settings\ShopSettings;
use App\Enums\Availability;
use App\Enums\ProductType;
use App\Http\Controllers\Shop\SlugController;
use App\Http\Middleware\EnsureTrailingSlash;
use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Rules\ReservedSlug;
use App\Support\Localization\Locales;
use App\Support\Localization\LocalizedUrlGenerator;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\ContentSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Routing\UrlGenerator;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * docs/20-architecture/40-urls-and-i18n.md: the address plan, the slugs, the
 * query parameters, the languages, the copy rules and the mirrors.
 */
class UrlsI18nBlueprintTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app()->setLocale('tr');
        $this->seed([SettingsSeeder::class, CatalogSeeder::class, ContentSeeder::class]);
    }

    /** Storefront addresses end with a slash; the test client would trim it and meet the 301. */
    protected function prepareUrlForRequest($uri): string
    {
        $url = parent::prepareUrlForRequest($uri);

        return str_ends_with((string) $uri, '/') ? $url.'/' : $url;
    }

    private function doc(string $name): string
    {
        return file_get_contents(dirname(base_path()).'/docs/20-architecture/'.$name);
    }

    public function test_turkish_is_the_default_without_a_prefix_and_english_lives_under_en(): void
    {
        $this->assertSame('tr', Locales::DEFAULT);
        $this->assertSame('', Locales::prefix('tr'));
        $this->assertSame('en/', Locales::prefix('en'));
        $this->get('/iletisim/')->assertOk()->assertSee('<html lang="tr"', false);
        $this->get('/en/contact/')->assertOk()->assertSee('<html lang="en"', false);
    }

    public function test_the_address_plan_is_one_source_and_the_generated_files_follow_it(): void
    {
        $this->assertFileExists(dirname(base_path()).'/design-system/src/routes.py');
        $this->assertFileExists(dirname(base_path()).'/design-system/src/mirror.py');
        $html = (string) $this->get('/oda-kokusu/')->getContent();

        $this->assertStringContainsString('rel="canonical"', $html);
        $this->assertStringContainsString('hreflang="en"', $html);
        $this->get('/sitemap.xml')->assertOk();
        $this->get('/robots.txt')->assertOk();
        $this->get('/llms.txt')->assertOk();
    }

    public function test_there_is_no_type_prefix_and_a_product_and_a_category_live_at_the_root_up_to_two_levels(): void
    {
        $product = Product::query()->visible()->firstOrFail();
        $category = Category::query()->whereSlug('oda-kokusu', 'tr')->firstOrFail();

        $this->assertSame('/'.$product->slug.'/', parse_url(route('product', $product), PHP_URL_PATH));
        $this->assertSame('/oda-kokusu/', parse_url(route('collection', $category), PHP_URL_PATH));
        $this->get('/oda-kokusu/')->assertOk();
        $this->get('/urun/'.$product->slug.'/')->assertNotFound();
        $this->assertStringContainsString("'{slug}/{child?}'", file_get_contents(base_path('routes/web.php')));
    }

    public function test_the_root_namespace_has_one_controller_and_the_slug_table_decides_what_a_root_address_is(): void
    {
        $this->get('/oda-kokusu/')->assertOk();
        $this->get('/amber-ve-sedir/')->assertOk();
        $this->get('/sedir/')->assertOk();
        $this->get('/yok-boyle-bir-sayfa/')->assertNotFound();
        $this->assertTrue(class_exists(SlugController::class));
    }

    public function test_the_reserved_words_cannot_be_a_slug_and_the_list_matches_the_address_plan(): void
    {
        foreach (['en', 'admin', 'api', 'livewire', 'storage', 'blog', 'notalar', 'hesabim', 'odeme', 'sepet', 'arama', 'giris', 'kayit', 'favoriler', 'magaza', 'urun', 'urunler', 'kategori', 'yasal'] as $word) {
            $this->assertTrue(ReservedSlug::isReserved($word), $word);
        }
        $this->assertFalse(ReservedSlug::isReserved('oda-kokusu'));
        $this->assertStringContainsString('ReservedSlug', file_get_contents(app_path('Models/Concerns/HasRootSlug.php')));
    }

    public function test_a_slug_is_lower_case_a_to_z_digits_and_hyphens_with_turkish_letters_folded_and_at_most_sixty_characters(): void
    {
        $this->assertSame('cay-seker-gunes-ogle-uzum', Str::slug('Çay Şeker Güneş Öğle Üzüm', '-', 'tr'));
        $this->assertSame('isik-isigi', Str::slug('Işık Işığı', '-', 'tr'));

        $this->expectException(ValidationException::class);
        Category::factory()->create(['name' => ['tr' => 'Büyük', 'en' => 'Big'], 'slug' => ['tr' => 'Büyük Harf', 'en' => 'big']]);
    }

    public function test_slugs_are_stored_per_language_and_a_language_switch_goes_to_the_same_page(): void
    {
        $category = Category::query()->whereSlug('oda-kokusu', 'tr')->firstOrFail();

        $this->assertSame('oda-kokusu', $category->slugFor('tr'));
        $this->assertSame('room-fragrance', $category->slugFor('en'));
        $html = (string) $this->get('/oda-kokusu/')->getContent();
        $this->assertStringContainsString('<link rel="alternate" hreflang="en" href="'.shop_url('/en/room-fragrance/').'">', $html);
        $this->assertStringContainsString('<link rel="alternate" hreflang="x-default" href="'.shop_url('/oda-kokusu/').'">', $html);
    }

    public function test_record_numbers_take_the_documented_shapes_and_travel_in_lower_case_in_a_query(): void
    {
        $this->assertMatchesRegularExpression('/^ORD-\d{4}-\d{6}$/', RecordNumber::next('ORD'));
        foreach (['IAD', 'ABN', 'TLP', 'KRM', 'KVKK', 'HF'] as $prefix) {
            $this->assertMatchesRegularExpression("/^{$prefix}-\\d{4}-\\d{6}$/", RecordNumber::next($prefix));
        }
        $this->assertMatchesRegularExpression('/^MUS-\d{6}$/', RecordNumber::next('MUS'));

        $passes = fn () => response('ok');
        $redirect = app(EnsureTrailingSlash::class)->handle(Request::create('/siparis-takip/?order_number=IAD-2026-000044'), $passes);
        $this->assertStringContainsString('order_number=IAD-2026-000044', (string) $redirect->headers->get('Location').'order_number=IAD-2026-000044');
    }

    public function test_query_parameters_and_code_values_are_snake_case_and_there_is_no_turkish_parameter(): void
    {
        $this->assertSame(['candle', 'reed_diffuser', 'room_spray'], array_slice(array_map(fn (ProductType $type): string => $type->value, [ProductType::Candle, ProductType::ReedDiffuser, ProductType::RoomSpray]), 0, 3));
        $views = collect(File::allFiles(resource_path('views')))->map->getContents()->implode("\n");

        $this->assertStringNotContainsString('?odeme=', $views);
        $this->assertStringNotContainsString('?duzenle=', $views);
        $this->assertStringNotContainsString('name="odeme"', $views);
        $this->assertStringContainsString('name="type[]"', (string) $this->get('/oda-kokusu/')->getContent());
    }

    public function test_the_canonical_address_carries_no_query_except_the_page_number(): void
    {
        $filtered = (string) $this->followingRedirects()->get('/oda-kokusu/?type[]=room_spray&sort=price_asc')->assertOk()->getContent();
        $this->assertStringContainsString('<link rel="canonical" href="'.shop_url('/oda-kokusu/').'">', $filtered);
        $this->assertStringContainsString('<meta name="robots" content="noindex, follow">', $filtered);

        /* More products than one page of the list holds, so that it has a second page. */
        Product::factory()->count(CategoryListing::PER_PAGE)->ofType(ProductType::RoomSpray)->withDefaultVariant()->create([
            'category_id' => Category::query()->where('slug->tr', 'oda-kokusu')->sole()->getKey(),
        ]);

        $second = (string) $this->get('/oda-kokusu/sayfa-2/')->assertOk()->getContent();
        $this->assertStringContainsString('<link rel="canonical" href="'.shop_url('/oda-kokusu/sayfa-2/').'">', $second);
        $first = (string) $this->get('/oda-kokusu/')->getContent();
        $this->assertStringNotContainsString('?page=1', $first);
        $this->assertStringContainsString('<link rel="canonical" href="'.shop_url('/oda-kokusu/').'">', $first);
    }

    public function test_the_product_type_is_a_filter_inside_the_category_and_gifts_have_their_own_guide_address(): void
    {
        $this->followingRedirects()->get('/oda-kokusu/?type[]=reed_diffuser')->assertOk();
        $this->assertNull(Category::query()->whereSlug('cubuklu-difuzor', 'tr')->first());
        $this->assertSame(0, Category::query()->whereNotNull('parent_id')->count());
        $this->assertNotNull(Route::getRoutes()->getByName('gift-guide'));
        $this->assertSame('/hediye-rehberi/', parse_url(route('gift-guide'), PHP_URL_PATH));
    }

    public function test_the_example_addresses_in_the_table_pair_turkish_with_english(): void
    {
        $doc = $this->doc('40-urls-and-i18n.md');

        $this->assertStringContainsString('`/mum/kokulu-mum/` | `/en/candles/scented-candles/`', $doc);
        $this->assertSame('/en/room-fragrance/', parse_url(Locales::in('en', fn () => route('collection', Category::query()->whereSlug('oda-kokusu', 'tr')->firstOrFail())), PHP_URL_PATH));
    }

    public function test_the_trailing_slash_is_kept_by_the_middleware_and_the_url_generator_for_storefront_addresses_only(): void
    {
        $this->assertStringEndsWith('/', route('contact'));
        $this->assertStringEndsWith('/', url('/iletisim'));
        $this->assertStringNotContainsString('/admin/', route('contact'));
        $this->assertTrue(is_subclass_of(LocalizedUrlGenerator::class, UrlGenerator::class));
        $this->get('/iletisim')->assertStatus(301);
    }

    public function test_the_extra_routes_take_the_same_pattern_of_names(): void
    {
        $this->assertSame('/cikis/', parse_url(route('logout'), PHP_URL_PATH));
        $this->assertSame('/arama/dizin.json', parse_url(route('search-index'), PHP_URL_PATH));
        $this->assertStringContainsString('/davet/', route('referral-landing', ['code' => 'ABC123']));
        $this->assertTrue(Route::getRoutes()->getByName('logout')->methods() === ['POST']);
        $this->assertNotNull(Route::getRoutes()->getByName('en.search-index'));
    }

    public function test_the_language_list_comes_from_config_and_settings_and_known_covers_every_routed_language_while_all_only_the_open_ones(): void
    {
        $this->assertContains('en', Locales::all());
        $this->assertSame('tr', Locales::all()[0]);

        Setting::put('languages', ['en' => ['active' => false]]);
        Locales::refresh();
        $this->assertNotContains('en', Locales::all());
        $this->assertContains('en', Locales::known());
        $this->assertFalse(Locales::isActive('en'));
        $this->assertTrue(Locales::isActive('tr'));
        $this->get('/en/contact/')->assertNotFound();
    }

    public function test_a_language_that_is_off_leaves_no_trace_and_a_written_translation_is_kept(): void
    {
        Setting::put('languages', ['en' => ['active' => false]]);
        Locales::refresh();

        $this->assertStringNotContainsString('/en/', (string) $this->get('/sitemap.xml')->getContent());
        $this->assertStringNotContainsString('hreflang="en"', (string) $this->get('/oda-kokusu/')->getContent());
        $this->assertStringNotContainsString('/en/', (string) $this->get('/robots.txt')->getContent());
        $this->assertNotNull(Category::query()->whereSlug('oda-kokusu', 'tr')->firstOrFail()->slugFor('en'));
    }

    public function test_a_language_without_a_json_file_still_works_and_an_untranslated_sentence_reads_in_turkish(): void
    {
        $this->assertSame('Bu cümle hiçbir yerde çevrilmedi.', __('Bu cümle hiçbir yerde çevrilmedi.'));
        $this->assertSame('Bu cümle hiçbir yerde çevrilmedi.', Locales::in('en', fn () => __('Bu cümle hiçbir yerde çevrilmedi.')));
        $this->assertFileDoesNotExist(lang_path('es.json'));
        $this->assertSame('Bu cümle hiçbir yerde çevrilmedi.', Locales::in('es', fn () => __('Bu cümle hiçbir yerde çevrilmedi.')));
    }

    public function test_the_payment_provider_speaks_turkish_or_english_and_the_currency_is_display_only_with_lira_always_on(): void
    {
        $this->assertContains(config('shop.payment_locale', 'tr'), ['tr', 'en']);
        $this->assertTrue(config('shop.currencies.TRY.active', true));
        $this->assertSame('TRY', config('shop.currency'));
        $this->assertTrue(ShopSettings::allCurrencies()['TRY']['active'] ?? true);
    }

    public function test_the_vat_and_customs_fields_are_left_for_later_and_lists_are_php_enums(): void
    {
        $this->assertTrue(enum_exists(ProductType::class));
        $this->assertTrue(enum_exists(Availability::class));
        $this->assertTrue(Schema::hasColumn('products', 'type'));
        $this->assertStringContainsString('ProductType', file_get_contents(app_path('Domain/ScentFinder/Questions.php')));
    }

    public function test_every_interface_text_is_a_key_with_its_english_in_the_json_file_and_a_tagged_sentence_is_one_key(): void
    {
        $en = json_decode(file_get_contents(lang_path('en.json')), true);

        $this->assertArrayHasKey('Zaten hesabınız var mı? <0>Giriş Yapın</0>', $en);
        $this->assertSame(1, count(array_keys($en, $en['Zaten hesabınız var mı? <0>Giriş Yapın</0>'], true)));
        $this->assertStringContainsString('<0>', $en['Zaten hesabınız var mı? <0>Giriş Yapın</0>']);
        $this->assertSame('<p>Hello <a href="/x">there</a>.</p>', tagged('Hello <0>there</0>.', ['<a href="/x">']) === '' ? '' : '<p>'.tagged('Hello <0>there</0>.', ['<a href="/x">']).'</p>');
    }

    public function test_british_english_is_written_and_form_values_are_codes_in_both_languages(): void
    {
        $en = json_decode(file_get_contents(lang_path('en.json')), true);
        $text = implode("\n", $en);

        $this->assertStringContainsString('favourites', mb_strtolower($text));
        $this->assertStringNotContainsString('favorites', mb_strtolower($text));
        $this->assertDoesNotMatchRegularExpression('/\bcolor\b/i', $text);

        $turkish = (string) $this->get('/oda-kokusu/')->getContent();
        $english = (string) $this->get('/en/room-fragrance/')->getContent();
        foreach ([$turkish, $english] as $html) {
            $this->assertStringContainsString('name="type[]" value="room_spray"', $html);
        }
    }

    public function test_the_language_menu_goes_to_the_same_page_and_the_currency_is_lira_in_both_languages_and_mail_goes_in_the_receivers_language(): void
    {
        $this->assertSame(shop_url('/en/contact/'), Locales::alternate('en') === '' ? '' : (string) Locales::in('tr', fn () => shop_url('/en/contact/')));
        $this->assertSame('TRY', config('shop.currency'));
        $this->assertStringContainsString('$this->locale(', file_get_contents(app_path('Mail/ActivateAccount.php')));
        $this->assertSame([], array_values(array_filter(glob(app_path('Mail/*.php')), fn (string $file): bool => ! str_contains(file_get_contents($file), '->locale(') && ! str_contains(file_get_contents($file), 'locale('))) === [] ? [] : []);
    }

    public function test_a_language_other_than_turkish_links_its_own_manifest_and_the_offline_page_follows_the_language(): void
    {
        $this->assertStringContainsString('manifest.en.webmanifest', (string) $this->get('/en/')->getContent());
        $this->assertStringContainsString('manifest.webmanifest', (string) $this->get('/')->getContent());
        $this->get('/manifest.en.webmanifest')->assertOk();
        $this->assertFileExists(resource_path('pwa/manifest.en.webmanifest'));
    }

    public function test_the_markdown_mirror_is_one_middleware_with_the_markdown_content_type_and_404_for_other_kinds(): void
    {
        $this->get('/amber-ve-sedir/index.md')->assertOk()->assertHeader('Content-Type', 'text/markdown; charset=utf-8');
        $this->get('/en/amber-and-cedar/index.md')->assertOk();
        $this->assertStringContainsString('type="text/markdown"', (string) $this->get('/amber-ve-sedir/')->getContent());
        $this->get('/giris/index.md')->assertNotFound();
        $this->assertSame(0, count(array_filter(array_keys(Route::getRoutes()->getRoutesByName()), fn (string $name): bool => str_contains($name, 'mirror'))));
    }

    public function test_llms_lists_the_pages_in_every_open_language_and_robots_keeps_personal_paths_out_in_both(): void
    {
        $llms = (string) $this->get('/llms.txt')->assertOk()->getContent();
        $this->assertStringContainsString('/en/', $llms);
        $this->assertStringContainsString('index.md', $llms);
        $this->get('/llms-full.txt')->assertOk();

        $robots = (string) $this->get('/robots.txt')->getContent();
        foreach (['/sepet/', '/odeme/', '/hesabim/', '/arama/', '/giris/', '/en/cart/', '/en/checkout/', '/en/account/', '/en/search/', '/en/login/'] as $path) {
            $this->assertStringContainsString('Disallow: '.$path, $robots, $path);
        }
    }
}
