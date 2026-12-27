<?php

namespace Tests\Feature\Seo;

use App\Domain\Seo\MirrorPages;
use App\Domain\Seo\SeoCache;
use App\Models\Setting;
use App\Models\User;
use App\Support\Localization\Locales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

/**
 * The Markdown mirror of a page (address + index.md): the page rendered as
 * an anonymous visitor sees it, public pages only.
 */
class MarkdownMirrorTest extends MirrorPagesTestCase
{
    use RefreshDatabase;

    public function test_a_public_page_answers_its_markdown(): void
    {
        $response = $this->get('/assets/seo-test/ayna/deneme/index.md');

        $response->assertOk()
            ->assertHeader('Content-Type', 'text/markdown; charset=utf-8')
            ->assertHeader('Link', '<'.shop_url('assets/seo-test/ayna/deneme/').'>; rel="canonical"')
            ->assertHeader('Cache-Control', 'max-age=0, public');

        $this->assertSame(self::turkishMarkdown(), $response->getContent());
    }

    public function test_an_english_page_names_its_source_in_english(): void
    {
        $response = $this->get('/en/assets/seo-test/mirror/test/index.md');

        $response->assertOk()->assertHeader('Content-Language', 'en');
        $this->assertSame(self::englishMarkdown(), $response->getContent());
    }

    public function test_every_language_names_the_source_in_its_own_words(): void
    {
        Setting::put('languages', ['de' => ['name' => 'Deutsch', 'active' => true], 'nl' => ['name' => 'Nederlands', 'active' => true], 'fr' => ['name' => 'Français', 'active' => true]]);
        Locales::reset();

        foreach (['de' => 'Quelle: <', 'nl' => 'Bron: <', 'fr' => 'Source : <'] as $locale => $label) {
            Route::middleware(['web', 'storefront', 'locale:'.$locale])->prefix($locale)->name($locale.'.')->group(function () use ($locale): void {
                Route::get('assets/seo-test/mirror/test', fn () => response(self::page('Test', 'Test.', shop_url($locale.'/assets/seo-test/mirror/test/'), '<h1>Test</h1><p>Text.</p>')))->name('mirror-test')->kind('public');
            });

            $page = app(MirrorPages::class)->find('/'.$locale.'/assets/seo-test/mirror/test/');

            $this->assertNotNull($page, $locale);
            $this->assertStringContainsString("\n".$label, str_replace(["\u{A0}", "\u{202F}"], ' ', $page['markdown']));
            $this->assertStringNotContainsString('Kaynak', $page['markdown']);
        }
    }

    public function test_an_agent_gets_markdown_from_the_pages_own_address(): void
    {
        $response = $this->get('/assets/seo-test/ayna/deneme/', ['Accept' => 'text/markdown, text/html;q=0.8']);

        $response->assertOk()
            ->assertHeader('Content-Type', 'text/markdown; charset=utf-8')
            ->assertHeader('Vary', 'Accept')
            ->assertHeader('Cache-Control', 'max-age=0, private');
        $this->assertSame(self::turkishMarkdown(), $response->getContent());

        $html = 'text/html; charset=UTF-8';
        $this->get('/assets/seo-test/ayna/deneme/', ['Accept' => 'text/html,application/xhtml+xml,*/*;q=0.8'])->assertHeader('Content-Type', $html);
        $this->get('/assets/seo-test/ayna/deneme/', ['Accept' => 'text/html, text/markdown;q=0.5'])->assertHeader('Content-Type', $html);
        $this->get('/assets/seo-test/ayna/gizli/', ['Accept' => 'text/markdown'])->assertOk()->assertHeader('Content-Type', $html);
    }

    public function test_personal_pages_states_and_unknown_addresses_have_no_mirror(): void
    {
        $this->get('/assets/seo-test/ayna/gizli/')->assertOk();
        $this->get('/assets/seo-test/ayna/gizli/index.md')->assertNotFound();
        $this->get('/assets/seo-test/ayna/durum/index.md')->assertNotFound();
        $this->get('/boyle-bir-sayfa-yok/index.md')->assertNotFound();
        $this->get('/assets/seo-test/ayna/deneme/../index.md')->assertNotFound();
    }

    public function test_a_page_that_moved_sends_its_mirror_along(): void
    {
        $this->get('/assets/seo-test/ayna/eski/index.md')
            ->assertStatus(301)
            ->assertRedirect(request()->getSchemeAndHttpHost().'/assets/seo-test/ayna/deneme/index.md');
    }

    public function test_the_page_is_rendered_without_the_callers_session(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/assets/seo-test/ayna/deneme/index.md');

        $response->assertOk();
        $this->assertStringContainsString('Durum: Ziyaretçi', $response->getContent());
        $this->assertStringNotContainsString('Durum: Üye', $response->getContent());
    }

    public function test_the_mirror_is_kept_until_a_record_changes(): void
    {
        $etag = $this->get('/assets/seo-test/ayna/deneme/index.md')->headers->get('ETag');

        $this->assertIsArray(SeoCache::get('page:/assets/seo-test/ayna/deneme/'));
        $this->get('/assets/seo-test/ayna/deneme/index.md', ['If-None-Match' => $etag])->assertStatus(304);

        SeoCache::flush();

        $this->assertNull(SeoCache::get('page:/assets/seo-test/ayna/deneme/'));
        $this->get('/assets/seo-test/ayna/deneme/index.md')->assertOk();
    }

    public function test_other_methods_and_the_page_itself_pass_through(): void
    {
        $this->post('/assets/seo-test/ayna/deneme/index.md')->assertNotFound();
        $this->get('/assets/seo-test/ayna/deneme/')->assertOk()->assertHeader('Content-Type', 'text/html; charset=UTF-8');
    }
}
