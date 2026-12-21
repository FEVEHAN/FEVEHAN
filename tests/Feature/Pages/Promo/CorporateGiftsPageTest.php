<?php

namespace Tests\Feature\Pages\Promo;

use App\Events\CorporateQuoteSubmitted;
use App\Http\Requests\Shop\CorporateQuoteRequest;
use App\Models\CorporateQuote;
use App\View\Storefront;
use Illuminate\Support\Facades\Event;

/**
 * Corporate gifts (pages_promo.py › corporate_gifts): the figures, prices by
 * quantity from config('shop.corporate_tiers'), and the quote form: a valid
 * request is saved with a KRM number, announced (CorporateQuoteSubmitted)
 * and answered 303; an invalid one returns to the form with its errors.
 */
class CorporateGiftsPageTest extends PromoPageTestCase
{
    public function test_the_corporate_gifts_page_shows_the_tiers_and_the_form_in_turkish(): void
    {
        $response = $this->get(route('corporate-gifts'));

        $response->assertOk();
        $this->assertTitle($response, 'Kurumsal Hediye')
            ->assertSee('<meta name="description" content="Kurumsal hediye ve toplu sipariş: 25 adetten başlayan fiyatlar, logolu etiket, adreslere tek tek gönderim.">', false)
            ->assertSee('<link rel="canonical" href="'.shop_url('/kurumsal-hediye/').'">', false)
            ->assertSee('"@type": "BreadcrumbList"', false)
            ->assertSee('25 adet')
            ->assertSee('%20’ye kadar')
            ->assertSee('<caption id="tiers-table-caption" class="visually-hidden">Adede Göre İndirim</caption>', false)
            ->assertSeeInOrder(['25–49', '%10', '5 iş günü', '50–99', '%15', '7 iş günü', '100 ve Üzeri', '%20', '10 iş günü'])
            ->assertSee('<form class="stack stack--md" id="teklif" action="'.route('corporate-gifts.store').'" method="post" data-submit-once aria-labelledby="cg-form">', false)
            ->assertSee('name="_token"', false)
            ->assertSee('name="company"', false)
            ->assertSee('name="phone_country"', false)
            ->assertSee('<option value="250+">250 ve Üzeri</option>', false)
            ->assertSee('name="products[]"', false)
            ->assertSee('maxlength="1500"', false)
            ->assertSee('Kurumsal satış ekibi hafta içi 09:00–18:00 arasında yanıt verir.')
            ->assertSee('info@fevehan.com')
            ->assertSee('Fiyat bilgisi pakete konuyor mu?');
    }

    public function test_the_corporate_gifts_page_speaks_english(): void
    {
        $response = $this->get('/en/corporate-gifts/');

        $response->assertOk();
        $this->assertTitle($response, 'Corporate Gifts')
            ->assertSee('<html lang="en"', false)
            ->assertSee('Scents made in our workshop for your employees and customers. Prices from 25 units, logo labels and individual delivery to each address on your list.')
            ->assertSee('25 units')
            ->assertSee('Up to 20%')
            ->assertSee('100 and Over')
            ->assertSee('5 working days')
            ->assertSee('5 working days from now at the earliest.')
            ->assertSee('The corporate sales team replies on weekdays 09:00–18:00.')
            ->assertSee('Request a Quote');
    }

