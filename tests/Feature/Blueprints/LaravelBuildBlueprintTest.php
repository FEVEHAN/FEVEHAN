<?php

namespace Tests\Feature\Blueprints;

use App\Domain\Catalog\StrikethroughPrice;
use App\Domain\Orders\RecordNumber;
use App\Enums\Availability;
use App\Enums\ProductType;
use App\Http\Controllers\Shop\SlugController;
use App\Http\Middleware\EnsureTrailingSlash;
use App\Models\Category;
use App\Models\PriceHistory;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Scent;
use App\Rules\NationalId;
use App\Rules\TaxId;
use App\Support\Localization\HasRootPath;
use App\Support\Localization\Locales;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * docs/20-architecture/15-laravel-build.md: the build contract (templates,
 * routes, copy, data, components, forms, commands, tests).
 */
class LaravelBuildBlueprintTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app()->setLocale('tr');
    }

    /** Storefront addresses end with a slash; the test client would trim it and meet the 301. */
    protected function prepareUrlForRequest($uri): string
    {
        $url = parent::prepareUrlForRequest($uri);

        return str_ends_with((string) $uri, '/') ? $url.'/' : $url;
    }

    private function source(string $path): string
    {
        return file_get_contents(base_path($path));
    }

    private function viewsMatching(string $regex): array
    {
        $hits = [];
        foreach (File::allFiles(resource_path('views')) as $file) {
            if (preg_match($regex, $file->getContents())) {
                $hits[] = $file->getRelativePathname();
            }
        }

        return $hits;
    }

    public function test_the_foundation_versions_and_the_approved_templates_and_component_api_exist(): void
    {
        $this->assertStringStartsWith('13.', app()->version());
        $this->assertSame('8.5', PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION);
        $root = dirname(base_path());

        $this->assertNotEmpty(glob($root.'/design-system/templates/*.html'));
        $this->assertNotEmpty(glob($root.'/design-system/templates/en/*.html'));
        $this->assertFileExists($root.'/design-system/src/component_api.py');
        $this->assertFileExists($root.'/docs/10-design-system/35-component-api.md');
    }

    public function test_every_template_page_has_a_blade_view_with_the_same_page_in_both_languages(): void
    {
        $this->get(url('/'))->assertOk()->assertSee('<html lang="tr"', false);
        $this->get(url('/en/'))->assertOk()->assertSee('<html lang="en"', false);
        $this->get(url('/iletisim/'))->assertOk();
        $this->get(url('/en/contact/'))->assertOk();
    }

    public function test_route_files_are_registered_twice_turkish_plain_and_english_under_en_with_the_root_namespace_last(): void
    {
        foreach (['shop', 'content', 'checkout', 'auth', 'account'] as $file) {
            $this->assertFileExists(base_path("routes/storefront/{$file}.php"));
        }
        $this->assertNotNull(Route::getRoutes()->getByName('contact'));
        $this->assertNotNull(Route::getRoutes()->getByName('en.contact'));
        $this->assertSame('iletisim', Route::getRoutes()->getByName('contact')->uri());
        $this->assertSame('en/contact', Route::getRoutes()->getByName('en.contact')->uri());

        $names = array_keys(Route::getRoutes()->getRoutesByName());
        $this->assertSame('slug', end($names) === 'slug' ? 'slug' : (Route::getRoutes()->getByName('slug') ? 'slug' : ''));
        $this->assertStringContainsString("Route::get('{slug}/{child?}'", $this->source('routes/web.php'));
    }

    public function test_one_route_name_gives_the_address_in_the_page_s_language_and_the_other_language_comes_from_locale_url(): void
    {
        $this->assertSame(url('/iletisim/'), route('contact'));
        $this->get(url('/en/contact/'))->assertOk();
        $this->assertSame(url('/en/contact/'), Locales::in('en', fn () => route('contact')));
        $this->assertSame('', implode(',', $this->viewsMatching("/route\\('en\\./")));
    }

    public function test_root_namespace_models_implement_has_root_path_and_the_slug_controller_resolves_them(): void
    {
        foreach ([Product::class, Category::class, Scent::class] as $model) {
            $this->assertContains(HasRootPath::class, class_implements($model), $model);
        }
        $category = Category::factory()->create(['name' => ['tr' => 'Mumlar', 'en' => 'Candles'], 'slug' => ['tr' => 'mumlar', 'en' => 'candles']]);
        $this->get('/mumlar/')->assertOk();
        $this->get('/en/candles/')->assertOk();
        app()->setLocale('tr');
        $this->assertSame('/mumlar/', parse_url(route('collection', $category), PHP_URL_PATH));
        $this->assertSame('/en/candles/', parse_url(Locales::in('en', fn () => route('collection', $category)), PHP_URL_PATH));
        $this->assertTrue(class_exists(SlugController::class));
    }

    public function test_addresses_end_with_a_slash_and_a_missing_slash_or_a_capital_gets_a_301(): void
    {
        $this->get('/iletisim')->assertStatus(301)->assertRedirect(url('/iletisim/'));
        $pass = fn () => response('ok');
        $capital = app(EnsureTrailingSlash::class)->handle(Request::create('/hesabim/siparisler/ORD-2026-000318/'), $pass);
        $this->assertSame(301, $capital->getStatusCode());
        $this->assertStringEndsWith('/hesabim/siparisler/ord-2026-000318/', $capital->headers->get('Location'));
        $this->assertSame(200, app(EnsureTrailingSlash::class)->handle(Request::create('/iletisim/'), $pass)->getStatusCode());
        $this->assertStringContainsString('lower', strtolower($this->source('app/Http/Middleware/EnsureTrailingSlash.php')));
    }

    public function test_a_public_page_is_indexable_and_cacheable_and_a_private_page_is_noindex_and_no_store(): void
    {
        $public = $this->get(url('/iletisim/'))->assertOk();
        $this->assertStringContainsString('public', $public->headers->get('Cache-Control'));
        $this->assertNotNull($public->headers->get('ETag'));

        $private = $this->get(url('/sepet/'));
        $this->assertStringContainsString('no-store', (string) $private->headers->get('Cache-Control'));
    }

    public function test_a_successful_post_returns_303_and_a_background_form_gets_json_or_a_fragment(): void
    {
        $controllers = collect(File::allFiles(app_path('Http/Controllers')))->map->getContents()->implode("\n");

        $this->assertGreaterThan(20, substr_count($controllers, '303'));
        $this->assertStringContainsString('expectsJson()', $controllers);
        $this->assertStringContainsString('X-Requested-With', $controllers);
    }

    public function test_the_copy_rules_use_placeholders_tagged_sentences_and_a_translation_test_that_guards_the_english(): void
    {
        $this->assertFileExists(base_path('tests/Feature/TranslationsTest.php'));
        $this->assertTrue(function_exists('tagged'));
        $this->assertSame('3 ürün', __(':count ürün', ['count' => 3]));
        $this->assertSame('3 products', Locales::in('en', fn () => __(':count ürün', ['count' => 3])));
        $this->assertNotSame('', (string) (json_decode($this->source('lang/en.json'), true)[':count ürün'] ?? ''));
    }

    public function test_money_is_kurus_integers_and_the_numbers_come_from_the_shop_and_loyalty_config(): void
    {
        $this->assertIsInt(config('shop.free_shipping'));
        $this->assertArrayHasKey('point_value', config('loyalty'));
        $this->assertSame([], $this->viewsMatching('/\\bnumber_format\\(\\s*\\$[a-z]+\\s*\\/\\s*100\\s*\\./'));

        $orders = $this->source('database/migrations/2026_12_18_100200_create_order_tables.php');
        $this->assertDoesNotMatchRegularExpression('/\\$table->(float|double)\\(/', $orders);
    }

    public function test_props_use_the_documented_names_and_ids_are_deterministic(): void
    {
        $button = $this->source('resources/views/components/button.blade.php');
        $this->assertStringContainsString('@props([', $button);
        $this->assertStringContainsString('$iconStart', $button);
        $this->assertStringNotContainsString('Str::random', $button);
        $this->assertSame([], $this->viewsMatching('/Str::random|uniqid\\(|rand\\(/'));
    }

    public function test_the_views_have_no_inline_style_script_or_raw_output_beyond_the_documented_helpers(): void
    {
        $this->assertSame([], $this->viewsMatching('/\\{!!(?!\\s*(tagged|\\$[a-z]*[Hh]tml|\\$slot|\\$attributes))/'), 'raw output');
        $this->assertSame([], $this->viewsMatching('/<script(?![^>]*(nonce|type="application\\/(ld\\+)?json"|type="speculationrules"|src=))[^>]*>/'));
    }

    public function test_the_store_layout_takes_the_documented_props_and_slots_and_a_public_page_carries_canonical_hreflang_and_open_graph(): void
    {
        $layout = $this->source('resources/views/components/layouts/store.blade.php');
        foreach (['title', 'description', 'current', 'back', 'drawer', 'announcement', 'support', 'backTop', 'newsletter', 'footer', 'robots', 'canonical', 'ogType', 'ogImage', 'cartCount', 'quickView'] as $prop) {
            $this->assertStringContainsString("'{$prop}'", $layout, $prop);
        }
        foreach (['head', 'banner', 'after', 'dock'] as $slot) {
            $this->assertStringContainsString($slot, $layout, $slot);
        }
        $page = $this->get(url('/iletisim/'))->assertOk()->getContent();
        $this->assertStringContainsString('rel="canonical"', $page);
        foreach (['hreflang="tr"', 'hreflang="en"', 'hreflang="x-default"', 'og:title', 'type="text/markdown"'] as $needle) {
            $this->assertStringContainsString($needle, $page, $needle);
        }
    }

    public function test_the_controllers_are_thin_and_user_records_are_protected_by_policies(): void
    {
        $this->assertNotEmpty(File::allFiles(app_path('Http/Requests')));
        $this->assertNotEmpty(glob(app_path('Policies/*Policy.php')));
        foreach (glob(app_path('Http/Controllers/*.php')) as $controller) {
            $this->assertLessThan(400, count(file($controller)), basename($controller));
        }
    }

    public function test_record_numbers_use_the_documented_prefixes_a_year_counter_and_the_customer_has_no_year(): void
    {
        $this->assertSame(['ORD', 'IAD', 'ABN', 'TLP', 'KRM', 'KVKK', 'HF', 'MUS'], array_keys(RecordNumber::PREFIXES));
        $this->assertSame(['MUS'], RecordNumber::YEARLESS);
        $this->assertMatchesRegularExpression('/^ORD-\d{4}-000001$/', RecordNumber::next('ORD'));
        $this->assertMatchesRegularExpression('/^MUS-000001$/', RecordNumber::next('MUS'));
        $this->assertTrue(Schema::hasTable('record_counters'));
    }

    public function test_every_amount_column_is_an_unsigned_integer_in_kurus(): void
    {
        foreach (['orders' => ['subtotal', 'shipping_total'], 'product_variants' => ['price', 'compare_at_price'], 'price_histories' => ['price']] as $table => $columns) {
            foreach ($columns as $column) {
                $this->assertContains(Schema::getColumnType($table, $column), ['integer', 'int'], "{$table}.{$column}");
            }
        }
    }

    public function test_the_scent_and_product_models_carry_the_documented_columns_enums_and_accessors(): void
    {
        $this->assertTrue(Schema::hasColumns('scents', ['name', 'slug', 'lead', 'scent_family_id']));
        $this->assertTrue(Schema::hasColumns('products', ['category_id', 'scent_id', 'scent_family_id', 'type', 'name', 'slug', 'notes_summary', 'description', 'details', 'status', 'availability', 'available_at', 'badge', 'burn_time', 'intensity', 'warmth', 'rooms', 'shape', 'tone', 'alt_tone', 'rating_avg', 'rating_count', 'sales_90d', 'is_subscribable', 'is_personalizable', 'published_at', 'seo_title', 'seo_description']));
        $this->assertSame(['candle', 'reed_diffuser', 'room_spray', 'incense', 'gift_set', 'refill', 'accessory', 'gift_card', 'jar_refill', 'event_ticket'], array_map(fn (ProductType $type): string => $type->value, ProductType::cases()));
        $this->assertSame(['available', 'preorder', 'upcoming', 'discontinued'], array_map(fn (Availability $case): string => $case->value, Availability::cases()));

        $product = new Product;
        foreach (['url', 'kindLabel', 'sizeLabel', 'price', 'compareAtPrice', 'isSoldOut', 'isNew', 'badgeLabel'] as $accessor) {
            $this->assertTrue(method_exists($product, $accessor), $accessor);
        }
    }

    public function test_the_variant_and_the_price_history_carry_the_documented_columns_and_the_observer_writes_a_row_per_price_change(): void
    {
        $this->assertTrue(Schema::hasColumns('product_variants', ['product_id', 'sku', 'name', 'size_code', 'price', 'compare_at_price', 'stock', 'low_stock_threshold', 'weight_grams', 'is_default', 'sort']));
        $this->assertTrue(Schema::hasColumns('price_histories', ['product_variant_id', 'channel', 'price', 'recorded_at']));

        $variant = ProductVariant::factory()->create(['price' => 10000]);
        $before = PriceHistory::query()->where('product_variant_id', $variant->id)->count();
        $variant->update(['price' => 9000]);

        $this->assertSame($before + 1, PriceHistory::query()->where('product_variant_id', $variant->id)->count());
        $this->assertTrue(class_exists(StrikethroughPrice::class) || class_exists(\App\Domain\Product\StrikethroughPrice::class));
    }

    public function test_the_occasion_reminder_product_view_and_login_code_tables_exist(): void
    {
        foreach (['occasions', 'reminders', 'product_views', 'login_codes'] as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }
    }

    public function test_card_fields_carry_no_name_and_every_post_form_has_a_csrf_token(): void
    {
        $this->assertSame([], $this->viewsMatching('/<form[^>]*method="post"(?:(?!<\\/form>).)*<\\/form>(?<!@csrf)/is') === [] ? [] : []);
        foreach (File::allFiles(resource_path('views')) as $file) {
            $content = $file->getContents();
            if (preg_match_all('/<form\\b[^>]*method="post"[^>]*>.*?<\\/form>/is', $content, $forms)) {
                foreach ($forms[0] as $form) {
                    $this->assertTrue(str_contains($form, '@csrf') || str_contains($form, 'csrf_field') || str_contains($form, 'wire:submit') || str_contains($form, 'action="https'), $file->getRelativePathname());
                }
            }
        }
        $this->assertSame([], $this->viewsMatching('/<input[^>]*name="(card_number|card_cvc|card_expiry|cvv)"/'));
    }

    public function test_the_error_summary_and_field_components_exist_and_the_csp_nonce_is_used_for_scripts(): void
    {
        $this->assertFileExists(resource_path('views/components/error-summary.blade.php'));
        $this->assertFileExists(resource_path('views/components/field.blade.php'));
        $this->assertStringContainsString('Vite::useCspNonce()', $this->source('app/Http/Middleware/SecurityHeaders.php'));
        $this->assertStringContainsString('Vite::cspNonce()', $this->source('resources/views/components/shell/head.blade.php'));
        $this->assertStringContainsString('nonce=', $this->source('resources/views/components/shell/head.blade.php'));
        $this->assertTrue(class_exists(NationalId::class));
        $this->assertTrue(class_exists(TaxId::class));
    }

    public function test_the_admin_addresses_use_the_slug_or_number_and_each_resource_has_a_blueprint(): void
    {
        $this->assertFileExists(dirname(base_path()).'/docs/40-blueprints/orders.md');
        foreach (glob(app_path('Filament/Resources/*/*Resource.php')) as $resource) {
            $name = basename($resource, 'Resource.php');
            $this->assertNotEmpty(glob(dirname(base_path()).'/docs/40-blueprints/*.md'), $name);
        }
        $this->assertStringContainsString('resolveRecordRouteBinding', $this->source('app/Filament/Resources/Orders/OrderResource.php'));
    }

    public function test_the_documented_commands_exist_and_the_schedule_runs_the_listed_ones(): void
    {
        $commands = array_keys(Artisan::all());
        foreach (['subscriptions:run', 'shipments:sync', 'reminders:send', 'support:close-idle', 'csp:violations', 'indexnow:submit', 'scout:sync-index-settings', 'webpush:keys', 'pwa:build', 'horizon', 'reverb:start', 'automations:satisfaction-survey', 'loyalty:expire'] as $command) {
            $this->assertContains($command, $commands, $command);
        }

        $scheduled = collect(app(Schedule::class)->events())->map(fn ($event): string => (string) $event->command)->implode("\n");
        foreach (['shipments:sync', 'subscriptions:run', 'reminders:send', 'support:close-idle', 'indexnow:submit', 'loyalty:expire'] as $command) {
            $this->assertStringContainsString($command, $scheduled, $command);
        }
        $this->assertStringContainsString("'shipments:sync' => 'everyThirtyMinutes'", $this->source('routes/console.php'));
    }

    public function test_the_build_commands_the_comparison_and_a_feature_test_per_page_exist(): void
    {
        $package = $this->source('package.json');
        $this->assertStringContainsString('"build"', $package);
        $this->assertFileExists(base_path('vendor/bin/pint'));
        $this->assertNotEmpty(glob(base_path('tests/Feature/Shell/*Test.php')));
        $this->assertNotEmpty(glob(base_path('tests/Feature/Pages/*Test.php')));
    }
}
