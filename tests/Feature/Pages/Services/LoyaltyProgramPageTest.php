<?php

namespace Tests\Feature\Pages\Services;

use App\Domain\Content\Pages\LoyaltyProgramPage;
use PHPUnit\Framework\Attributes\Test;

/**
 * The public points programme page: every figure from config/loyalty.php,
 * the worked example computed the way the cart earns points.
 */
class LoyaltyProgramPageTest extends ServicesPageTestCase
{
    #[Test]
    public function the_turkish_page_shows_the_programme_from_the_config(): void
    {
        $response = $this->get('/puan-programi/')->assertOk();

        $this->assertTitle($response, 'Puan Programı');
        $response
            ->assertSee('Her alışverişte puan kazanın; 100 puan '.money(1000).'. Üyelik ücretsizdir, puanlar 12 ay geçerlidir.', false)
            ->assertSee('Puan Kazanma Yolları')
            ->assertSee("Her 10\u{00A0}TL’ye 1, Gümüş’te 1,5, Altın’da 2 puan", false)
            ->assertSee('100, Gümüş’te 200, Altın’da 300 puan', false)
            ->assertSee('Her arkadaş için 250 puan, yılda en çok 10 arkadaş')
            ->assertSee('Gümüş Üyenin '.money(145000).' Sepeti', false)
            ->assertSee(money(120500).' × 1,5 ÷ 10 = 180,75 puan; küsurat atılır.', false)
            ->assertSee('+180 Puan')
            ->assertSee('plan-card plan-card--featured', false)
            ->assertSee('En Çok Ayrıcalık')
            ->assertSee(money(750000))
            ->assertSee('Yeni kokulara 48 saat erken erişim')
            ->assertSee('href="'.route('register').'"', false);
    }

    #[Test]
    public function the_numbers_follow_the_config(): void
    {
        config([
            'loyalty.tiers.silver.rate' => 2.5,
            'loyalty.welcome' => 150,
            'loyalty.expiry_months' => 18,
        ]);

        $this->get('/puan-programi/')
            ->assertOk()
            ->assertSee(money(120500).' × 2,5 ÷ 10 = 301,25 puan; küsurat atılır.', false)
            ->assertSee('+301 Puan')
            ->assertSee('İlk siparişte 150 puan hoş geldin')
            ->assertSee('17. Ay')
            ->assertSee('18. Ay');
    }

    #[Test]
    public function the_english_page_answers(): void
    {
        $response = $this->get('/en/points-programme/')->assertOk();

        $this->assertTitle($response, 'Points Programme');
        $response->assertSee('Ways to Earn Points')->assertSee('Most Benefits');
    }

    #[Test]
    public function rates_drop_trailing_zeros(): void
    {
        $this->assertSame('1,5', LoyaltyProgramPage::rate(1.5));
        $this->assertSame('2', LoyaltyProgramPage::rate(2.0));
        $this->assertSame('180,75', LoyaltyProgramPage::rate(180.75));

        app()->setLocale('en');
        $this->assertSame('1.5', LoyaltyProgramPage::rate(1.5));
    }
}