    public function test_a_valid_request_is_saved_announced_and_answered_with_its_number(): void
    {
        Event::fake([CorporateQuoteSubmitted::class]);

        $response = $this->from(route('corporate-gifts'))->post(route('corporate-gifts.store'), [
            'company' => 'Örnek Yazılım AŞ',
            'name' => 'Elif Demir',
            'email' => 'Elif.Demir@Gmail.com',
            'phone_country' => 'TR',
            'phone' => '532 000 00 00',
            'quantity' => '50-99',
            'delivery_date' => today()->addMonth()->toDateString(),
            'products' => ['candle', 'discovery_set'],
            'budget_per_person' => '750 TL',
            'logo_print' => '1',
            'message' => 'Yılbaşı için 60 kişilik ekibimize.',
        ]);

        $quote = CorporateQuote::query()->sole();

        $response->assertStatus(303)
            ->assertRedirect(route('corporate-gifts').'#teklif')
            ->assertSessionHas('quote_number', $quote->number);

        $this->assertMatchesRegularExpression('/^KRM-\d{4}-\d{6}$/', (string) $quote->number);
        $this->assertSame('Örnek Yazılım AŞ', $quote->company);
        $this->assertSame('elif.demir@gmail.com', $quote->email);
        $this->assertSame('+905320000000', $quote->phone);
        $this->assertSame(50, $quote->quantity);
        $this->assertSame(75000, $quote->budget_per_person);
        $this->assertSame(['candle', 'discovery_set'], $quote->products);
        $this->assertTrue((bool) $quote->logo_print);
        $this->assertSame('tr', $quote->locale);

        Event::assertDispatched(CorporateQuoteSubmitted::class, fn (CorporateQuoteSubmitted $event): bool => $event->quote->is($quote));

        $this->get(route('corporate-gifts'))
            ->assertOk()
            ->assertSee('Teklif Talebiniz Alındı · '.$quote->number)
            ->assertSee('Kurumsal hediye talebinizi aldık. Kurumsal satış ekibimiz 1 iş günü içinde size teklif gönderecek.');
    }

    public function test_an_optional_field_may_be_left_empty(): void
    {
        Event::fake([CorporateQuoteSubmitted::class]);

        $this->post(route('corporate-gifts.store'), [
            'company' => 'Örnek Mimarlık',
            'name' => 'Can Yılmaz',
            'email' => 'can.yilmaz@gmail.com',
            'phone_country' => 'TR',
            'phone' => '',
            'quantity' => '250+',
        ])->assertStatus(303);

        $quote = CorporateQuote::query()->sole();
        $this->assertNull($quote->phone);
        $this->assertSame(250, $quote->quantity);
        $this->assertNull($quote->budget_per_person);
        $this->assertSame([], $quote->products ?? []);
        Event::assertDispatchedTimes(CorporateQuoteSubmitted::class, 1);
    }

    public function test_an_invalid_request_returns_to_the_form_with_its_errors(): void
    {
        Event::fake([CorporateQuoteSubmitted::class]);

        $this->from(route('corporate-gifts'))->post(route('corporate-gifts.store'), [
            'company' => '',
            'name' => 'Elif Demir',
            'email' => 'elif@',
            'phone_country' => 'TR',
            'phone' => '123',
            'quantity' => '10',
            'delivery_date' => today()->toDateString(),
            'products' => ['perfume'],
            'budget_per_person' => 'çok',
            'message' => str_repeat('a', 1501),
        ])
            ->assertRedirect(route('corporate-gifts'))
            ->assertSessionHasErrors(['company', 'email', 'phone', 'quantity', 'delivery_date', 'products.0', 'budget_per_person', 'message']);

        $this->assertSame(0, CorporateQuote::query()->count());
        Event::assertNotDispatched(CorporateQuoteSubmitted::class);

        $this->get(route('corporate-gifts'))
            ->assertOk()
            ->assertSee('value="Elif Demir"', false);
    }

    public function test_the_form_shows_its_errors_and_the_title_says_so(): void
    {
        $this->withViewErrors([
            'company' => 'Firma adını yazın.',
            'products.0' => 'Listeden bir seçenek seçin.',
        ])->view('pages.shop.corporate-gifts', [
            'tiers' => (array) config('shop.corporate_tiers'),
            'storefront' => app(Storefront::class),
            'earliest' => CorporateQuoteRequest::earliestDelivery(),
        ])
            ->assertSee('<title>Hata: Kurumsal Hediye · ', false)
            ->assertSee('Firma adını yazın.')
            ->assertSee('class="error-summary"', false)
            ->assertSee('href="#cg-products"', false);
    }
}
