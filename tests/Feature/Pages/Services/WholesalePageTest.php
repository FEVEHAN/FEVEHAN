<?php

namespace Tests\Feature\Pages\Services;

use PHPUnit\Framework\Attributes\Test;

/**
 * Wholesale (wholesale): terms, steps and the application form
 * (FormController::wholesale) beside the requirements.
 */
class WholesalePageTest extends ServicesPageTestCase
{
    #[Test]
    public function the_page_shows_the_terms_and_the_application(): void
    {
        $response = $this->get('/toptan-satis/')->assertOk();

        $this->assertTitle($response, 'Toptan Satış');
        $response
            ->assertSee('href="'.route('about').'"', false)
            ->assertSee('<a class="button" href="#ws-form">Başvur</a>', false)
            ->assertSee("3.000\u{00A0}TL üzeri", false)
            ->assertSee('action="'.route('wholesale.store').'"', false)
            ->assertSee('data-validate="tax-id"', false)
            ->assertSee('<a href="'.route('privacy').'">Aydınlatma metni</a>', false)
            ->assertSee('data-copy="info@fevehan.com"', false)
            ->assertSee('aria-label="Toptan satış e-postası kopyala"', false);
    }

    #[Test]
    public function after_sending_the_thanks_stand_above_the_form(): void
    {
        $this->withSession(['status' => 'Başvurunuzu aldık. Mağazanızı inceleyip 3 iş günü içinde e-postayla yanıt vereceğiz.'])
            ->get('/toptan-satis/')
            ->assertOk()
            ->assertSee('Başvurunuz Alındı')
            ->assertSee('Mağazanızı inceleyip 3 iş günü içinde');
    }

    #[Test]
    public function the_english_page_answers(): void
    {
        $response = $this->get('/en/wholesale/')->assertOk();

        $this->assertTitle($response, 'Wholesale');
        $response->assertSee('Copy wholesale email')->assertSee('Submit Application');
    }
}
