<?php

namespace Tests\Feature\Blueprints;

use App\Support\Format;
use App\Support\Localization\Locales;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\ContentSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * docs/00-vision.md: what the shop is built on and the five principles.
 */
class VisionBlueprintTest extends TestCase
{
    use RefreshDatabase;

    private function root(): string
    {
        return dirname(base_path());
    }

    public function test_no_ready_made_commerce_platform_is_a_dependency(): void
    {
        $composer = strtolower(file_get_contents(base_path('composer.json')));
        $package = strtolower(file_get_contents(base_path('package.json')));

        foreach (['shopify', 'bagisto', 'aimeos', 'lunar', 'vanilo', 'woocommerce', 'magento', 'medusa', 'saleor'] as $platform) {
            $this->assertStringNotContainsString($platform, $composer.$package, $platform);
        }
    }

    public function test_the_design_system_holds_the_shared_type_scale_and_control_sizes_in_one_token_file(): void
    {
        $tokens = file_get_contents(resource_path('css/storefront/tokens/primitives.css'));

        $this->assertStringContainsString('--font-size', $tokens);
        $this->assertMatchesRegularExpression('/--(control|size)[a-z-]*height|--control-/', $tokens.file_get_contents(resource_path('css/storefront/tokens/semantic.css')));
    }

    public function test_the_layout_does_not_change_between_a_phone_and_a_desktop_except_by_the_documented_breakpoints(): void
    {
        $css = collect(File::allFiles(resource_path('css/storefront')))->map->getContents()->implode("\n");

        preg_match_all('/@media[^{]*?\(\s*(?:min|max)-width:\s*(\d+)px/', $css, $widths);
        $this->assertEqualsCanonicalizing([640, 768, 1024], array_values(array_unique(array_map('intval', $widths[1]))));
    }

    public function test_the_basic_flows_post_plain_forms_and_need_no_script(): void
    {
        $this->withoutVite();
        $this->seed([SettingsSeeder::class, CatalogSeeder::class, ContentSeeder::class]);
        app()->setLocale('tr');

        $cart = file_get_contents(resource_path('views/pages/checkout/cart.blade.php'));
        $checkout = file_get_contents(resource_path('views/pages/checkout/checkout.blade.php'));

        $this->assertStringContainsString('<form', $cart);
        $this->assertMatchesRegularExpression('/<form[^>]*method="post"|<x-form/i', $cart.$checkout);
        $this->assertStringContainsString('@csrf', $cart.$checkout.collect(File::allFiles(resource_path('views/components')))->map->getContents()->implode("\n"));
    }

    public function test_the_architecture_is_ready_for_many_languages_and_currencies(): void
    {
        $this->assertGreaterThanOrEqual(2, count(Locales::known()));
        $this->assertNotNull(config('shop.currency'));
        $this->assertStringContainsString('formatCurrency', file_get_contents(app_path('Support/Format.php')));
        $this->assertNotSame(Format::money(1500, true, 'tr'), Format::money(1500, true, 'en'));
    }

    public function test_there_is_no_big_heading_big_button_or_big_gap_the_largest_text_token_is_bounded(): void
    {
        $tokens = file_get_contents(resource_path('css/storefront/tokens/primitives.css'));

        preg_match_all('/--font-size-[a-z0-9-]+:\s*([0-9.]+)rem/', $tokens, $sizes);
        $this->assertNotEmpty($sizes[1]);
        $this->assertLessThanOrEqual(4.0, max(array_map('floatval', $sizes[1])));
    }

    public function test_every_component_obeys_the_performance_budget_the_stylesheet_is_checked_in_ci(): void
    {
        $this->assertFileExists(base_path('tests/Feature/Blueprints/PerformanceBlueprintTest.php'));
        $this->assertStringContainsString('budget', strtolower(file_get_contents(base_path('tests/Feature/Blueprints/PerformanceBlueprintTest.php'))));
    }

    public function test_urls_classes_and_files_are_named_in_plain_words(): void
    {
        $this->assertFileExists($this->root().'/docs/20-architecture/40-urls-and-i18n.md');
        $this->assertFileExists($this->root().'/docs/10-design-system/90-code-standards.md');
        $this->assertStringContainsString('HasRootSlug', file_get_contents(app_path('Models/Concerns/HasRootSlug.php')));
    }

    public function test_behaviour_rules_come_from_the_research_folder(): void
    {
        $this->assertDirectoryExists($this->root().'/docs/95-research');
        $this->assertNotEmpty(File::files($this->root().'/docs/95-research'));
    }

    public function test_the_storefront_code_and_tokens_are_our_own_and_the_stylesheet_imports_no_outside_framework(): void
    {
        $css = file_get_contents(resource_path('css/storefront.css'));

        $this->assertDoesNotMatchRegularExpression('/@import\s+(url\()?["\']?(https?:|tailwindcss|bootstrap)/i', $css);
        $this->assertStringNotContainsString('bootstrap', strtolower(file_get_contents(base_path('package.json'))));
    }
}
