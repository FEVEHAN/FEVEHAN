<?php

namespace Tests\Feature\Blueprints;

use App\Domain\Catalog\ProductSearch;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * docs/20-architecture/10-stack.md: the stack table, the environment table,
 * the paid packages, the Filament theme rules, the agent tools and the
 * repository split.
 */
class StackBlueprintTest extends TestCase
{
    use RefreshDatabase;

    private function composer(): array
    {
        return json_decode(file_get_contents(base_path('composer.json')), true);
    }

    private function doc(string $path): string
    {
        return file_get_contents(dirname(base_path()).'/'.$path);
    }

    private function installed(string $package): string
    {
        foreach (json_decode(file_get_contents(base_path('vendor/composer/installed.json')), true)['packages'] as $entry) {
            if ($entry['name'] === $package) {
                return $entry['version'];
            }
        }

        $this->fail($package.' is not installed');
    }

    public function test_the_foundation_is_laravel_13_on_php_85_with_filament_5_livewire_4_and_tailwind_4(): void
    {
        $this->assertStringStartsWith('v13.', $this->installed('laravel/framework'));
        $this->assertSame('8.5', PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION);
        $this->assertStringStartsWith('v5.12', $this->installed('filament/filament'));
        $this->assertStringStartsWith('4.', ltrim($this->installed('livewire/livewire'), 'v'));
        $this->assertStringContainsString('"tailwindcss": "^4', file_get_contents(base_path('package.json')));
    }

    public function test_the_storefront_is_server_rendered_blade_with_only_the_libraries_the_blueprint_allows(): void
    {
        $this->get('/')->assertOk()->assertSee('<html', false);
        $this->assertDirectoryExists(resource_path('views/pages'));

        $js = file_get_contents(base_path('package.json'));
        foreach (['"vue"', '"next"', '"typescript"', '"react"'] as $banned) {
            $this->assertStringNotContainsString($banned, $js, $banned);
        }
    }

    public function test_livewire_and_alpine_load_only_where_needed_and_the_storefront_css_has_no_tailwind_utilities(): void
    {
        $css = file_get_contents(resource_path('css/storefront.css'));
        $this->assertStringNotContainsString('@tailwind', $css);
        $this->assertStringNotContainsString('tailwindcss', $css);
        $this->assertStringContainsString('@import', file_get_contents(resource_path('css/filament/admin/theme.css')));
        $layout = file_get_contents(resource_path('views/components/layouts/store.blade.php'));
        $this->assertSame(1, substr_count($layout, '<livewire:'));
        $this->assertStringContainsString('<livewire:cart.drawer />', $layout);
        $this->assertStringNotContainsString('<livewire:', file_get_contents(resource_path('views/pages/content/about.blade.php')));
    }

    public function test_the_admin_is_filament_5_with_the_sharp_and_compact_themes_bought_from_the_filament_repository(): void
    {
        $require = $this->composer()['require'];
        $this->assertArrayHasKey('filament/sharp-theme', $require);
        $this->assertArrayHasKey('filament/compact-theme', $require);
        $repos = collect($this->composer()['repositories'])->pluck('url')->all();
        $this->assertContains('https://packages.filamentphp.com/composer', $repos);

        $provider = file_get_contents(app_path('Providers/Filament/AdminPanelProvider.php'));
        $this->assertStringContainsString('SharpThemePlugin::make()', $provider);
        $this->assertStringContainsString('CompactThemePlugin::make()', $provider);
    }

    public function test_boost_and_blueprint_are_dev_packages_and_the_three_skills_are_installed(): void
    {
        $dev = $this->composer()['require-dev'];
        $this->assertArrayHasKey('laravel/boost', $dev);
        $this->assertArrayHasKey('filament/blueprint', $dev);
        $this->assertArrayNotHasKey('filament/blueprint', $this->composer()['require']);

        foreach (['planning-filament', 'reviewing-filament-plans', 'filament-security-audit'] as $skill) {
            $this->assertFileExists(base_path(".claude/skills/{$skill}/SKILL.md"), $skill);
        }
        $this->assertStringContainsString('skills', file_get_contents(base_path('boost.json')));
    }

    public function test_the_asset_entries_are_the_storefront_css_the_report_css_the_storefront_script_and_the_on_demand_modules(): void
    {
        $vite = file_get_contents(base_path('vite.config.js'));
        foreach (['resources/css/storefront.css', 'resources/css/filament/admin/reports.css', 'resources/js/storefront.js', 'resources/js/modules/', 'resources/css/filament/admin/theme.css'] as $entry) {
            $this->assertStringContainsString($entry, $vite, $entry);
        }
        $this->assertStringContainsString('data-module-urls', file_get_contents(app_path('Providers/ViewServiceProvider.php')));
        $this->assertStringContainsString('90-code-standards.md', $this->doc('docs/20-architecture/10-stack.md'));
    }

