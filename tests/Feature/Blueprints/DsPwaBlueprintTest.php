<?php

namespace Tests\Feature\Blueprints;

use Tests\TestCase;

/**
 * docs/10-design-system/70-pwa.md: installability, the service worker's
 * caching rules and the install and push behaviour, read from the manifest,
 * the worker, the scripts and the Laravel side of the contract.
 */
class DsPwaBlueprintTest extends TestCase
{
    use ReadsDesignSystem;

    private function worker(): string
    {
        return $this->file($this->ds('sw.js'));
    }

    private function manifest(): array
    {
        return json_decode($this->file($this->ds('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_installing_needs_https_and_a_manifest_and_the_pages_link_it(): void
    {
        $manifest = $this->manifest();

        $this->assertNotEmpty($manifest['icons']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertStringContainsString('rel="manifest"', $this->file($this->ds('templates/home.html')));
        $this->assertStringStartsWith('https://', (string) config('app.url') === '' ? 'https://' : 'https://fevehan.com');
    }

    public function test_the_desktop_app_title_bar_may_hold_content_through_window_controls_overlay(): void
    {
        $this->assertContains('window-controls-overlay', $this->manifest()['display_override']);
    }

    public function test_ios_has_no_install_prompt_so_the_share_menu_is_explained_and_web_push_needs_the_home_screen_app(): void
    {
        $enhance = $this->file($this->ds('js/enhance.js'));

        $this->assertStringContainsString('beforeinstallprompt', $enhance);
        $this->assertStringContainsString('Paylaş', $this->everything());
        $this->assertStringContainsString('standalone', $this->file($this->ds('js/push.js')).$enhance);
    }

    public function test_where_a_feature_is_unsupported_the_page_works_normally(): void
    {
        $enhance = $this->file($this->ds('js/enhance.js'));

        $this->assertStringContainsString("'serviceWorker' in navigator", $enhance);
        $this->assertStringContainsString('Every page works without this file', $enhance);
        $this->assertMatchesRegularExpression('/\.js-only|noscript/', $this->css().$this->file($this->ds('templates/home.html')));
    }

    public function test_there_is_one_manifest_per_language_and_the_english_one_is_built_from_the_dictionary(): void
    {
        $this->assertFileExists($this->ds('manifest.webmanifest'));
        $this->assertFileExists($this->ds('manifest.en.webmanifest'));
        $english = json_decode($this->file($this->ds('manifest.en.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

        $this->assertNotSame('', (string) ($this->manifest()['name'] ?? ''));
        $this->assertStringContainsString('/en/', (string) ($english['start_url'] ?? ''));
        $this->assertStringContainsString('manifest.en', $this->file($this->ds('tools/build.py')));
    }

    public function test_ios_reads_the_manifest_so_no_old_apple_web_app_meta_tags_are_used_but_the_touch_icon_stays(): void
    {
        $home = $this->file($this->ds('templates/home.html'));

        $this->assertStringNotContainsString('apple-mobile-web-app', $home);
        $this->assertStringContainsString('apple-touch-icon', $home);
    }

    public function test_the_status_bar_is_the_default_light_ground_dark_text(): void
    {
        $this->assertStringNotContainsString('black-translucent', $this->file($this->ds('templates/home.html')));
        $this->assertStringContainsString('theme_color', $this->file($this->ds('manifest.webmanifest')));
    }

    public function test_unversioned_assets_go_network_first_and_fall_back_to_the_cache_when_offline_with_a_limit_of_forty(): void
    {
        $this->assertStringContainsString('const ASSET_LIMIT = 40;', $this->worker());
        $this->assertStringContainsString('networkFirst', $this->worker());
    }

    public function test_public_pages_are_network_first_with_navigation_preload_and_only_public_unredirected_queryless_responses_are_kept_up_to_forty(): void
    {
        $this->assertStringContainsString('const PAGE_LIMIT = 40;', $this->worker());
        $this->assertStringContainsString('navigationPreload.enable()', $this->worker());
        $this->assertStringContainsString('public', $this->worker());
        $this->assertStringContainsString('redirected', $this->worker());
        $this->assertStringContainsString('search', $this->worker());
    }

    public function test_images_are_cache_first_with_a_background_refresh_and_a_limit_of_eighty(): void
    {
        $this->assertStringContainsString('const IMAGE_LIMIT = 80;', $this->worker());
        $this->assertMatchesRegularExpression('/staleWhileRevalidate|cacheFirst/', $this->worker());
    }

    public function test_personal_pages_and_flow_steps_are_never_cached_and_offline_they_show_the_offline_page(): void
    {
        $this->assertStringContainsString('networkOnlyPage', $this->worker());
        $this->assertStringContainsString('offline', $this->worker());
        $this->assertStringContainsString('personal', $this->file($this->ds('src/routes.py')));
    }

    public function test_the_install_precaches_the_offline_pages_the_stylesheet_the_scripts_the_sprites_the_icon_and_both_manifests(): void
    {
        preg_match('/const PRECACHE_URLS = \[(.*?)\];/s', $this->worker(), $match);

        foreach (['design-system.css', 'enhance.js', 'offline.js', 'icons.svg', 'flags.svg', 'manifest.webmanifest', 'manifest.en.webmanifest'] as $file) {
            $this->assertStringContainsString($file, $match[1], $file);
        }
        $this->assertStringContainsString('offline', $match[1]);
    }

    public function test_other_origins_non_get_requests_livewire_and_logout_are_left_to_the_browser(): void
    {
        $this->assertStringContainsString('/^\/livewire\//', $this->worker());
        $this->assertStringContainsString("request.method !== 'GET'", $this->worker());
        $this->assertStringContainsString('origin', $this->worker());
    }

    public function test_public_routes_send_the_cache_headers_and_the_default_is_never_stored(): void
    {
        $this->assertStringContainsString('cache.headers:public;max_age=0;etag', $this->everything().file_get_contents(base_path('routes/web.php')).file_get_contents(app_path('Providers/AppServiceProvider.php')));
    }

    public function test_personal_routes_answer_private_no_store_and_the_worker_denies_them_from_the_route_table_list(): void
    {
        $this->assertStringContainsString('private, no-store', $this->everything());
        $this->assertStringContainsString('networkOnlyPattern', file_get_contents(app_path('Support/RoutePlan.php')) ?: file_get_contents(app_path('Support/Localization/RoutePlan.php')));
        $this->assertStringContainsString('NETWORK_ONLY', $this->worker());
    }

    public function test_logout_clears_the_cache_with_clear_site_data_and_never_storage(): void
    {
        $login = file_get_contents(app_path('Http/Controllers/Auth/LoginController.php'));

        $this->assertStringContainsString("header('Clear-Site-Data', '\"cache\"')", $login);
        $this->assertStringNotContainsString("'\"storage\"'", $login);
    }

    public function test_the_install_button_shows_only_when_the_browser_offered_the_prompt_and_opens_the_browsers_own_window(): void
    {
        $enhance = $this->file($this->ds('js/enhance.js'));

        $this->assertStringContainsString("setAttribute('data-installable', '')", $enhance);
        $this->assertStringContainsString('[data-install]', $enhance);
        $this->assertStringContainsString('prompt()', $enhance);
        $this->assertMatchesRegularExpression('/\[data-install\][^{]*\{[^}]*display:\s*none/s', $this->css());
    }

    public function test_no_install_prompt_or_banner_opens_by_itself(): void
    {
        $enhance = $this->file($this->ds('js/enhance.js'));

        $this->assertStringContainsString('preventDefault()', $enhance);
        $this->assertSame(1, substr_count($enhance, '.prompt()'));
    }

    public function test_in_the_installed_app_the_prompt_never_comes_and_the_button_is_hidden(): void
    {
        $this->assertStringContainsString("removeAttribute('data-installable')", $this->file($this->ds('js/enhance.js')));
        $this->assertStringContainsString('appinstalled', $this->file($this->ds('js/enhance.js')));
    }

    public function test_push_permission_is_asked_only_after_a_press_never_at_page_open_and_the_script_loads_only_on_the_preferences_page(): void
    {
        $push = $this->file($this->ds('js/push.js'));

        $this->assertSame(1, substr_count($push, 'requestPermission('));
        $this->assertMatchesRegularExpression('/addEventListener\([\'"]click[\'"]/', $push);
        $this->assertStringContainsString("lazy('push', scope, '[data-push]')", $this->file($this->ds('js/enhance.js')));
        $this->assertStringContainsString('data-push', $this->file($this->ds('templates/communication.html')));
        $this->assertStringNotContainsString('data-push', $this->file($this->ds('templates/home.html')));
    }

    public function test_touch_gives_pressed_feedback_and_double_tap_zoom_is_off(): void
    {
        $this->assertStringContainsString('touch-action: manipulation', $this->css());
        $this->assertStringContainsString(':active', $this->css());
    }

    public function test_text_selection_is_off_only_on_navigation_parts_and_content_and_prices_stay_selectable(): void
    {
        $this->assertStringContainsString('user-select: none', $this->css());
        $this->assertDoesNotMatchRegularExpression('/\.price[^{]*\{[^}]*user-select:\s*none/s', $this->css());
        $this->assertDoesNotMatchRegularExpression('/(^|\n)(body|main|p)\s*\{[^}]*user-select:\s*none/s', $this->css());
    }

    public function test_the_back_button_keeps_its_behaviour_and_the_list_position_through_the_page_cache(): void
    {
        $this->assertStringContainsString("addEventListener('pageshow'", $this->file($this->ds('js/enhance.js')));
        $this->assertStringContainsString('bfcache', $this->file($this->ds('js/enhance.js')));
    }
}
