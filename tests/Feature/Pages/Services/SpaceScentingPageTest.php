<?php

namespace Tests\Feature\Pages\Services;

use PHPUnit\Framework\Attributes\Test;

/**
 * Space scenting (space-scenting): packages by floor area, safety documents
 * and the call for a survey through the contact form or WhatsApp.
 */
class SpaceScentingPageTest extends ServicesPageTestCase
{
    #[Test]
    public function the_page_shows_the_packages_and_the_survey_call(): void
    {
        $response = $this->get('/mekan-kokulandirma/')->assertOk();

        $this->assertTitle($response, 'Mekân Kokulandırma');
        $response
            ->assertSee("5.900,00\u{00A0}TL", false)
            ->assertSee('Fiyat Teklifi')
            ->assertSee('Önerilen')
            ->assertSee('href="'.e(route('contact', ['topic' => 'corporate'])).'"', false)
            ->assertSee('href="'.e(config('shop.company.whatsapp')).'"', false)
            ->assertSee('id="ss-call"', false)
            ->assertDontSee('Talebiniz Alındı');
    }

    #[Test]
    public function a_request_sent_by_post_is_thanked(): void
    {
        $this->withSession(['status' => 'Keşif görüşmesi için iki iş günü içinde sizi arayacağız.'])
            ->get('/mekan-kokulandirma/')
            ->assertOk()
            ->assertSee('Talebiniz Alındı')
            ->assertSee('Keşif görüşmesi için iki iş günü içinde sizi arayacağız.');
    }

    #[Test]
    public function the_english_page_answers(): void
    {
        $response = $this->get('/en/space-scenting/')->assertOk();

        $this->assertTitle($response, 'Space Scenting');
        $response->assertSee('Book a Site Visit');
    }
}
