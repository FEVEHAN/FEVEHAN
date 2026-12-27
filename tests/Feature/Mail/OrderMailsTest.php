<?php

namespace Tests\Feature\Mail;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Mail\CancelRequestReceived;
use App\Mail\InvoiceReady;
use App\Mail\OrderCancelled;
use App\Mail\OrderConfirmation;
use App\Mail\OrderUpdated;
use App\Mail\PaymentIncomplete;
use App\Mail\PaymentLink;
use App\Mail\PaymentReceived;
use App\Mail\TransferCancelled;
use App\Mail\TransferInstructions;
use App\Mail\TransferReminder;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Order and payment e-mails (75-emails.md › Sipariş) against the design
 * system, Turkish and English. The samples are Elif's orders: 318 as
 * seeded, 319 the same basket paid by transfer, 322 the same basket
 * unpaid, 323 the damaged Bal ve Vanilya.
 */
class OrderMailsTest extends MailTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
        $this->travelTo(CarbonImmutable::parse('2026-12-16 14:00'));
    }

    private function order(string $number): Order
    {
        return Order::query()->where('number', $number)->firstOrFail();
    }

    /**
     * A new order copied from a seeded one, with its lines and payments.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function copy(string $from, string $number, array $attributes = [], bool $payments = true): Order
    {
        $source = $this->order($from);
        $order = $source->replicate();
        $order->forceFill(['number' => $number, ...$attributes])->save();

        foreach ($source->items as $item) {
            $item->replicate()->forceFill(['order_id' => $order->id])->save();
        }

        if ($payments) {
            foreach ($source->payments as $payment) {
                $payment->replicate()->forceFill(['order_id' => $order->id])->save();
            }
        }

        return $order->fresh();
    }

    /** 319: the 318 basket by transfer, 3% off (2.924,55 TL), due 21 December 23:59. */
    private function transferOrder(array $attributes = []): Order
    {
        return $this->copy('ORD-2026-000318', 'ORD-2026-000319', [
            'status' => OrderStatus::PendingPayment,
            'payment_method' => PaymentMethod::BankTransfer,
            'payment_status' => PaymentStatus::Pending,
            'transfer_discount' => 9045,
            'grand_total' => 292455,
            'paid_at' => null,
            'shipped_at' => null,
            'transfer_due_at' => '2026-12-21 23:59',
            ...$attributes,
        ], payments: false);
    }

    /** Both languages, each from a fresh record. */
    private function assertBothLanguages(callable $mail): void
    {
        $this->assertMatchesDesign($mail());
        $this->assertMatchesDesign($mail(), 'en');
    }

    public function test_order_confirmation_matches_the_design_system(): void
    {
        $this->order('ORD-2026-000318')->update(['estimated_delivery_to' => '2026-12-18']);

        $this->assertBothLanguages(fn (): OrderConfirmation => new OrderConfirmation($this->order('ORD-2026-000318')));
    }

    public function test_transfer_instructions_match_the_design_system(): void
    {
        $this->transferOrder();

        $this->assertBothLanguages(fn (): TransferInstructions => new TransferInstructions($this->order('ORD-2026-000319')));
    }

    public function test_transfer_reminder_matches_the_design_system(): void
    {
        $this->transferOrder();

        $this->assertBothLanguages(fn (): TransferReminder => new TransferReminder($this->order('ORD-2026-000319')));
    }

    public function test_payment_received_matches_the_design_system(): void
    {
        $this->transferOrder([
            'status' => OrderStatus::Processing,
            'payment_status' => PaymentStatus::Paid,
            'paid_at' => '2026-12-16 11:20',
            'estimated_delivery_from' => '2026-12-18',
            'estimated_delivery_to' => '2026-12-19',
        ]);

        $this->assertBothLanguages(fn (): PaymentReceived => new PaymentReceived($this->order('ORD-2026-000319')));
    }

    public function test_transfer_cancelled_lists_what_was_ordered(): void
    {
        $order = $this->transferOrder(['status' => OrderStatus::Cancelled, 'subtotal' => 125000, 'discount_total' => 0]);
        $order->items->each(fn (OrderItem $item) => $item->sku === $order->items->first()->sku
            ? $item->forceFill(['quantity' => 1, 'line_total' => $item->unit_price])->save()
            : $item->delete());

        $this->assertBothLanguages(fn (): TransferCancelled => new TransferCancelled($this->order('ORD-2026-000319')));
    }

    public function test_payment_incomplete_matches_the_design_system(): void
    {
        $this->copy('ORD-2026-000318', 'ORD-2026-000322', [
            'status' => OrderStatus::PendingPayment,
            'payment_status' => PaymentStatus::Failed,
            'paid_at' => null,
            'shipped_at' => null,
        ], payments: false);

        $this->assertBothLanguages(fn (): PaymentIncomplete => new PaymentIncomplete($this->order('ORD-2026-000322')));
    }

    public function test_payment_link_matches_the_design_system(): void
    {
        $this->copy('ORD-2026-000318', 'ORD-2026-000322', [
            'status' => OrderStatus::PendingPayment,
            'payment_status' => PaymentStatus::Pending,
            'paid_at' => null,
            'shipped_at' => null,
            'gift_wrap' => false,
        ], payments: false);
        $until = CarbonImmutable::parse('2026-12-18 23:59:59');

        $this->assertBothLanguages(fn (): PaymentLink => new PaymentLink($this->order('ORD-2026-000322'), null, $until));
    }

    public function test_payment_link_reads_its_deadline_from_the_signed_link(): void
    {
        $order = $this->order('ORD-2026-000318');
        $url = 'https://fevehan.com/odeme/ord-2026-000318/?expires='.CarbonImmutable::parse('2026-12-18 23:59:59')->getTimestamp().'&signature=abc';
        $mail = new PaymentLink($order, $url);

        $this->assertSame('2026-12-18 23:59', $mail->deadline()->format('Y-m-d H:i'));
        $this->assertSame('Bağlantı 18 Aralık 2026, 23:59’a kadar geçerli.', $mail->preheader());
        $this->assertStringContainsString('href="'.e($url).'"', $mail->render());
    }

    public function test_order_updated_matches_the_design_system(): void
    {
        $this->order('ORD-2026-000318')->update(['estimated_delivery_to' => '2026-12-18']);
        $changes = ['shipping_address' => [
            'from' => ['title' => 'Ev', 'lines' => ['Caferağa Mah. Moda Cad. No.: 12 D.: 4', 'Kadıköy / İstanbul']],
            'to' => ['title' => 'İş', 'lines' => ['Levent Mah. Büyükdere Cad. No.: 185', 'Levent / İstanbul']],
        ]];

        $this->assertBothLanguages(fn (): OrderUpdated => new OrderUpdated($this->order('ORD-2026-000318'), $changes));
    }

    public function test_order_updated_reads_the_changes_the_store_makes(): void
    {
        $order = $this->order('ORD-2026-000318');
        $order->update(['estimated_delivery_from' => '2026-12-19', 'estimated_delivery_to' => '2026-12-20']);
        $html = (new OrderUpdated($order->fresh(), [
            'estimated_delivery_from' => ['from' => '2026-12-17', 'to' => '2026-12-19'],
            'estimated_delivery_to' => ['from' => '2026-12-18', 'to' => '2026-12-20'],
            'carrier' => ['from' => 'yurtici', 'to' => 'aras'],
            'shipping_address' => ['from' => ['Caferağa Mah. Moda Cad. No.: 12 D.: 4', 'Kadıköy / İstanbul'], 'to' => ['Caferağa Mah. Moda Cad. No.: 14', 'Kadıköy / İstanbul']],
        ]))->render();

        $this->assertStringContainsString('Caferağa Mah. Moda Cad. No.: 14, Kadıköy / İstanbul', $html);
        $this->assertStringContainsString('19–20 Aralık', $html);
        $this->assertStringContainsString('17–18 Aralık', $html);
        $this->assertStringContainsString((string) config('shop.carriers.aras'), $html);
        $this->assertStringContainsString('Tutar değişmedi.</p>', $html);

        $refund = new OrderUpdated($order->fresh(), ['refund' => ['from' => null, 'to' => 25000, 'reason' => 'Eksik ürün']]);
        $this->assertSame('Siparişinizde değişiklik yaptık.', $refund->preheader());
        $this->assertStringContainsString('250,00', $refund->render());
    }

    public function test_order_updated_lists_what_was_taken_out_and_where_its_price_goes(): void
    {
        $order = $this->order('ORD-2026-000321');
        $changes = [
            'lines' => ['from' => null, 'to' => [['name' => ['tr' => 'Kuru Gül', 'en' => 'Dried Rose'], 'quantity' => 2]], 'reason' => 'Vazgeçtim'],
            'refund' => ['from' => null, 'to' => 125000, 'gift_card' => 25000],
            'points' => ['from' => null, 'to' => 40],
            'grand_total' => ['from' => $order->grand_total + 125000, 'to' => $order->grand_total],
        ];

        (new OrderUpdated($order, $changes))->assertSeeInOrderInHtml([
            'Çıkarılan Ürün', 'Kuru Gül × 2', 'Neden', 'Vazgeçtim', 'İade Tutarı', money(125000), money(100000), 'Hediye Kartı', money(25000), 'Yeni Toplam', money($order->grand_total),
            money(25000).', siparişte kullandığınız hediye kartına geri yüklendi.',
        ]);
        (new OrderUpdated($order, $changes))->locale('en')->assertSeeInOrderInHtml([
            'Item Removed', 'Dried Rose × 2', 'Reason', 'I Changed My Mind', 'Refund Amount', money(125000, true, 'en'), 'New Total', money($order->grand_total, true, 'en'),
        ]);
    }

    public function test_order_updated_confirms_an_added_product_with_its_own_contracts(): void
    {
        $order = $this->order('ORD-2026-000318');
        $order->update(['estimated_delivery_from' => '2026-12-17', 'estimated_delivery_to' => '2026-12-18', 'grand_total' => $order->grand_total + 19000]);
        OrderItem::factory()->for($order)->create(['name' => ['tr' => 'Fitil Makası', 'en' => 'Wick Trimmer'], 'variant_name' => null, 'unit_price' => 19000, 'line_total' => 19000, 'options' => ['add_on' => true]]);
        $mail = new OrderUpdated($order->fresh(), [
            'added' => ['from' => null, 'to' => [['name' => ['tr' => 'Fitil Makası', 'en' => 'Wick Trimmer'], 'quantity' => 1]], 'amount' => 19000],
            'grand_total' => ['from' => $order->grand_total - 19000, 'to' => $order->grand_total],
        ]);

        $this->assertSame('Siparişinize bir ürün eklendi.', $mail->preheader());
        $mail->assertSeeInOrderInHtml([
            'İsteğiniz üzerine', 'Eklenen Ürün', 'Fitil Makası × 1', 'Ödenen Tutar', money(19000), 'Yeni Toplam', money($order->grand_total),
            'Ürün siparişinizle aynı kutuda gelir. Teslim tarihi aynı: 17–18 Aralık.',
        ]);

        $files = collect($mail->attachments())->mapWithKeys(fn (Attachment $file): array => [$file->as => $file->attachWith(fn (string $path): string => $path, fn (Closure $data): string => $data())]);
        $this->assertSame(['on-bilgilendirme-formu-ord-2026-000318.html', 'mesafeli-satis-sozlesmesi-ord-2026-000318.html'], $files->keys()->all());
        $this->assertStringContainsString('Fitil Makası, 1 adet, '.money(19000).'.', $files->first());
        $this->assertStringContainsString(money(19000).' (KDV dâhil), kartla tek çekim.', $files->first());
        $this->assertStringContainsString('Toplam '.money(19000).' (KDV dâhil)', $files->last());
        $this->assertSame([], (new OrderUpdated($order, ['phone' => ['from' => '1', 'to' => '2']]))->attachments());
    }

    public function test_a_refund_to_a_card_the_provider_did_not_name_says_your_card(): void
    {
        $order = $this->order('ORD-2026-000321');
        $order->payments()->update(['provider' => 'paytr', 'card_brand' => null, 'card_last4' => null]);

        (new CancelRequestReceived($order->fresh()))->assertSeeInOrderInHtml(['Yöntem', 'Kartınız', 'İptal onaylanınca tutarı kartınıza iade ederiz;']);
    }

    public function test_order_updated_says_what_an_unpaid_order_costs_now(): void
    {
        $order = $this->transferOrder();
        $changes = ['lines' => ['from' => null, 'to' => [['name' => ['tr' => 'Kuru Gül'], 'quantity' => 1]], 'reason' => 'Vazgeçtim'], 'grand_total' => ['from' => 400000, 'to' => 292455]];

        (new OrderUpdated($order, $changes))
            ->assertSeeInHtml('Havalede göndereceğiniz yeni tutar: '.money(292455).'.')
            ->assertDontSeeInHtml('İade Tutarı');
    }

    public function test_cancel_request_received_matches_the_design_system(): void
    {
        $this->assertBothLanguages(fn (): CancelRequestReceived => new CancelRequestReceived($this->order('ORD-2026-000321')));
    }

    public function test_order_cancelled_matches_the_design_system(): void
    {
        $variant = $this->variant('bal-ve-vanilya');
        $variant->update(['stock' => 0]);
        $order = $this->copy('ORD-2026-000318', 'ORD-2026-000323', [
            'status' => OrderStatus::Cancelled,
            'payment_status' => PaymentStatus::Refunded,
            'subtotal' => $variant->price,
            'discount_total' => 0,
            'coupon_code' => null,
            'gift_wrap' => false,
            'grand_total' => $variant->price,
            'shipped_at' => null,
            'cancelled_at' => '2026-12-16 10:00',
            'cancel_reason' => 'depodaki son ürün hasarlı çıktığı için',
        ]);
        $order->items()->delete();
        OrderItem::query()->create([
            'order_id' => $order->id,
            'product_id' => $variant->product_id,
            'product_variant_id' => $variant->id,
            'name' => $variant->product->getTranslations('name'),
            'variant_name' => $variant->getTranslations('name'),
            'sku' => $variant->sku,
            'unit_price' => $variant->price,
            'quantity' => 1,
            'line_total' => $variant->price,
        ]);
        $order->payments()->update(['amount' => $variant->price]);

        $this->assertBothLanguages(fn (): OrderCancelled => new OrderCancelled($this->order('ORD-2026-000323')));
    }

    /** @return array<string, array{string, string, string}> */
    public static function endedByOthers(): array
    {
        return [
            'the customer asked' => ['customer', 'İsteğiniz üzerine ORD-2026-000321 numaralı siparişinizi iptal ettik.', 'Siparişi Görüntüle'],
            'the payment never came' => ['payment', 'ORD-2026-000321 numaralı siparişinizin ödemesi alınamadı; siparişinizi iptal ettik.', 'Yeniden Sipariş Ver'],
            'nobody collected it' => ['pickup_expired', 'mağazada 7 gün bekledi ama teslim alınmadı; süresi dolduğu için iptal ettik.', 'Yeniden Sipariş Ver'],
        ];
    }

    #[DataProvider('endedByOthers')]
    public function test_order_cancelled_does_not_apologise_for_what_the_shop_did_not_do(string $reason, string $sentence, string $action): void
    {
        config(['payments.pickup.hold_days' => 7]);

        (new OrderCancelled($this->order('ORD-2026-000321'), $reason))
            ->assertSeeInHtml($sentence)
            ->assertSeeInHtml($action)
            ->assertDontSeeInHtml('Özür dileriz');
    }

    public function test_order_cancelled_names_each_part_of_the_refund_and_the_gift_card_that_stays(): void
    {
        $mail = new OrderCancelled($this->order('ORD-2026-000321'), 'store', ['money' => 100000, 'gift_card' => 25000, 'kept' => 50000]);

        $mail->assertSeeInOrderInHtml(['İade Tutarı', money(125000), money(100000), 'Hediye Kartı', money(25000)])
            ->assertSeeInHtml('harcama yapıldığı için kartın bedeli iade edilmedi; kart kalan bakiyesiyle geçerli.')
            ->assertDontSeeInHtml('tutarın tamamını iade ediyoruz');
        $this->assertSame('Siparişinizi iptal ettik.', $mail->preheader());
    }

    public function test_order_cancelled_without_a_written_reason_or_payment(): void
    {
        $order = $this->order('ORD-2026-000321');
        $order->forceFill(['paid_at' => null, 'cancel_reason' => 'Mağaza İptali'])->save();
        $mail = new OrderCancelled($order->fresh());

        $this->assertSame('Siparişinizi iptal ettik.', $mail->preheader());
        $this->assertStringContainsString('numaralı siparişinizdeki Beyaz Ada Çayı ve Kuru Gül gönderilemiyor. Siparişinizi iptal ettik.</p>', $mail->render());
    }

    public function test_invoice_ready_matches_the_design_system(): void
    {
        $pdf = storage_path('framework/testing/invoice-ready.pdf');
        File::ensureDirectoryExists(dirname($pdf));
        File::put($pdf, '%PDF-1.4');
        $this->order('ORD-2026-000318')->forceFill(['invoiced_at' => '2026-12-16 09:00'])->save();

        $this->assertBothLanguages(fn (): InvoiceReady => new InvoiceReady($this->order('ORD-2026-000318'), null, $pdf));

        $mail = new InvoiceReady($this->order('ORD-2026-000318'), null, $pdf);
        $mail->assertHasAttachment(Attachment::fromPath($pdf)->as('EAR2026000000318.pdf')->withMime('application/pdf'));

        File::delete($pdf);
    }

    public function test_invoice_ready_without_the_pdf_links_the_download(): void
    {
        $order = $this->order('ORD-2026-000318');
        $order->forceFill(['invoice_number' => 'GIB2026000000042'])->save();
        $mail = new InvoiceReady($order->fresh());

        $this->assertSame('Faturanız hazır.', $mail->preheader());
        $this->assertSame([], $mail->attachments());
        $this->assertStringContainsString('GIB2026000000042', $mail->render());
        $this->assertStringContainsString('Faturayı aşağıdaki bağlantıdan indirebilirsiniz.', $mail->render());
    }

    public function test_payment_lines_come_from_the_card(): void
    {
        $order = $this->order('ORD-2026-000321');

        $this->assertInstanceOf(Payment::class, $order->payments->first());
        $this->assertStringContainsString('•••• ', (new CancelRequestReceived($order))->render());
    }
}
