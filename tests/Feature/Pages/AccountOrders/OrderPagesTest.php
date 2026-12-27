<?php

namespace Tests\Feature\Pages\AccountOrders;

use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;

class OrderPagesTest extends AccountOrdersTestCase
{
    #[Test]
    public function the_account_pages_ask_a_guest_to_sign_in(): void
    {
        $this->get(route('account'))->assertRedirect();
        $this->get(route('orders'))->assertRedirect();
        $this->get(route('order-detail', $this->order('ORD-2026-000318')))->assertRedirect();
    }

    #[Test]
    public function the_overview_shows_the_membership_the_open_orders_and_what_needs_the_customer(): void
    {
        $response = $this->actingAs($this->elif)->get(route('account'))->assertOk();

        $this->assertTitle($response, 'Merhaba, Elif');
        $response
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('Gümüş Üye · 1.240 puan')
            ->assertSee('id="ov-member"', false)
            ->assertSee('Devam Eden Siparişler')
            ->assertSee('ORD-2026-000321')
            ->assertSee('ORD-2026-000318')
            ->assertSee('ORD-2026-000301')
            ->assertDontSee('ORD-2026-000287')
            ->assertSee('Tahmini teslim 17–18 Aralık')
            ->assertSee('Sizin İçin')
            ->assertSee('2 Ürün Sizi Bekliyor')
            ->assertSee('Hesap menüsü (sayfa içi)');
    }

    #[Test]
    public function the_overview_reads_in_english(): void
    {
        $response = $this->actingAs($this->elif)->get(route('en.account'))->assertOk();

        $response->assertSee('lang="en"', false)
            ->assertSee(__('Devam Eden Siparişler', [], 'en'))
            ->assertSee(__('Sizin İçin', [], 'en'))
            ->assertDontSee('Devam Eden Siparişler');
    }

    #[Test]
    public function the_orders_page_lists_every_order_with_its_tabs_and_search(): void
    {
        $response = $this->actingAs($this->elif)->get(route('orders'))->assertOk();

        $this->assertTitle($response, 'Siparişlerim');
        $response
            ->assertSee('aria-label="Sipariş durumu"', false)
            ->assertSee('Tümü <span class="tabs__count">7</span>', false)
            ->assertSee('Devam Eden <span class="tabs__count">3</span>', false)
            ->assertSee('Teslim Edilen <span class="tabs__count">3</span>', false)
            ->assertSee('İade ve İptal <span class="tabs__count">1</span>', false)
            ->assertSee('id="or-q"', false)
            ->assertSee('İade için son gün 18 Aralık.')
            ->assertSee('Son ödeme 18 Aralık, 23:59.');

        $this->actingAs($this->elif)->get(route('orders', ['status' => 'closed']))->assertOk()
            ->assertSee('ORD-2026-000255')
            ->assertDontSee('ORD-2026-000318');

        $this->actingAs($this->elif)->get(route('orders', ['q' => 'Kuru Gül']))->assertOk()
            ->assertSee('ORD-2026-000287')
            ->assertSee('ORD-2026-000321')
            ->assertDontSee('ORD-2026-000203');

        $this->actingAs($this->elif)->get(route('orders', ['q' => '318']))->assertOk()
            ->assertSee('ORD-2026-000318')
            ->assertDontSee('ORD-2026-000321');

        $this->actingAs($this->elif)->get(route('en.orders'))->assertOk()
            ->assertSee(__('Siparişlerim', [], 'en'));
    }

    #[Test]
    public function an_order_on_its_way_shows_the_carrier_the_movements_and_the_summary(): void
    {
        $order = $this->order('ORD-2026-000318');
        $response = $this->actingAs($this->elif)->get(route('order-detail', $order))->assertOk();

        $this->assertTitle($response, 'ORD-2026-000318');
        $response
            ->assertSee('<span>Sipariş 14 Aralık 2026</span><span>3 ürün</span>', false)
            ->assertSee('id="os-title">Kargoda</h2>', false)
            ->assertSee('Tahmini teslim <strong>17 Aralık, Perşembe</strong>', false)
            ->assertSee('Yurtiçi Kargo · takip numarası')
            ->assertSee('123456789012')
            ->assertSee('Hareketler')
            ->assertSee('Transfer Merkezinde')
            ->assertSee('Dağıtıma Çıkacak')
            ->assertSee('KIS15')
            ->assertSee('Visa •••• 4242 · Tek Çekim')
            ->assertSee('İade Teslimden Sonra Açılır')
            ->assertSee(route('order-invoice', $order), false)
            ->assertSee('Hediye paketi');

        $this->actingAs($this->elif)->get(route('en.order-detail', $order))->assertOk()
            ->assertSee(__('Hareketler', [], 'en'));
    }

