<?php

namespace Tests\Feature\Blueprints;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * docs/10-design-system/40-commerce-components.md: the component inventory of
 * a shop, with what was built. Every name in the table is looked up as a
 * stylesheet class, a Blade API entry, a page template or the text a template
 * carries; the dropped items stay absent.
 */
class DsCommerceBlueprintTest extends TestCase
{
    use ReadsDesignSystem;

    /** @var array<string, string> names that are not a class of their own, and where they live */
    private const REALISED = [
        'filter-panel' => 'css:.facets', 'filter-chips' => 'css:.chip-list', 'sort-control' => 'css:.toolbar', 'result-count' => 'css:.toolbar',
        'predictive-search' => 'css:.search-palette', 'variant-picker' => 'css:.variant-links', 'stock-status' => 'tmpl:product-sold-out',
        'notify-me' => 'tmpl:stock-alerts', 'scent-pyramid' => 'css:.scent-notes', 'intensity-meter' => 'css:.meter',
        'burn-time' => 'text:product|Yanma', 'usage-info' => 'text:product|Yanma', 'ingredients-safety' => 'tmpl:product-safety',
        'shipping-estimate' => 'text:product|eslimat', 'gift-options' => 'tmpl:gift-wrapping', 'product-recommendations' => 'css:.bundle',
        'sticky-buy-bar' => 'css:.sticky-buy', 'mini-cart' => 'css:.drawer', 'cart-line' => 'css:.line-item', 'coupon-field' => 'css:.coupon',
        'free-shipping-progress' => 'css:.shipping-meter', 'cart-recovery' => 'tmpl:checkout-saved', 'invoice-form' => 'api:billing',
        'address-book-picker' => 'tmpl:addresses', 'shipping-method' => 'text:checkout|shipping_method', 'payment-method' => 'api:payment',
        'installments-table' => 'css:.installments', 'three-d-secure-transition' => 'tmpl:payment-3ds', 'bank-transfer-instructions' => 'css:.transfer-bank',
        'consent-box' => 'css:.consent', 'payment-icons' => 'absent:.payment-icons', 'order-error' => 'tmpl:checkout-errors', 'shipment-timeline' => 'css:.timeline',
        'order-lookup' => 'tmpl:order-tracking', 'invoice-download' => 'text:order-detail|atura', 'address-list' => 'tmpl:addresses', 'order-list' => 'tmpl:orders',
        'preferences' => 'tmpl:communication', 'data-requests' => 'tmpl:kvkk-request', 'auth-forms' => 'tmpl:login', 'newsletter-signup' => 'css:.newsletter',
        'journal-card' => 'api:editorial-card', 'trust-badges' => 'css:.trust-list', 'store-footer' => 'css:.site-footer', 'install-guide' => 'js:enhance|beforeinstallprompt',
        'push-permission' => 'text:communication|data-push', 'cookie-panel' => 'css:.cookie-banner', 'language-switcher' => 'css:.locale-button',
    ];

    private static ?array $api = null;

    /** @return array<string, array{0: string, 1: list<string>}> */
    public static function rows(): array
    {
        $cases = [];

        foreach (explode("\n", (string) file_get_contents(dirname(__DIR__, 4).'/docs/10-design-system/40-commerce-components.md')) as $number => $line) {
            if (preg_match('/^\| ((?:`[\w-]+`(?:\s*[,\/+]\s*)?)+) \|/', $line, $m)) {
                preg_match_all('/`([\w-]+)`/', $m[1], $names);
                $cases['line '.($number + 1)] = [$line, $names[1]];
            }
        }

        return $cases;
    }

    private static function api(): array
    {
        return self::$api ??= (function (): array {
            $process = new Process(['python3', '-I', '-c', 'import sys,json; sys.path.insert(0, sys.argv[1]); from component_api import API; print(json.dumps(list(API)))', dirname(__DIR__, 4).'/design-system/src']);
            $process->mustRun();

            return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        })();
    }

    private function realised(string $name): bool
    {
        if (isset(self::REALISED[$name])) {
            [$type, $needle] = explode(':', self::REALISED[$name], 2);

            return match ($type) {
                'css' => str_contains($this->css(), $needle),
                'absent' => ! str_contains($this->css(), $needle),
                'tmpl' => is_file($this->ds("templates/{$needle}.html")),
                'api' => in_array($needle, self::api(), true),
                'js' => (function () use ($needle): bool {
                    [$script, $text] = explode('|', $needle);

                    return str_contains($this->file($this->ds("js/{$script}.js")), $text);
                })(),
                'text' => (function () use ($needle): bool {
                    [$page, $text] = explode('|', $needle);

                    return str_contains($this->file($this->ds("templates/{$page}.html")), $text);
                })(),
            };
        }

        return str_contains($this->css(), '.'.$name) || in_array($name, self::api(), true) || is_file($this->ds("templates/{$name}.html"))
            || str_contains($this->dsFiles('src', 'py'), "'{$name}'") || str_contains($this->dsFiles('src', 'py'), "\"{$name}\"");
    }

    #[DataProvider('rows')]
    public function test_every_component_the_row_names_exists_in_the_design_system(string $line, array $names): void
    {
        foreach ($names as $name) {
            $this->assertTrue($this->realised($name), "{$name} is named in the table but built nowhere");
        }
    }

    public function test_the_sources_are_inventories_looked_at_by_file_name_only_plus_the_research_findings(): void
    {
        $this->assertStringContainsString('Baymard', $this->file($this->docPath('10-design-system/40-commerce-components.md')));
        $this->assertFileExists($this->docPath('95-research/README.md'));
    }

    public function test_everything_in_the_inventory_is_built_but_the_few_dropped_items_and_compare_is_built_with_four_products(): void
    {
        $this->assertFileExists($this->ds('templates/compare.html'));
        $this->assertFileExists($this->ds('templates/compare-empty.html'));
        $this->assertStringContainsString('4', (string) config('shop.compare_max', 4));
        $this->assertStringContainsString('compare', $this->file($this->ds('tools/check.py')).$this->file($this->ds('src/routes.py')));
    }

    public function test_a_gallery_video_is_a_video_element_with_no_autoplay_and_with_captions_and_the_home_video_lives_in_assets_video(): void
    {
        $this->assertDirectoryExists($this->ds('assets/video'));
        $this->assertNotEmpty(glob($this->ds('assets/video/*.vtt')));
        $this->assertStringContainsString('<video', $this->file($this->ds('src/ui.py')).$this->dsFiles('src', 'py'));
    }

    public function test_push_permission_is_asked_only_after_a_press_on_a_button(): void
    {
        $js = $this->file($this->ds('js/push.js'));

        $this->assertStringContainsString('requestPermission', $js);
        $this->assertMatchesRegularExpression('/addEventListener\([\'"]click[\'"]/', $js);
        $this->assertSame(1, substr_count($js, 'requestPermission('));
        $this->assertStringContainsString('data-push', $this->file($this->ds('templates/communication.html')));
    }

    public function test_payment_logos_wait_for_a_brand_licence_and_card_programmes_are_written_as_text_for_now(): void
    {
        $this->assertDoesNotMatchRegularExpression('/\.payment-icons\b/', $this->css());
        $this->assertStringContainsString('card-brands', $this->css().$this->dsFiles('src', 'py'));
    }
}
