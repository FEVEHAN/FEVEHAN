<?php

namespace Tests\Feature\Pages\Content;

use App\Models\Setting;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class InfoPagesTest extends ContentPageTestCase
{
    /** @return array<string, array{string, string, string}> */
    public static function pages(): array
    {
        return [
            'about' => ['/hakkimizda/', '/en/about/', 'Hakkımızda'],
            'ingredients' => ['/malzemeler-ve-guvenlik/', '/en/ingredients-and-safety/', 'Malzemelerimiz ve Güvenlik'],
            'sustainability' => ['/surdurulebilirlik/', '/en/sustainability/', 'Sürdürülebilirlik ve Dolum'],
            'press' => ['/basin/', '/en/press/', 'Basın'],
            'careers' => ['/kariyer/', '/en/careers/', 'Kariyer'],
        ];
    }

    #[Test]
    #[DataProvider('pages')]
    public function the_company_page_answers_in_both_languages(string $turkish, string $english, string $title): void
    {
        $this->assertTitle($this->get($turkish)->assertOk(), $title)
            ->assertSee('<h1 class="title-lg">'.e($title).'</h1>', false)
            ->assertSee('"@type": "BreadcrumbList"', false);

        $this->get($english)->assertOk()->assertSee('<html lang="en"', false);
    }

    #[Test]
    public function the_about_page_describes_the_company(): void
    {
        $this->get('/hakkimizda/')
            ->assertOk()
            ->assertSee('"@type": "AboutPage"', false)
            ->assertSee(config('shop.company.legal'));
    }

    #[Test]
    public function the_ingredients_page_lists_the_allergens_of_products_on_sale(): void
    {
        $this->get('/malzemeler-ve-guvenlik/')
            ->assertOk()
            ->assertSee('mailto:'.config('shop.company.email'), false);
    }

    #[Test]
    public function the_careers_page_lists_open_positions_with_job_postings(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 18));

        $this->get('/kariyer/')
            ->assertOk()
            ->assertSee('Mum Üretim Sorumlusu')
            ->assertSee('"@type": "JobPosting"', false)
            ->assertSee('mailto:'.config('shop.company.careers').'?subject='.rawurlencode('Mum Üretim Sorumlusu'), false)
            ->assertSee(route('candidate-privacy'), false);
    }

    #[Test]
    public function a_closed_position_leaves_the_page(): void
    {
        Setting::put('careers.jobs', [[
            'id' => 'eski',
            'title' => ['tr' => 'Eski İlan', 'en' => 'Old Posting'],
            'employment_type' => 'FULL_TIME',
            'posted' => '2026-01-01',
            'valid_through' => '2026-02-01',
        ]]);

        $this->get('/kariyer/')
            ->assertOk()
            ->assertDontSee('Eski İlan')
            ->assertDontSee('"@type": "JobPosting"', false)
            ->assertSee('Şu an açık pozisyonumuz yok.');
    }

    #[Test]
    public function the_press_kit_offers_the_logo_and_the_product_pictures(): void
    {
        $this->get('/basin/')
            ->assertOk()
            ->assertSee('/assets/icons/icon-512.png', false)
            ->assertSee(route('press.kit', ['set' => 'products']), false)
            ->assertSee('mailto:'.config('shop.company.press'), false);
    }

    #[Test]
    public function the_product_pictures_download_as_one_zip(): void
    {
        $response = $this->get(route('press.kit', ['set' => 'products']))->assertOk();

        $response->assertDownload();
        $this->assertSame('application/zip', $response->headers->get('Content-Type'));
    }

    #[Test]
    public function an_unknown_press_kit_set_is_not_found(): void
    {
        $this->get('/basin/kit/gizli/')->assertNotFound();
    }
}