    public function test_the_queue_runs_on_redis_with_horizon_for_the_administrator_and_falls_back_to_the_database_queue(): void
    {
        $this->assertSame('database', config('queue.connections.database.driver'));
        $this->assertTrue(Gate::has('viewHorizon'));
        $this->assertTrue(Gate::forUser(User::factory()->admin()->create())->allows('viewHorizon'));
        $this->assertFalse(Gate::forUser(User::factory()->admin()->create(['role' => UserRole::Support]))->allows('viewHorizon'));
        $this->assertFalse(Gate::forUser(User::factory()->create())->allows('viewHorizon'));

        $provider = file_get_contents(app_path('Providers/Filament/AdminPanelProvider.php'));
        $this->assertStringContainsString("__('Kuyruk (Horizon)')", $provider);
        $this->assertStringContainsString("config('queue.default') === 'redis'", $provider);
        $this->assertSame('horizon', config('horizon.path'));
    }

    public function test_the_horizon_worker_tries_three_times_with_a_120_second_limit_and_256_mb(): void
    {
        $worker = config('horizon.defaults.supervisor-1');

        $this->assertSame(3, $worker['tries']);
        $this->assertSame(120, $worker['timeout']);
        $this->assertSame(256, $worker['memory']);
    }

    public function test_redis_is_spoken_by_phpredis_and_search_is_meilisearch_in_production_and_database_locally_with_typos_off(): void
    {
        $env = file_get_contents(base_path('.env.example'));
        $this->assertStringContainsString('REDIS_CLIENT=phpredis', $env);
        foreach (['SCOUT_DRIVER=', 'MEILISEARCH_HOST=', 'MEILISEARCH_KEY=', 'SCOUT_QUEUE='] as $key) {
            $this->assertStringContainsString($key, $env, $key);
        }
        $this->assertFalse(config('scout.meilisearch.index-settings.'.Product::class.'.typoTolerance.enabled'));

        $docs = $this->doc('docs/20-architecture/10-stack.md');
        $this->assertStringContainsString('scout:sync-index-settings', $docs);
        $this->assertTrue(class_exists(ProductSearch::class) || class_exists(\App\Domain\Product\ProductSearch::class));
    }

    public function test_live_support_broadcasts_over_reverb_or_polls_every_ten_seconds_and_web_push_is_keyed_by_webpush_variables(): void
    {
        $env = file_get_contents(base_path('.env.example'));
        $this->assertStringContainsString('BROADCAST_CONNECTION=', $env);
        $this->assertStringContainsString('reverb:start', $env);
        $this->assertStringContainsString('ten seconds', $env);
        foreach (['WEBPUSH_SUBJECT', 'WEBPUSH_PUBLIC_KEY', 'WEBPUSH_PRIVATE_KEY'] as $key) {
            $this->assertStringContainsString($key, $env, $key);
        }
        $this->assertArrayHasKey('laravel/reverb', $this->composer()['require']);
    }

    public function test_the_three_paid_packages_come_from_one_composer_repository_and_no_licence_key_is_written_anywhere(): void
    {
        $this->assertFileDoesNotExist(base_path('auth.json'));
        $this->assertStringContainsString('/auth.json', file_get_contents(base_path('.gitignore')));
        $this->assertStringContainsString('COMPOSER_AUTH', $this->doc('docs/20-architecture/10-stack.md'));

        foreach ([base_path('composer.json'), base_path('.env.example'), base_path('composer.lock')] as $file) {
            $this->assertDoesNotMatchRegularExpression('/"(http-basic|password)"\s*:/', file_get_contents($file), $file);
        }
        foreach (glob(dirname(base_path()).'/docs/20-architecture/*.md') as $file) {
            $this->assertDoesNotMatchRegularExpression('/[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}/', file_get_contents($file), $file);
        }
    }

    public function test_the_panel_uses_forest_for_primary_and_stone_for_gray_and_the_theme_css_keeps_its_import_order(): void
    {
        $provider = file_get_contents(app_path('Providers/Filament/AdminPanelProvider.php'));
        $this->assertStringContainsString("'primary' => self::FOREST", $provider);
        $this->assertStringContainsString("'gray' => self::STONE", $provider);

        $css = file_get_contents(resource_path('css/filament/admin/theme.css'));
        preg_match_all("/^@(?:import|source) '([^']+)'/m", $css, $lines);
        $this->assertSame(['filament/sharp-theme/resources/css/layers.css', 'filament/filament/resources/css/theme.css', 'filament/sharp-theme/resources/css/theme.css', 'filament/compact-theme/resources/css/theme.css'], array_map(fn (string $line): string => substr($line, strpos($line, 'vendor/') + 7), array_slice($lines[1], 0, 4)));
        $this->assertStringContainsString('@source', $css);
        $this->assertStringNotContainsString('storefront', preg_replace('#/\\*.*?\\*/#s', '', $css));
    }

