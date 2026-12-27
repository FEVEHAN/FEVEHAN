<?php

namespace Tests\Feature\Pages\Services;

use App\Models\Setting;
use PHPUnit\Framework\Attributes\Test;

/**
 * The system status page: the live checks alone, and the panel's `status`
 * setting with the design system's example (pages_services.py › STATUS).
 */
class StatusPageTest extends ServicesPageTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 12, 18)->setTime(12, 0));
    }

    #[Test]
    public function without_a_setting_every_service_works_and_the_sections_are_empty(): void
    {
        $response = $this->get('/sistem-durumu/')->assertOk();

        $this->assertTitle($response, 'Sistem Durumu');
        $response
            ->assertSee('Web Sitesi ve Uygulama')
            ->assertSee('Canlı Destek')
            ->assertSee('Web Sitesi ve Uygulama, son 30 gün: %100 erişilebilir', false)
            ->assertDontSee('alert--warning', false)
            ->assertDontSee('status--warning">Gecikmeli', false)
            ->assertSee('Açık Olay Yok')
            ->assertSee('Planlı Bakım Yok')
            ->assertSee('Son 30 Günde Olay Yok');
    }

    #[Test]
    public function the_panel_setting_draws_the_design_system_example(): void
    {
        Setting::put('status', self::example());

        $this->get('/sistem-durumu/')
            ->assertOk()
            ->assertSee('<div class="alert alert--warning" role="status">', false)
            ->assertSee('Bir Serviste Gecikme Var')
            ->assertSee('Kargo takibi gecikmeli güncelleniyor. Siparişleriniz ve ödemeleriniz etkilenmiyor.')
            ->assertSee('<span class="status status--warning">Gecikmeli</span>', false)
            ->assertSee('Ödeme ve 3D Secure, son 30 gün: %99,96 erişilebilir, 1 günde sorun', false)
            ->assertSee('%99,40 erişilebilir', false)
            ->assertSee('Kargo Takibi Gecikmeli')
            ->assertSee('<span class="badge badge--warning">İzleniyor</span>', false)
            ->assertSee('16 Aralık 2026, 10:20’den beri', false)
            ->assertSee('<time class="text-semibold" datetime="2026-12-16T11:40:00+03:00">11:40</time> · Kargo firması düzeltme üzerinde çalışıyor; gecikme 2 saatin altında.', false)
            ->assertSee('Ödeme Altyapısı Bakımı')
            ->assertSee('<span class="badge badge--info">Planlandı</span>', false)
            ->assertSee('22 Aralık 2026, 03:00–04:00')
            ->assertSee('Ödeme Sayfası Yavaşladı')
            ->assertSee('11 Aralık 2026, 21:05–21:40')
            ->assertDontSee('Açık Olay Yok');

        $this->get('/en/status/')->assertOk()->assertSee('22 December 2026, 03:00–04:00 (Istanbul time)');
    }

    #[Test]
    public function finished_maintenance_and_old_incidents_leave_the_page(): void
    {
        $this->travelTo(now()->setDate(2027, 1, 20)->setTime(12, 0));
        $example = self::example();
        unset($example['incidents'][0]);
        Setting::put('status', $example);

        $this->get('/sistem-durumu/')
            ->assertOk()
            ->assertDontSee('Ödeme Altyapısı Bakımı')
            ->assertDontSee('Ödeme Sayfası Yavaşladı')
            ->assertSee('Planlı Bakım Yok')
            ->assertSee('Son 30 Günde Olay Yok');
    }

    #[Test]
    public function the_english_page_answers_in_english(): void
    {
        Setting::put('status', self::example());

        $response = $this->get('/en/status/')->assertOk();

        $this->assertTitle($response, 'System Status');
        $response
            ->assertSee('Shipment Tracking Delayed')
            ->assertSee('22 December 2026, 03:00–04:00')
            ->assertSee('<span class="status status--warning">Delayed</span>', false);
    }

    /**
     * The design system's example state.
     *
     * @return array<string, mixed>
     */
    public static function example(): array
    {
        $days = fn (array $minor = [], array $major = []): array => array_map(
            fn (int $i): string => in_array($i, $major, true) ? 'major' : (in_array($i, $minor, true) ? 'minor' : 'ok'),
            range(0, 29),
        );

        return [
            'services' => [
                'web' => ['state' => 'success', 'days' => $days(), 'uptime' => 100],
                'payment' => ['state' => 'success', 'days' => $days([23]), 'uptime' => 99.96],
                'shipping' => ['state' => 'warning', 'days' => $days([29]), 'uptime' => 99.40],
                'notifications' => ['state' => 'success', 'days' => $days(), 'uptime' => 100],
                'support' => ['state' => 'success', 'days' => $days([], [12]), 'uptime' => 99.10],
            ],
            'notice' => [
                'title' => ['tr' => 'Bir Serviste Gecikme Var', 'en' => 'One Service Is Delayed'],
                'text' => ['tr' => 'Kargo takibi gecikmeli güncelleniyor. Siparişleriniz ve ödemeleriniz etkilenmiyor.', 'en' => 'Shipment tracking is updating late. Your orders and payments are not affected.'],
            ],
            'incidents' => [
                [
                    'id' => 'inc-1',
                    'title' => ['tr' => 'Kargo Takibi Gecikmeli', 'en' => 'Shipment Tracking Delayed'],
                    'state' => 'monitoring',
                    'started_at' => '2026-12-16 10:20',
                    'resolved_at' => null,
                    'text' => ['tr' => 'Kargo firmasının sisteminden gelen durum bilgileri yaklaşık 2 saat gecikiyor. Gönderileriniz etkilenmiyor; yalnızca takip sayfası geç güncelleniyor.', 'en' => 'Status updates from the carrier’s system are about 2 hours late. Your shipments are not affected; only the tracking page updates late.'],
                    'updates' => [
                        ['at' => '2026-12-16 10:20', 'text' => ['tr' => 'Gecikme fark edildi, kargo firmasına bildirildi.', 'en' => 'Delay noticed and reported to the carrier.']],
                        ['at' => '2026-12-16 11:40', 'text' => ['tr' => 'Kargo firması düzeltme üzerinde çalışıyor; gecikme 2 saatin altında.', 'en' => 'The carrier is working on a fix; the delay is under 2 hours.']],
                    ],
                ],
                [
                    'id' => 'inc-2',
                    'title' => ['tr' => 'Ödeme Sayfası Yavaşladı', 'en' => 'Checkout Slowed Down'],
                    'state' => 'resolved',
                    'started_at' => '2026-12-11 21:05',
                    'resolved_at' => '2026-12-11 21:40',
                    'text' => ['tr' => 'Bir bankanın 3D Secure servisi yavaş yanıt verdi; bu sürede başarısız olan ödemelerden para çekilmedi.', 'en' => 'One bank’s 3D Secure service responded slowly; no money was taken for payments that failed during this time.'],
                    'updates' => [
                        ['at' => '2026-12-11 21:40', 'text' => ['tr' => 'Banka servisi normale döndü.', 'en' => 'The bank’s service returned to normal.']],
                        ['at' => '2026-12-11 21:05', 'text' => ['tr' => 'Ödeme sayfası yavaşladı; banka bilgilendirildi.', 'en' => 'The payment page slowed down; the bank was informed.']],
                    ],
                ],
            ],
            'maintenance' => [
                [
                    'id' => 'mt-1',
                    'title' => ['tr' => 'Ödeme Altyapısı Bakımı', 'en' => 'Payment Infrastructure Maintenance'],
                    'starts_at' => '2026-12-22 03:00',
                    'ends_at' => '2026-12-22 04:00',
                    'text' => ['tr' => 'Bu saatlerde kartla ödeme birkaç dakika kesilebilir; sepetiniz ve siparişleriniz korunur.', 'en' => 'Card payments may stop for a few minutes during these hours; your cart and orders are kept.'],
                ],
            ],
        ];
    }
}
