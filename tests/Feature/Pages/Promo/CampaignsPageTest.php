<?php

namespace Tests\Feature\Pages\Promo;

use App\Models\Campaign;
use App\Support\Localization\Locales;

/**
 * Campaigns and an ended campaign's page (pages_promo.py › campaigns,
 * campaign_expired): the running offers, the codes, the ended ones, and
 * what each campaign address answers.
 */
class CampaignsPageTest extends PromoPageTestCase
{
    public function test_the_campaigns_page_lists_the_running_offers_in_turkish(): void
    {
        $response = $this->get(route('campaigns'));

        $response->assertOk();
        $this->assertTitle($response, 'Kampanyalar')
            ->assertSee('<link rel="canonical" href="'.shop_url('/kampanyalar/').'">', false)
            ->assertSee('"@type": "BreadcrumbList"', false)
            ->assertSee('Şu an geçerli tüm kampanyalar ve indirim kodları.')
            ->assertSee('class="campaign-card campaign-card--featured" aria-labelledby="cp-0"', false)
            ->assertSee('Yılbaşından Önce Teslimat')
            ->assertSee('Kış Kokularında %15')
            ->assertSee('data-copy="KIS15"', false)
            ->assertSee('Kod Nasıl Kullanılır?')
            ->assertSee('Kod Çalışmadı mı?')
            ->assertSee('Sona Eren Kampanyalar')
            ->assertSee('href="'.route('campaign', Campaign::findBySlug('yilbasi-2025')).'"', false)
            ->assertSee('Kampanyaları İlk Siz Duyun')
            ->assertDontSee('class="newsletter"', false);
    }

    public function test_an_ended_campaign_is_not_offered_as_running(): void
    {
        $this->get(route('campaigns'))
            ->assertOk()
            ->assertDontSee('aria-labelledby="cp-6"', false)
            ->assertDontSee('data-copy="YILBASI20"', false);
    }

    public function test_the_campaigns_page_speaks_english(): void
    {
        $response = $this->get(Locales::in('en', fn () => route('campaigns')));

        $response->assertOk();
        $this->assertTitle($response, 'Offers')
            ->assertSee('<html lang="en"', false)
            ->assertSee('15% Off Winter Scents')
            ->assertSee('How Is a Code Used?')
            ->assertSee('/en/offers/new-year-2025/', false);
    }

    public function test_an_ended_campaign_keeps_its_address_and_offers_what_runs_now(): void
    {
        $campaign = Campaign::findBySlug('yilbasi-2025');

        $response = $this->get(route('campaign', $campaign));

        $response->assertOk();
        $this->assertTitle($response, 'Yılbaşı 2025 Kampanyası (Sona Erdi)')
            ->assertSee('<meta name="robots" content="noindex, follow">', false)
            ->assertSee('Bu Kampanya Sona Erdi')
            ->assertSee('Kampanya 5 Ocak 2026’da bitti; indirim kodu artık geçerli değil. Şu anda geçerli kampanyalar aşağıda.')
            ->assertSee('aria-labelledby="cp-ce-0"', false)
            ->assertSee('Şu Anda Geçerli')
            ->assertSee('Bir Sonrakini Kaçırmayın');
    }

    public function test_an_ended_campaign_speaks_english(): void
    {
        // The seeded "Delivery Before New Year" offer runs 1–22 December 2026.
        $this->travelTo('2026-12-15 12:00:00');

        $response = $this->get('/en/offers/new-year-2025/');

        $response->assertOk();
        $this->assertTitle($response, 'New Year 2025 Offer (Ended)')
            ->assertSee('<html lang="en"', false)
            ->assertSee('This Offer Has Ended')
            ->assertSee('The offer ended on 5 January 2026; the discount code is no longer valid. Current offers are below.')
            ->assertSee('New Year 2025 Offer')
            ->assertSee('Valid Now')
            ->assertSee('Delivery Before New Year');
    }

    public function test_the_other_languages_slug_answers_in_the_language_of_the_address(): void
    {
        $this->get('/en/offers/yilbasi-2025/')
            ->assertOk()
            ->assertSee('<html lang="en"', false)
            ->assertSee('<link rel="canonical" href="'.shop_url('/en/offers/new-year-2025/').'">', false);
    }

    public function test_a_running_campaigns_address_shows_it_first_on_the_campaigns_page(): void
    {
        $this->get('/kampanyalar/kis-kokularinda-15/')
            ->assertOk()
            ->assertSee('<link rel="canonical" href="'.shop_url('/kampanyalar/').'">', false)
            ->assertSeeInOrder(['campaign-card campaign-card--featured', 'Kış Kokularında %15', 'Yılbaşından Önce Teslimat'], false);
    }

    public function test_an_inactive_or_unknown_campaign_is_not_found(): void
    {
        Campaign::findBySlug('yilbasi-2025')->update(['is_active' => false]);

        $this->get('/kampanyalar/yilbasi-2025/')->assertNotFound();
        $this->get('/kampanyalar/boyle-bir-kampanya-yok/')->assertNotFound();
    }
}
