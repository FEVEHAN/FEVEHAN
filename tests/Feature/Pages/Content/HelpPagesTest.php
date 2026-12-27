<?php

namespace Tests\Feature\Pages\Content;

use App\Models\HelpfulVote;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class HelpPagesTest extends ContentPageTestCase
{
    /** @return array<string, array{string, string, string}> */
    public static function pages(): array
    {
        return [
            'help' => ['/yardim/', '/en/help/', 'Yardım Merkezi'],
            'faq' => ['/sikca-sorulanlar/', '/en/faq/', 'Sıkça Sorulanlar'],
            'shipping-returns' => ['/kargo-ve-iade/', '/en/shipping-and-returns/', 'Kargo ve İade'],
            'sitemap' => ['/site-haritasi/', '/en/sitemap/', 'Site Haritası'],
        ];
    }

    #[Test]
    #[DataProvider('pages')]
    public function the_help_page_answers_in_both_languages(string $turkish, string $english, string $title): void
    {
        $this->assertTitle($this->get($turkish)->assertOk(), $title)
            ->assertSee('"@type": "BreadcrumbList"', false);

        $this->get($english)->assertOk()->assertSee('<html lang="en"', false);
    }

    #[Test]
    public function the_faq_carries_its_questions_as_structured_data(): void
    {
        $this->get('/sikca-sorulanlar/')
            ->assertOk()
            ->assertSee('"@type": "FAQPage"', false)
            ->assertSee('<form class="helpful" action="'.route('faq.helpful').'"', false);
    }

    #[Test]
    public function shipping_and_returns_reads_the_shop_settings(): void
    {
        config(['shop.return_days' => 30]);

        $this->get('/kargo-ve-iade/')->assertOk()->assertSee('30 gün');
    }

    #[Test]
    public function the_help_centre_links_the_legal_texts_and_the_contact_page(): void
    {
        $this->get('/yardim/')
            ->assertOk()
            ->assertSee(route('privacy'), false)
            ->assertSee(route('contact'), false);
    }

    #[Test]
    public function the_sitemap_links_every_section(): void
    {
        $this->get('/site-haritasi/')
            ->assertOk()
            ->assertSee(route('journal'), false)
            ->assertSee(route('faq'), false)
            ->assertSee(route('about'), false);
    }

    #[Test]
    public function every_link_of_the_sitemap_has_a_name(): void
    {
        foreach (['/site-haritasi/', '/en/sitemap/'] as $address) {
            $list = Str::between((string) $this->get($address)->assertOk()->getContent(), '<div class="sitemap">', '</main>');
            preg_match_all('#<a href="([^"]+)">([^<]*)</a>#', $list, $links, PREG_SET_ORDER);

            $this->assertNotEmpty($links);
            $this->assertSame([], array_filter($links, fn (array $link): bool => trim($link[2]) === ''), $address);
        }
    }

    #[Test]
    public function a_vote_on_the_faq_is_kept_and_thanked(): void
    {
        $this->post('/sikca-sorulanlar/', ['helpful' => 'no'])
            ->assertStatus(303)
            ->assertRedirect(route('faq'))
            ->assertSessionHas('helpful', true);

        $this->assertDatabaseHas('helpful_votes', ['page' => 'faq', 'is_helpful' => false, 'locale' => 'tr']);
    }

    #[Test]
    public function a_vote_in_the_background_answers_json(): void
    {
        $this->postJson('/en/shipping-and-returns/', ['helpful' => 'yes'])
            ->assertOk()
            ->assertJson(['recorded' => true]);

        $this->assertSame(1, HelpfulVote::query()->where(['page' => 'shipping-returns', 'locale' => 'en'])->count());
    }

    #[Test]
    public function the_page_after_a_vote_is_not_stored_by_shared_caches(): void
    {
        $this->withSession(['helpful' => true])
            ->get('/sikca-sorulanlar/')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');
    }
}
