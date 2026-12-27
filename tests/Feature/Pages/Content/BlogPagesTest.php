<?php

namespace Tests\Feature\Pages\Content;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\HelpfulVote;
use PHPUnit\Framework\Attributes\Test;

class BlogPagesTest extends ContentPageTestCase
{
    #[Test]
    public function the_journal_leads_with_the_newest_article_and_lists_the_topics(): void
    {
        $response = $this->get('/blog/')->assertOk();

        $this->assertTitle($response, 'Blog: Mum Bakımı ve Koku Rehberleri');
        $response
            ->assertSee('Mumunuz neden tünel yapıyor?')
            ->assertSee(route('blog', ['slug' => 'bakim']), false)
            ->assertSee('"@type": "Blog"', false)
            ->assertHeader('Cache-Control', 'max-age=0, public');
    }

    #[Test]
    public function without_posts_the_blog_says_so_and_no_page_links_to_a_missing_one(): void
    {
        BlogPost::query()->get()->each->delete();
        BlogCategory::query()->get()->each->delete();

        $this->get('/blog/')->assertOk()
            ->assertSee('İlk Yazılar Hazırlanıyor')
            ->assertSee('noindex, follow', false)
            ->assertDontSee('her hafta yazıya');
        $this->get('/blog/bakim/')->assertNotFound();
        $this->get('/blog/mumunuz-neden-tunel-yapiyor/')->assertNotFound();
        $this->get('/blog/atolye-ekibi/')->assertOk()->assertSee('noindex, follow', false)->assertDontSee('Ortalama Okuma');
        $this->get('/surdurulebilirlik/')->assertOk()->assertSee('href="'.route('care-hub').'"', false)->assertDontSee('Bakım Yazıları');
        $this->get('/sitemap-pages.xml')->assertOk()->assertDontSee('/blog/</loc>', false);

        foreach (['/', '/bakim-rehberi/'] as $page) {
            $this->get($page)->assertOk()->assertDontSee(url('/blog').'/mumunuz', false);
        }
    }

    #[Test]
    public function a_journal_page_past_the_last_is_not_found(): void
    {
        $this->get('/blog/?page=99')->assertNotFound();
    }

    #[Test]
    public function an_article_shows_its_body_products_and_structured_data(): void
    {
        $response = $this->get('/blog/mumunuz-neden-tunel-yapiyor/')->assertOk();

        $this->assertTitle($response, 'Mumunuz neden tünel yapıyor?');
        $response
            ->assertSee('"@type": "Article"', false)
            ->assertSee('<aside class="callout', false)
            ->assertSee('Kerem Şahin')
            ->assertSee('<form class="helpful" action="'.route('blog.helpful', ['slug' => 'mumunuz-neden-tunel-yapiyor']).'"', false);
    }

    #[Test]
    public function an_article_written_outside_the_panel_still_lists_its_headings(): void
    {
        $post = BlogPost::query()->get()->firstOrFail(fn (BlogPost $post): bool => $post->translate('slug', 'tr') === 'mumunuz-neden-tunel-yapiyor');
        $post->setTranslation('body', 'tr', '<p>Giriş.</p><h2>İlk Yakış</h2><p>Bir.</p><h2 id="fitil">Fitil Boyu</h2><p>İki.</p><h2>İlk Yakış</h2><p>Üç.</p>')->save();

        $this->get('/blog/mumunuz-neden-tunel-yapiyor/')->assertOk()
            ->assertSee('<h2 id="ilk-yakis">İlk Yakış</h2>', false)
            ->assertSee('<h2 id="ilk-yakis-2">İlk Yakış</h2>', false)
            ->assertSeeInOrder(['Bu Yazıda', 'href="#ilk-yakis"', 'href="#fitil"', 'href="#ilk-yakis-2"'], false);
    }

    #[Test]
    public function the_english_article_answers_at_its_own_address(): void
    {
        $response = $this->get('/en/blog/why-your-candle-tunnels/')->assertOk();

        $response->assertSee('<html lang="en"', false)->assertSee('hreflang="tr"', false);
    }

    #[Test]
    public function a_slug_in_the_other_language_answers_in_the_language_of_the_address(): void
    {
        $this->get('/blog/why-your-candle-tunnels/')
            ->assertOk()
            ->assertSee('<html lang="tr"', false)
            ->assertSee('<link rel="canonical" href="'.shop_url('/blog/mumunuz-neden-tunel-yapiyor/').'">', false);
    }

    #[Test]
    public function an_unpublished_or_unknown_article_is_not_found(): void
    {
        BlogPost::query()->whereKey(1)->update(['published_at' => now()->addWeek()]);

        $this->get('/blog/mumunuz-neden-tunel-yapiyor/')->assertNotFound();
        $this->get('/blog/boyle-bir-yazi-yok/')->assertNotFound();
    }

    #[Test]
    public function a_topic_and_the_author_share_the_blog_address(): void
    {
        $this->assertTitle($this->get('/blog/bakim/')->assertOk(), 'Bakım Yazıları');
        $this->get('/blog/atolye-ekibi/')->assertOk()->assertSee('Atölye Ekibi');
        $this->get('/en/blog/care/')->assertOk()->assertSee('<html lang="en"', false);
    }

    #[Test]
    public function a_reader_answers_whether_the_article_helped_once(): void
    {
        $this->keepSession($this->post('/blog/mumunuz-neden-tunel-yapiyor/', ['helpful' => 'yes']))
            ->assertStatus(303)
            ->assertSessionHas('helpful', true);
        $this->withCredentials()->postJson('/blog/mumunuz-neden-tunel-yapiyor/', ['helpful' => 'no'])
            ->assertOk()
            ->assertJson(['recorded' => true]);

        $this->assertSame(1, HelpfulVote::query()->where('page', 'blog-post:1')->count());
        $this->assertTrue(HelpfulVote::query()->where('page', 'blog-post:1')->value('is_helpful'));
    }

    #[Test]
    public function a_vote_needs_yes_or_no(): void
    {
        $this->post('/blog/mumunuz-neden-tunel-yapiyor/', ['helpful' => 'maybe'])
            ->assertSessionHasErrors('helpful');

        $this->assertSame(0, HelpfulVote::query()->count());
    }
}
