<?php

namespace Tests\Feature\Mail;

use App\Enums\ReturnResolution;
use App\Enums\ReturnStatus;
use App\Enums\ShipmentStatus;
use App\Mail\ExchangeShipped;
use App\Mail\Refund;
use App\Mail\ReturnArrived;
use App\Mail\ReturnLabel;
use App\Mail\ReturnReceived;
use App\Mail\ReturnRejected;
use App\Models\GiftReceipt;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ReturnRequest;
use Carbon\CarbonImmutable;

/**
 * Return and exchange e-mails (75-emails.md › İade ve değişim) against
 * the design system, Turkish and English. All on Elif's ORD-2026-000287:
 * IAD-2026-000045 (Kuru Gül, refund, seeded), IAD-2026-000044 (Kuru Gül
 * for Sıcak Amber) and IAD-2026-000046 (Yeşil İncir, rejected).
 */
class ReturnMailsTest extends MailTestCase
{
    /** The reason the team wrote, in each language. */
    private const REASONS = [
        'tr' => 'Oda spreyinin ambalajı açılmış ve yaklaşık yarısı kullanılmış. Hijyen nedeniyle ambalajı açılmış oda spreyleri cayma hakkı kapsamı dışındadır (Mesafeli Sözleşmeler Yönetmeliği, madde 15/ç).',
        'en' => 'The room spray’s packaging has been opened and about half of it has been used. For reasons of hygiene, room sprays with opened packaging are excluded from the right of withdrawal (Distance Contracts Regulation, Article 15/ç).',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00'));
    }

    private function returnRequest(string $number): ReturnRequest
    {
        return ReturnRequest::query()->where('number', $number)->firstOrFail();
    }

    private function order(): Order
    {
        return Order::query()->where('number', 'ORD-2026-000287')->firstOrFail();
    }

    /** @param  array<string, mixed>  $attributes */
    private function newReturn(string $number, string $slug, string $size, array $attributes = [], ?int $exchangeVariant = null): ReturnRequest
    {
        $order = $this->order();
        $line = $order->items->first(fn (OrderItem $item): bool => $item->sku === $this->variant($slug, $size)->sku);
        $return = ReturnRequest::query()->forceCreate([
            'number' => $number,
            'order_id' => $order->id,
            'user_id' => $order->user_id,
            'status' => ReturnStatus::Requested,
            'resolution' => ReturnResolution::Refund,
            'reason' => 'disliked_scent',
            'refund_to' => 'original',
            'return_method' => 'drop_off',
            'carrier' => 'yurtici',
            ...$attributes,
        ]);
        $return->items()->create(['order_item_id' => $line->id, 'quantity' => 1, 'exchange_variant_id' => $exchangeVariant]);

        return $return;
    }

    /** IAD-2026-000044: Kuru Gül back, Sıcak Amber 200 ml out. */
    private function exchange(array $attributes = []): ReturnRequest
    {
        return $this->newReturn('IAD-2026-000044', 'kuru-gul', '200 ml', [
            'status' => ReturnStatus::InTransit,
            'resolution' => ReturnResolution::Exchange,
            'return_code' => 'YK-44 172 209',
            'return_code_expires_at' => '2026-12-23',
            ...$attributes,
        ], $this->variant('sicak-amber', '200 ml')->id);
    }

    /** Both languages, each from a fresh record. */
    private function assertBothLanguages(callable $mail): void
    {
        $this->assertMatchesDesign($mail());
        $this->assertMatchesDesign($mail(), 'en');
    }

    public function test_return_received_matches_the_design_system(): void
    {
        $this->assertBothLanguages(fn (): ReturnReceived => new ReturnReceived($this->returnRequest('IAD-2026-000045')));
    }

    public function test_return_received_for_a_pickup_has_no_branch_step(): void
    {
        $this->returnRequest('IAD-2026-000045')->update(['return_method' => 'pickup']);
        $html = (new ReturnReceived($this->returnRequest('IAD-2026-000045')))->render();

        $this->assertStringContainsString('Kurye ürünü adresinizden ücretsiz alacak.', $html);
        $this->assertStringContainsString('2. Kurye geldiğinde paketi teslim edin.', $html);
        $this->assertStringNotContainsString('şubesine ücretsiz teslim edin', $html);
    }

    public function test_return_label_matches_the_design_system(): void
    {
        $this->exchange();

        $this->assertBothLanguages(fn (): ReturnLabel => new ReturnLabel($this->returnRequest('IAD-2026-000044')));
    }

    public function test_a_renewed_code_does_not_say_the_return_was_just_approved(): void
    {
        $return = $this->newReturn('IAD-2026-000047', 'yesil-incir', '100 ml', ['return_code' => 'YK-47 118 220', 'return_code_expires_at' => '2026-12-23']);

        (new ReturnLabel($return, renewed: true))
            ->assertSeeInHtml('İadeniz için yeni kodunuz hazır.')
            ->assertSeeInHtml('YK-47 118 220')
            ->assertDontSeeInHtml('İade talebinizi onayladık.');
    }