    #[Test]
    public function a_delivered_order_shows_the_return_window_the_review_prompt_and_buy_again(): void
    {
        $order = $this->order('ORD-2026-000287');
        $response = $this->actingAs($this->elif)->get(route('order-detail', $order))->assertOk();

        $response
            ->assertSee('id="os-title">Teslim Edildi</h2>', false)
            ->assertSee('İade için son gün <strong>18 Aralık</strong> · 1 gün kaldı', false)
            ->assertSee(route('return-request', $order), false)
            ->assertSee('Kokular Evinize Nasıl Yerleşti?')
            ->assertSee('name="rating[yesil-incir]"', false)
            ->assertSee('name="rating[beyaz-ada-cayi]"', false)
            ->assertDontSee('name="rating[kuru-gul]"', false)
            ->assertSee('İadede:')
            ->assertSee('IAD-2026-000045')
            ->assertSee('Tekrar Al<span class="visually-hidden">: Yeşil İncir</span>', false)
            ->assertSee(route('order-reorder', $order), false)
            ->assertSee('İadedeki ürünün puanı düşüldü.');
    }

    #[Test]
    public function the_invoice_is_the_pdf_once_written_and_a_printable_page_before(): void
    {
        $order = $this->order('ORD-2026-000287');

        $this->actingAs($this->elif)->get(route('order-invoice', $order))->assertOk()
            ->assertSee('Fatura Kalemleri')
            ->assertSee('data-print', false)
            ->assertSee(config('shop.company.legal'))
            ->assertDontSee('T.C. kimlik no.');

        $order->forceFill(['national_id' => '10000000146'])->save();
        $this->actingAs($this->elif)->get(route('order-invoice', $order))->assertOk()
            ->assertSee('T.C. kimlik no.: ••••••••146')
            ->assertDontSee('10000000146');

        Storage::fake('local');
        Storage::disk('local')->put('invoices/ORD-2026-000287.pdf', '%PDF-1.4 sample');

        $this->actingAs($this->elif)->get(route('order-invoice', $order))->assertOk()
            ->assertDownload('ORD-2026-000287.pdf');
    }

    #[Test]
    public function another_customers_order_is_not_found(): void
    {
        $stranger = $this->stranger();
        $order = $this->order('ORD-2026-000321');

        $this->actingAs($stranger)->get(route('order-detail', $order))->assertNotFound();
        $this->actingAs($stranger)->get(route('order-invoice', $order))->assertNotFound();
        $this->actingAs($stranger)->get(route('order-cancel', $order))->assertNotFound();
        $this->actingAs($stranger)->post(route('order-cancel.store', $order), ['items' => [1]])->assertNotFound();
        $this->actingAs($stranger)->post(route('order-reorder', $order))->assertNotFound();
        $this->actingAs($stranger)->get(route('return-request', $this->order('ORD-2026-000287')))->assertNotFound();
    }

    #[Test]
    public function the_e_mail_reorder_link_opens_the_order_without_filling_the_cart(): void
    {
        $order = $this->order('ORD-2026-000203');

        $this->actingAs($this->elif)->get(route('order-reorder', $order))
            ->assertRedirect(route('order-detail', $order));

        $this->actingAs($this->stranger())->get(route('order-reorder', $order))->assertNotFound();
    }

    #[Test]
    public function reorder_puts_the_lines_back_in_the_cart(): void
    {
        $order = $this->order('ORD-2026-000203');

        $this->actingAs($this->elif)->post(route('order-reorder', $order))
            ->assertStatus(303)
            ->assertRedirect(route('cart'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('cart_items', ['product_variant_id' => $order->items()->value('product_variant_id')]);
    }
}
