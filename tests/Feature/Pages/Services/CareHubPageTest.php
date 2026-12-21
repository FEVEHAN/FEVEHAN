<?php

namespace Tests\Feature\Pages\Services;

use PHPUnit\Framework\Attributes\Test;

class CareHubPageTest extends ServicesPageTestCase
{
    #[Test]
    public function the_care_guide_shows_every_product_type_with_its_steps_and_problems(): void
    {
        $response = $this->get('/bakim-rehberi/')->assertOk();

        $this->assertTitle($response, 'Bakım Rehberi');
        $response
            ->assertSee('<a class="action-tile" href="#bk-mum">', false)
            ->assertSee('id="bk-difuzor"', false)
            ->assertSee('id="bk-sprey"', false)
            ->assertSee('id="bk-tutsu"', false)
            ->assertSee('İlk Yakışta 2 Saat')
            ->assertSee('<details class="accordion__item" name="issue-mum">', false)
            ->assertSee('Gözetimsiz Bırakmayın')
            ->assertSee(route('product-safety'), false);
    }

    #[Test]
    public function the_care_articles_come_from_the_journal(): void
    {
        $this->get('/bakim-rehberi/')
            ->assertOk()
            ->assertSeeInOrder(['Mumunuz neden tünel yapıyor?', 'Mum kabı nasıl temizlenir?', 'Tütsü nasıl yakılır, nasıl söndürülür?'])
            ->assertSee('class="editorial-card"', false);
    }

    #[Test]
    public function the_closing_band_reads_the_container_points_and_the_vote_posts_to_the_page(): void
    {
        config(['loyalty.container' => 75]);

        $this->get('/bakim-rehberi/')
            ->assertOk()
            ->assertSee('her biri için 75 puan kazanın')
            ->assertSee('<form class="helpful" action="'.route('care-hub.helpful').'" method="post" data-helpful>', false)
            ->assertSee(route('refill-program'), false);
    }

    #[Test]
    public function the_english_page_answers(): void
    {
        $response = $this->get('/en/care-guide/')->assertOk();

        $this->assertTitle($response, 'Care Guide');
        $response->assertSee('<html lang="en"', false);
    }
}
