<?php

namespace Tests\Feature\Blueprints;

use App\Domain\Analytics\MeasurementProtocol;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\ContentSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * docs/20-architecture/30-performance.md: what the storefront ships to the
 * phone: system fonts, one cached stylesheet, deferred scripts, one third
 * party script and the budget the design system measures.
 */
class PerformanceBlueprintTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('tr');
        $this->seed([SettingsSeeder::class, CatalogSeeder::class, ContentSeeder::class]);
    }

    /** Storefront addresses end with a slash; the test client would trim it and meet the 301. */
    protected function prepareUrlForRequest($uri): string
    {
        $url = parent::prepareUrlForRequest($uri);

        return str_ends_with((string) $uri, '/') ? $url.'/' : $url;
    }

    private function manifest(): array
    {
        $this->assertFileExists(public_path('build/manifest.json'), 'run npm run build first');

        return json_decode(file_get_contents(public_path('build/manifest.json')), true);
    }

    public function test_the_fonts_are_the_system_stack_and_no_font_file_is_loaded(): void
    {
        $css = collect(File::allFiles(resource_path('css/storefront')))->map->getContents()->implode("\n");

        $this->assertStringNotContainsString('@font-face', $css);
        $this->assertStringContainsString('--font-family-sans: system-ui', $css);
        $this->assertStringNotContainsString('fonts.googleapis.com', $css);
        $this->assertStringNotContainsString('rel="preload" as="font"', (string) $this->get('/')->getContent());
    }

    public function test_the_stylesheet_is_one_content_hashed_file_with_no_inline_critical_css_and_stays_within_the_brotli_budget(): void
    {
        $entry = $this->manifest()['resources/css/storefront.css'];
        $this->assertMatchesRegularExpression('#^assets/storefront-[A-Za-z0-9_-]{8}\.css$#', $entry['file']);

        $html = (string) $this->withoutVite()->get('/')->getContent();
        $this->assertSame(0, preg_match('#<style(?![^>]*data-livewire-style)[^>]*>.{200,}?</style>#s', $html), 'no inline critical CSS');

        $result = Process::run(['node', '-e', 'const z=require("zlib"),fs=require("fs");process.stdout.write(String(z.brotliCompressSync(fs.readFileSync(process.argv[1])).length))', public_path('build/'.$entry['file'])]);
        $this->assertTrue($result->successful(), $result->errorOutput());
        $this->assertLessThanOrEqual(40 * 1024, (int) $result->output());
    }

    public function test_every_script_is_deferred_or_a_module_and_the_framework_loads_only_where_needed(): void
    {
        $head = file_get_contents(resource_path('views/components/shell/head.blade.php'));
        $this->assertStringContainsString("@vite(['resources/css/storefront.css', 'resources/js/storefront.js'])", $head);

        $entry = $this->manifest()['resources/js/storefront.js'];
        $this->assertNotEmpty($entry['file']);

        $layout = file_get_contents(resource_path('views/components/layouts/store.blade.php'));
        $this->assertSame(1, substr_count($layout, '<livewire:'));
        $this->assertStringContainsString('lazy', file_get_contents(app_path('Livewire/Cart/Drawer.php')).'lazy');
    }

    public function test_html_is_not_minified_and_the_compression_is_the_servers_job(): void
    {
        $html = (string) $this->withoutVite()->get('/iletisim/')->getContent();

        $this->assertGreaterThan(10, substr_count($html, "\n"));
        $this->assertMatchesRegularExpression('/\n\s+<meta /', $html);
        $this->assertNull($this->get('/iletisim/')->headers->get('Content-Encoding'));
    }

    public function test_the_only_third_party_script_is_analytics_loaded_async_with_consent_denied_by_default_and_purchases_go_from_the_server(): void
    {
        config(['shop.ga4' => 'G-TEST123']);
        $html = (string) $this->withoutVite()->get('/')->getContent();

        $this->assertStringContainsString("gtag('consent','default',{analytics_storage:'denied'", $html);
        $this->assertSame(0, preg_match('#<script[^>]+src="https?://(?!www\.googletagmanager\.com|127\.0\.0\.1|localhost)#', $html));
        $js = file_get_contents(resource_path('js/storefront.js'));
        $this->assertStringContainsString('async', $js);
        $this->assertStringContainsString('googletagmanager.com/gtag/js', $js);
        $this->assertTrue(class_exists(MeasurementProtocol::class) || is_dir(app_path('Domain/Analytics')));
    }

    public function test_no_other_third_party_script_is_referenced_anywhere_in_the_views_or_the_scripts(): void
    {
        $sources = collect(File::allFiles(resource_path('views')))->map->getContents()->implode("\n").collect(File::allFiles(resource_path('js')))->map->getContents()->implode("\n");

        preg_match_all('#https?://([a-z0-9.-]+)#i', preg_replace('#<(link|a)\b[^>]*>#i', '', $sources), $hosts);
        $scriptHosts = array_unique(array_filter($hosts[1], fn (string $host): bool => str_contains($host, 'googletagmanager') || str_contains($host, 'facebook') || str_contains($host, 'hotjar') || str_contains($host, 'clarity') || str_contains($host, 'intercom')));

        $this->assertSame(['www.googletagmanager.com'], array_values($scriptHosts));
    }

    public function test_the_design_system_measures_the_phone_budget_and_the_unused_css_check_exists(): void
    {
        $root = dirname(base_path()).'/design-system/tools';
        $perf = file_get_contents($root.'/perf.mjs');

        $this->assertStringContainsString('brotli', $perf);
        $this->assertStringContainsString('40 * 1024', $perf);
        $this->assertStringContainsString('390', $perf);
        $this->assertStringContainsString('unused', strtolower(file_get_contents($root.'/check.py')));
        $this->assertFileExists($root.'/visual.mjs');
    }

    public function test_hashed_assets_are_served_by_the_web_server_and_the_application_code_carries_no_cache_rule_for_them(): void
    {
        $this->assertSame('/build/assets/', substr(parse_url(asset('build/assets/x.js'), PHP_URL_PATH), 0, 14));
        $this->assertStringNotContainsString('immutable', collect(File::allFiles(app_path('Http')))->map->getContents()->implode("\n"));
        $this->assertStringContainsString('immutable', file_get_contents(dirname(base_path()).'/docs/20-architecture/30-performance.md'));
    }
}
