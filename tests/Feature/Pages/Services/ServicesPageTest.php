<?php

namespace Tests\Feature\Pages\Services;

use PHPUnit\Framework\Attributes\Test;

/**
 * Services (services): every service as a card with its price or condition,
 * the figures from config.
 */
class ServicesPageTest extends ServicesPageTestCase
{
    #[Test]
    public function the_page_answers_in_turkish_with_every_service(): void
    {
        $response = $this->get('/hizmetlerimiz/')->assertOk();

        $this->assertTitle($response, 'Hizmetlerimiz')
            ->assertSee('Ürünün ötesinde: hediye paketinden kişiye özel etikete, dolumdan mekân kokulandırmaya.')
            ->assertSee('<a class="card__link" href="'.route('gift-wrapping').'">Hediye Paketleme</a>', false)
            ->assertSee('<a class="card__link" href="'.route('engraving').'">Kişiye Özel Etiket</a>', false)
            ->assertSee('<a class="card__link" href="'.route('space-scenting').'">Mekân Kokulandırma</a>', false)
            ->assertSee('<a class="card__link" href="'.route('assistant').'">Koku Danışmanlığı</a>', false)
            ->assertSee('+'.money(config('shop.label.price')))
            ->assertSee('Kap Başı '.config('loyalty.container').' Puan')
            ->assertSee(config('shop.corporate_tiers.0.min').' Adetten')
            ->assertSee(config('shop.label.days').' İş Gününde Kargoda')
            ->assertSee('href="'.config('shop.company.whatsapp').'"', false);
    }

    #[Test]
    public function the_page_answers_in_english(): void
    {
        $response = $this->get('/en/services/')->assertOk();

        $this->assertTitle($response, 'Our Services')
            ->assertSee('Gift Wrapping')
            ->assertSee('Message Us on WhatsApp')
            ->assertSee('<link rel="canonical" href="'.shop_url('/en/services/').'">', false);
    }

    #[Test]
    public function the_figures_follow_the_config(): void
    {
        config(['shop.label.price' => 20000, 'loyalty.container' => 75]);

        $this->get('/hizmetlerimiz/')
            ->assertOk()
            ->assertSee('+'.money(20000))
            ->assertSee('Kap Başı 75 Puan');
    }
}