    public function test_no_theme_setting_is_written_and_the_phone_keeps_filament_spacing(): void
    {
        $css = preg_replace('#/\*.*?\*/#s', '', file_get_contents(resource_path('css/filament/admin/theme.css')));
        $css = preg_replace('#^@import.*$#m', '', $css);

        $this->assertStringNotContainsString('--sharp-theme-radius:', $css);
        $this->assertDoesNotMatchRegularExpression('/--compact-theme-[a-z-]+\\s*:/', $css);
        $this->assertStringContainsString('Telefonda Filament', $this->doc('docs/20-architecture/10-stack.md'));
    }

    public function test_the_sharp_table_lines_are_not_combined_with_striped_tables(): void
    {
        $hits = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Filament'))) as $file) {
            if ($file->isFile() && str_contains(file_get_contents($file->getPathname()), '->striped()')) {
                $hits[] = $file->getFilename();
            }
        }

        $this->assertSame([], $hits);
    }

    public function test_the_panel_settings_are_applied_pagination_25_hidden_secondary_columns_mono_ids_compact_repeaters_full_width_and_a_collapsible_sidebar_without_the_topbar(): void
    {
        $provider = file_get_contents(app_path('Providers/Filament/AdminPanelProvider.php'));

        foreach (['defaultPaginationPageOption(25)', 'maxContentWidth(Width::Full)', 'sidebarCollapsibleOnDesktop()', 'topbar(false)'] as $setting) {
            $this->assertStringContainsString($setting, $provider, $setting);
        }
        $tables = collect(File::allFiles(app_path('Filament')))->map->getContents()->implode("\n");
        foreach (['isToggledHiddenByDefault: true', 'FontFamily::Mono', '->compact()'] as $setting) {
            $this->assertStringContainsString($setting, $tables, $setting);
        }
    }

    public function test_the_panel_icons_are_heroicons_and_no_extra_icon_package_is_installed(): void
    {
        $require = array_keys($this->composer()['require']);

        $this->assertSame([], array_values(array_filter($require, fn (string $name): bool => str_contains($name, 'blade-icons') || str_contains($name, 'fontawesome'))));
        $this->assertStringContainsString('Heroicon::', file_get_contents(app_path('Filament/Pages/SettingsRules.php')));
    }

    public function test_the_filament_workflow_and_its_reports_live_in_the_docs_folder_and_never_inside_the_laravel_project(): void
    {
        $this->assertFileExists(dirname(base_path()).'/docs/40-blueprints/orders.md');
        $this->assertFileExists(dirname(base_path()).'/docs/40-blueprints/security-audit.md');
        $this->assertDirectoryDoesNotExist(base_path('blueprints'));
        $this->assertFileDoesNotExist(base_path('SECURITY_AUDIT.md'));
        $this->assertFileExists(base_path('.claude/skills/filament-security-audit/SKILL.md'));
        $this->assertFileExists(base_path('.claude/skills/reviewing-filament-plans/SKILL.md'));
    }

    public function test_boost_tools_are_read_from_not_guessed_and_the_agent_files_stay_out_of_the_repository(): void
    {
        $this->assertFileExists(base_path('.mcp.json'));
        $this->assertStringContainsString('boost', file_get_contents(base_path('.mcp.json')));

        $result = Process::path(base_path())->run('git check-ignore CLAUDE.md AGENTS.md .claude .mcp.json boost.json');
        $this->assertSame(['CLAUDE.md', 'AGENTS.md', '.claude', '.mcp.json', 'boost.json'], array_values(array_filter(explode("\n", trim($result->output())))));
    }

    public function test_only_the_laravel_project_goes_to_the_repository_and_the_docs_and_design_system_stay_above_it(): void
    {
        $this->assertDirectoryExists(base_path('.git'));
        $this->assertDirectoryDoesNotExist(base_path('docs'));
        $this->assertDirectoryDoesNotExist(base_path('design-system'));
        $this->assertDirectoryExists(dirname(base_path()).'/docs');
        $this->assertDirectoryExists(dirname(base_path()).'/design-system');
    }

    public function test_money_is_an_integer_in_kurus_and_readable_identifiers_never_show_a_uuid_in_the_url(): void
    {
        $migration = file_get_contents(database_path('migrations/2026_12_18_100200_create_order_tables.php'));
        $this->assertStringContainsString("unsignedInteger('subtotal')", $migration);
        $this->assertDoesNotMatchRegularExpression('/\$table->(float|double|decimal)\(\'(?!points_rate)/', $migration);

        $order = Order::factory()->create();
        $this->assertMatchesRegularExpression('/^ORD-\d{4}-\d{6}$/', $order->number);
        $this->assertSame('number', $order->getRouteKeyName());
        $this->assertStringContainsString("Route::get('{slug}/{child?}'", file_get_contents(base_path('routes/web.php')));
    }
}
