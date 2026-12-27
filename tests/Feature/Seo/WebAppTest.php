<?php

namespace Tests\Feature\Seo;

use App\Filament\Pages\SettingsLanguages;
use App\Models\Setting;
use App\Support\Localization\Locales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\TestCase;

/**
 * /sw.js and the web app manifests (App\Domain\Seo\WebApp): built when they
 * are asked for, from the build and the languages that are on; nothing is
 * written into public/.
 */
class WebAppTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase, RequestsSlashAddresses;

    private function version(string $worker): string
    {
        $this->assertSame(1, preg_match("/^const VERSION = '([0-9a-f]{10})';$/m", $worker, $match));

        return $match[1];
    }

    public function test_the_worker_holds_the_offline_page_and_the_manifest_of_each_language_that_is_on(): void
    {
        $response = $this->get('/sw.js');

        $response->assertOk()
            ->assertHeader('Content-Type', 'text/javascript; charset=utf-8')
            ->assertHeader('Cache-Control', 'max-age=0, public');

        $worker = $response->getContent();

        $this->assertStringNotContainsString('__', $worker, 'no placeholder of the template is left');
        $this->assertStringContainsString("const OFFLINE_URL = '/cevrimdisi/';", $worker);
        $this->assertStringContainsString('const OFFLINE_URLS = {"en":"/en/offline/"};', $worker);

        foreach (['/cevrimdisi/', '/en/offline/', '/js/offline.js', '/manifest.webmanifest', '/manifest.en.webmanifest'] as $url) {
            $this->assertStringContainsString("  '{$url}',", $worker);
        }

        $this->assertMatchesRegularExpression("#  '/build/assets/storefront-[A-Za-z0-9_-]{8}\.css',#", $worker);
        $this->assertMatchesRegularExpression("#  '/build/assets/storefront-[A-Za-z0-9_-]{8}\.js',#", $worker);
        $this->assertStringContainsString('en\/cart', $worker, 'the private pages of English are network only');
    }

    public function test_a_language_that_is_turned_off_leaves_the_worker_and_takes_its_manifest_with_it(): void
    {
        $before = $this->get('/sw.js')->assertOk()->getContent();
        $this->get('/manifest.en.webmanifest')->assertOk();

        Setting::put('languages', ['en' => ['active' => false]]);
        Locales::refresh();

        $after = $this->get('/sw.js')->assertOk()->getContent();

        $this->assertStringContainsString('const OFFLINE_URLS = {};', $after);
        $this->assertStringNotContainsString('/en/', $after);
        $this->assertStringNotContainsString('manifest.en.webmanifest', $after);
        $this->assertNotSame($this->version($before), $this->version($after), 'the browser takes the new worker');
        $this->get('/manifest.en.webmanifest')->assertNotFound();
        $this->get('/manifest.webmanifest')->assertOk();
    }

    public function test_a_browser_that_has_the_worker_gets_not_modified(): void
    {
        $etag = $this->get('/sw.js')->assertOk()->headers->get('ETag');

        $this->assertNotEmpty($etag);
        $this->get('/sw.js', ['If-None-Match' => $etag])->assertStatus(304);
    }

    public function test_each_language_has_its_own_manifest(): void
    {
        $turkish = $this->get('/manifest.webmanifest')->assertOk()->assertHeader('Content-Type', 'application/manifest+json');
        $english = $this->get('/manifest.en.webmanifest')->assertOk()->assertHeader('Content-Type', 'application/manifest+json');

        $this->assertSame('tr', json_decode($turkish->getContent(), true, flags: JSON_THROW_ON_ERROR)['lang']);
        $this->assertSame('en', json_decode($english->getContent(), true, flags: JSON_THROW_ON_ERROR)['lang']);
        $this->assertSame('/en/?source=pwa', json_decode($english->getContent(), true, flags: JSON_THROW_ON_ERROR)['start_url']);
        $this->assertStringContainsString('href="/manifest.webmanifest"', $this->get('/')->getContent());
        $this->assertStringContainsString('href="/manifest.en.webmanifest"', $this->get('/en/')->getContent());
    }

    public function test_saving_the_languages_in_the_panel_writes_no_file_into_the_site(): void
    {
        $this->actingAsAdmin();

        $rows = collect(Locales::registry())->map(fn (array $language, string $key): array => ['code' => $key, ...$language])->values()->all();
        $rows[] = ['code' => 'es', 'name' => 'Español', 'region' => 'España', 'active' => true];

        Livewire::test(SettingsLanguages::class)->fillForm(['languages' => $rows])->call('save')->assertHasNoFormErrors();

        /* A host that updates with "git pull --ff-only" refuses a checked-out file that was rewritten on the server. */
        foreach (['sw.js', 'manifest.webmanifest', 'manifest.en.webmanifest', 'manifest.es.webmanifest'] as $file) {
            $this->assertFileDoesNotExist(public_path($file));
        }

        $this->assertContains('es', Locales::all());
    }
}
