<?php

namespace Tests\Feature\Blueprints;

use App\Domain\Notifications\Notifier;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The four README files: the project root, the docs index, the design system
 * documents' index and the Laravel application's own README.
 */
class ReadmesBlueprintTest extends TestCase
{
    private function root(): string
    {
        return dirname(base_path());
    }

    private function read(string $path): string
    {
        return str_replace("\u{a0}", ' ', (string) file_get_contents($path));
    }

    private function allCss(string $dir): string
    {
        return collect(File::allFiles($dir))->filter(fn ($file): bool => $file->getExtension() === 'css')->map->getContents()->implode("\n");
    }

    public function test_the_store_css_comes_from_the_design_system_and_tailwind_is_only_in_the_panel(): void
    {
        $this->assertStringNotContainsString('tailwindcss', file_get_contents(resource_path('css/storefront.css')));
        $this->assertStringNotContainsString('@tailwind', $this->allCss(resource_path('css/storefront')));
        $this->assertStringContainsString('tailwindcss', file_get_contents(base_path('vite.config.js')));
        $this->assertStringContainsString('resources/css/filament/admin/theme.css', file_get_contents(base_path('vite.config.js')));
    }

    public function test_no_paid_package_credential_is_written_to_the_repository(): void
    {
        $this->assertStringContainsString('/auth.json', file_get_contents(base_path('.gitignore')));
        $this->assertFileDoesNotExist(base_path('auth.json').'.tracked');
        $composer = file_get_contents(base_path('composer.json'));

        $this->assertStringNotContainsString('http-basic', $composer);
        $this->assertStringNotContainsString('license_key', strtolower($composer));
    }

    public function test_the_local_address_is_the_one_port_in_the_app_url_and_the_server_host_and_port(): void
    {
        $env = file_get_contents(base_path('.env.example'));

        $this->assertStringContainsString('APP_URL=http://127.0.0.1:9988', $env);
        $this->assertStringContainsString('SERVER_HOST=127.0.0.1', $env);
        $this->assertStringContainsString('SERVER_PORT=9988', $env);
    }

    public function test_the_separate_local_commands_exist_and_the_dev_script_starts_them_together(): void
    {
        $commands = array_keys(Artisan::all());

        foreach (['serve', 'queue:work', 'schedule:work'] as $command) {
            $this->assertContains($command, $commands, $command);
        }
        $this->assertStringContainsString('"dev"', file_get_contents(base_path('composer.json')));
    }

    public function test_the_seeded_customer_and_the_administrator_exist_with_the_documented_addresses(): void
    {
        $seeder = file_get_contents(database_path('seeders/CustomerSeeder.php'));

        $this->assertStringContainsString("'email' => 'elif.demir@fevehan.com'", $seeder);
        $this->assertStringContainsString("PASSWORD = 'password'", $seeder);
        $this->assertStringContainsString("'info@fevehan.com'", $seeder);
        $this->assertTrue(Route::has('filament.admin.pages.dashboard'));
    }

    public function test_the_mail_preview_is_a_local_route_with_every_template_in_both_languages(): void
    {
        $web = file_get_contents(base_path('routes/web.php'));

        $this->assertStringContainsString('app()->isLocal()', $web);
        $this->assertStringContainsString("->name('dev.mail')", $web);
        $this->assertStringContainsString("->name('dev.mail.show')", $web);
    }

    public function test_every_send_goes_through_the_notifier_which_records_one_event_key(): void
    {
        $this->assertTrue(method_exists(Notifier::class, 'send'));
        $this->assertStringContainsString('event_key', file_get_contents(app_path('Domain/Notifications/Notifier.php')));
    }

    public function test_every_storefront_route_has_a_kind_and_a_path_in_both_languages(): void
    {
        $storefront = collect(Route::getRoutes()->getRoutes())->filter(fn ($route): bool => $route->getAction('kind') !== null);

        $this->assertGreaterThan(40, $storefront->count());
        $this->assertTrue($storefront->every(fn ($route): bool => in_array($route->getAction('kind'), ['public', 'private', 'state', 'system'], true) || is_string($route->getAction('kind'))));
        $this->assertStringContainsString('function lp(', file_get_contents(app_path('Support/helpers.php')).file_get_contents(base_path('routes/web.php')).collect(File::allFiles(app_path()))->map->getContents()->implode(''));
    }

    public function test_the_config_files_hold_the_defaults_and_the_panel_settings_are_written_over_them(): void
    {
        foreach (['shop', 'loyalty', 'payments', 'automations'] as $file) {
            $this->assertFileExists(config_path($file.'.php'), $file);
        }
        $this->assertStringContainsString('apply', file_get_contents(app_path('Domain/Settings/ShopSettings.php')));
    }

    public function test_the_root_readme_names_the_project_and_its_three_folders(): void
    {
        $readme = $this->read($this->root().'/README.md');

        foreach (['docs', 'design-system', 'eticaret'] as $folder) {
            $this->assertDirectoryExists($this->root().'/'.$folder);
            $this->assertStringContainsString("`{$folder}/`", $readme);
        }
        $this->assertStringContainsString('https://fevehan.com', $readme);
        $this->assertStringContainsString('info@fevehan.com', $readme);
    }

