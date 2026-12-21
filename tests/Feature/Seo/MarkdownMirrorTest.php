<?php

namespace Tests\Feature\Seo;

use App\Domain\Seo\SeoCache;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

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

        $response->assertOk();
        $this->assertSame(self::englishMarkdown(), $response->getContent());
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