    public function test_exchange_shipped_matches_the_design_system(): void
    {
        $return = $this->exchange(['status' => ReturnStatus::Exchanged, 'tracking_number' => '123456789055']);
        $return->order->shipments()->create([
            'carrier' => 'yurtici',
            'tracking_number' => '123456789055',
            'status' => ShipmentStatus::Shipped,
            'shipped_at' => now(),
        ]);
        $exchangeLine = $return->items->first();
        $exchangeLine->exchangeVariant->update(['price' => $exchangeLine->orderItem->unit_price]);

        $this->assertBothLanguages(fn (): ExchangeShipped => new ExchangeShipped($this->returnRequest('IAD-2026-000044')));
    }

    public function test_exchange_shipped_shows_a_price_difference(): void
    {
        $return = $this->exchange(['status' => ReturnStatus::Exchanged, 'tracking_number' => '123456789055']);
        $line = $return->items->first();
        $line->exchangeVariant->update(['price' => $line->orderItem->unit_price + 10000]);
        $html = (new ExchangeShipped($this->returnRequest('IAD-2026-000044')))->render();

        $this->assertStringContainsString(money(10000), $html);
        $this->assertStringContainsString('Fiyat farkını ödeme ya da iade olarak ayrıca bildireceğiz.', $html);
    }

    public function test_return_arrived_matches_the_design_system(): void
    {
        $this->assertBothLanguages(fn (): ReturnArrived => new ReturnArrived($this->returnRequest('IAD-2026-000045')));
    }

    public function test_refund_matches_the_design_system(): void
    {
        $this->returnRequest('IAD-2026-000045')->update(['status' => ReturnStatus::Refunded, 'refunded_at' => now()]);

        $this->assertBothLanguages(fn (): Refund => new Refund($this->returnRequest('IAD-2026-000045')));
    }

    public function test_refund_to_the_gift_card_balance_says_so(): void
    {
        $this->returnRequest('IAD-2026-000045')->update(['refund_to' => 'store_credit']);
        $mail = new Refund($this->returnRequest('IAD-2026-000045'));
        $html = $mail->render();

        $this->assertSame('Tutar hediye kartı bakiyenize eklendi.', $mail->preheader());
        $this->assertStringContainsString('bedelini hediye kartı bakiyenize ekledik.', $html);
        $this->assertStringContainsString('Hediye Kartı Bakiyesi', $html);
        $this->assertStringNotContainsString('ekstrenize', $html);
    }

    public function test_refund_of_an_order_given_back_before_names_no_amount(): void
    {
        $this->returnRequest('IAD-2026-000045')->update(['status' => ReturnStatus::Refunded, 'refund_amount' => 0, 'gift_card_amount' => 0]);
        $mail = new Refund($this->returnRequest('IAD-2026-000045'));

        $this->assertSame('Ürününüz bize ulaştı, iadeniz tamamlandı.', $mail->preheader());
        $mail->assertSeeInHtml('Siparişin tutarı daha önce iade edildi; bu iade için ayrıca ödeme yapılmaz.')
            ->assertDontSeeInHtml(money(0))
            ->assertDontSeeInHtml('ekstrenize');
    }

    public function test_the_gifts_recipient_reads_no_price_and_no_order_number(): void
    {
        $receipt = GiftReceipt::factory()->for($this->order())->create();
        $this->returnRequest('IAD-2026-000045')->update([
            'gift_receipt_id' => $receipt->id, 'contact_name' => 'Deniz Aksoy', 'contact_email' => 'deniz@example.com',
            'refund_to' => 'store_credit', 'refund_amount' => 134100, 'status' => ReturnStatus::Refunded,
        ]);
        $return = $this->returnRequest('IAD-2026-000045');

        foreach ([new ReturnReceived($return), new ReturnArrived($return), new Refund($return)] as $mail) {
            $mail->assertTo('deniz@example.com')
                ->assertSeeInHtml('IAD-2026-000045')
                ->assertDontSeeInHtml(money(134100))
                ->assertDontSeeInHtml('ORD-2026-000287');
        }

        (new Refund($return))->assertSeeInHtml('Bedelini hediye kartı olarak bu adrese ayrı bir e-postayla gönderiyoruz.');
    }

    public function test_return_rejected_matches_the_design_system(): void
    {
        $this->newReturn('IAD-2026-000046', 'yesil-incir', '100 ml', ['status' => ReturnStatus::Rejected, 'reject_reason' => self::REASONS['tr']]);

        $this->assertMatchesDesign(new ReturnRejected($this->returnRequest('IAD-2026-000046'), self::REASONS['tr']));
        $this->assertMatchesDesign(new ReturnRejected($this->returnRequest('IAD-2026-000046'), self::REASONS['en']), 'en');
    }

    public function test_return_rejected_reads_the_stored_reason(): void
    {
        $this->newReturn('IAD-2026-000046', 'yesil-incir', '100 ml', ['status' => ReturnStatus::Rejected, 'reject_reason' => self::REASONS['tr']]);

        $this->assertStringContainsString('Hijyen nedeniyle', (new ReturnRejected($this->returnRequest('IAD-2026-000046')))->render());
    }
}