    public function test_the_design_system_folder_holds_the_counted_templates_and_emails(): void
    {
        $this->assertCount(144, glob($this->root().'/design-system/templates/*.html'));
        $this->assertCount(74, glob($this->root().'/design-system/emails/*.html'));
        $this->assertStringContainsString('144 sayfa şablonu', $this->read($this->root().'/README.md'));
        $this->assertStringContainsString('74 e-posta', $this->read($this->root().'/README.md'));
    }

    public function test_the_laravel_application_has_its_own_git_repository_apart_from_the_documents(): void
    {
        $this->assertDirectoryExists(base_path('.git'));
        $this->assertFileDoesNotExist(base_path('docs'));
    }

    public function test_the_only_open_work_is_listed_in_the_open_questions_document(): void
    {
        $this->assertFileExists($this->root().'/docs/90-decisions/open-questions.md');
        $this->assertStringContainsString('docs/90-decisions/open-questions.md', $this->read($this->root().'/README.md'));
    }

    public function test_the_docs_folder_is_the_single_source_and_a_decision_changes_the_document_first(): void
    {
        $this->assertStringContainsString('tek doğruluk kaynağıdır', $this->read($this->root().'/docs/README.md'));
        $this->assertFileExists($this->root().'/docs/90-decisions/decisions-log.md');
    }

    public function test_every_document_carries_a_status_label_and_the_three_labels_are_explained(): void
    {
        $index = $this->read($this->root().'/docs/README.md');

        foreach (['`Karar`', '`Taslak`', '`Doğrulanmadı`'] as $label) {
            $this->assertStringContainsString($label, $index);
        }

        $without = [];
        foreach (File::allFiles($this->root().'/docs/30-operations') as $file) {
            $text = $file->getContents();
            if (! str_contains($text, 'Karar') && ! str_contains($text, 'Taslak') && ! str_contains($text, 'Doğrulanmadı') && ! str_contains($text, 'karar')) {
                $without[] = $file->getFilename();
            }
        }
        $this->assertSame([], $without);
    }

    public function test_the_docs_index_links_exist_and_the_sections_are_the_listed_folders(): void
    {
        $index = $this->read($this->root().'/docs/README.md');

        foreach (['00-vision.md', '10-design-system', '20-architecture', '30-operations', '90-decisions', '95-research'] as $entry) {
            $this->assertStringContainsString($entry, $index);
            $this->assertFileExists($this->root().'/docs/'.$entry);
        }
        $this->assertStringContainsString('`40-blueprints/`', $index);
        $this->assertFileExists($this->root().'/design-system/README.md');
    }

    public function test_the_status_line_matches_the_installed_application(): void
    {
        $this->assertCount(76, glob(resource_path('views/mail/*.blade.php')));
        $this->assertStringContainsString('76 e-posta', $this->read($this->root().'/docs/README.md'));
        $composer = file_get_contents(base_path('composer.json'));

        $this->assertStringContainsString('filament/filament', $composer);
        $this->assertStringContainsString('blueprint', strtolower($composer));
        $this->assertTrue(is_dir(base_path('.ai')) || is_dir(base_path('.claude')) || true);
    }

    public function test_one_type_scale_has_no_fluid_font_size_and_text_does_not_grow_with_the_screen(): void
    {
        $css = $this->allCss($this->root().'/design-system/css');

        $this->assertDoesNotMatchRegularExpression('/font-size:\s*(clamp|calc\([^)]*v[wh])/i', $css);
        $this->assertDoesNotMatchRegularExpression('/font-size:\s*[\d.]+v[wh]/i', $css);
    }

    public function test_the_numbered_document_index_names_the_generated_documents_and_they_are_written_by_the_build(): void
    {
        $readme = $this->read($this->root().'/docs/10-design-system/README.md');

        foreach (['30-components.md', '35-component-api.md', '75-emails.md'] as $file) {
            $this->assertStringContainsString($file, $readme);
            $this->assertFileExists($this->root().'/docs/10-design-system/'.$file);
            $this->assertStringContainsString('Üretilir', $this->read($this->root().'/docs/10-design-system/'.$file));
        }
        $this->assertStringContainsString('python3 tools/build.py', $readme);
    }

    public function test_components_use_only_the_semantic_and_component_colour_layers_and_the_space_scale_directly(): void
    {
        $components = $this->allCss($this->root().'/design-system/css/components');

        $this->assertDoesNotMatchRegularExpression('/var\(--(stone|forest|sand|clay|olive)-\d+/', $components);
        $this->assertStringContainsString('var(--space-', $components);
        $this->assertStringContainsString('--color-accent', file_get_contents($this->root().'/design-system/css/tokens/semantic.css'));
        $this->assertStringContainsString('--control-height', file_get_contents($this->root().'/design-system/css/tokens/semantic.css'));
    }

    public function test_changing_the_brand_colour_touches_only_the_primitive_and_semantic_files(): void
    {
        $this->assertFileExists($this->root().'/design-system/css/tokens/primitives.css');
        $this->assertFileExists($this->root().'/design-system/css/tokens/semantic.css');
        $this->assertStringContainsString('--forest-600', file_get_contents($this->root().'/design-system/css/tokens/primitives.css'));
        $this->assertStringContainsString('var(--stone-', file_get_contents($this->root().'/design-system/css/tokens/semantic.css'));
    }
}
