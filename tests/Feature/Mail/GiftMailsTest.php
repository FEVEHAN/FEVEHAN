<?php

namespace Tests\Feature\Mail;

use App\Mail\GiftCardReceived;
use App\Mail\GiftCardSent;
use App\Mail\GiftOrderShipped;
use App\Models\GiftCard;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;

/**
 * Gift e-mails (75-emails.md › Hediye) against the design system, Turkish
 * and English: the card to its recipient, the note to its buyer, the gift
 * parcel to its recipient without prices.
 */
class GiftMailsTest extends MailTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
    }

    private function elif(): User
    {
        return User::query()->where('email', 'elif.demir@fevehan.com')->firstOrFail();
    }

    private function order(string $number): Order
    {
        return Order::query()->where('number', $number)->firstOrFail();
    }

    public function test_gift_card_received_matches_the_design_system(): void
    {
        $card = GiftCard::query()->where('code', 'HK7Q-2M9X-4PLD')->firstOrFail();
        $card->update(['expires_at' => '2028-12-24']);

        $this->assertMatchesDesign(new GiftCardReceived($card));

        $card->update(['message' => 'Congratulations on your new home! I thought you should choose its scent yourself.']);
        $this->assertMatchesDesign(new GiftCardReceived($card->fresh()), 'en');
    }

    public function test_gift_card_received_goes_to_the_recipient_with_the_signed_card_page(): void
    {
        $card = GiftCard::query()->where('code', 'HK7Q-2M9X-4PLD')->firstOrFail();
        $mail = new GiftCardReceived($card);

        $mail->assertTo('elif.demir@fevehan.com');
        $mail->assertHasSubject('Ayşe Size Bir Hediye Kartı Gönderdi');
        $mail->assertSeeInHtml('/hediye-kartiniz/?', false);
        $mail->assertSeeInHtml('signature=', false);
    }

    public function test_gift_card_sent_matches_the_design_system(): void
    {
        $order = Order::factory()->create([
            'number' => 'ORD-2026-000317',
            'user_id' => $this->elif()->id,
            'email' => 'elif.demir@fevehan.com',
            'billing_address' => ['first_name' => 'Elif', 'last_name' => 'Demir'],
        ]);
        $item = OrderItem::factory()->create(['order_id' => $order->id]);
        $card = GiftCard::factory()->create([
            'code' => 'ZK4M-7QPA-3RTW',
            'initial_amount' => 100000,
            'balance' => 100000,
            'user_id' => $this->elif()->id,
            'recipient_name' => 'Zeynep Kaya',
            'recipient_email' => 'zeynep.kaya@fevehan.com',
            'sender_name' => 'Elif Demir',
            'deliver_at' => '2026-12-16 09:00',
            'delivered_at' => '2026-12-16 09:00',
            'order_item_id' => $item->id,
        ]);

        $mail = new GiftCardSent($card);
        $mail->assertTo('elif.demir@fevehan.com');
        $this->assertMatchesDesign($mail);
        $this->assertMatchesDesign(new GiftCardSent($card->fresh()), 'en');
    }

    public function test_gift_order_shipped_matches_the_design_system_without_prices(): void
    {
        $order = $this->order('ORD-2026-000318');
        $order->update([
            'shipping_address' => ['first_name' => 'Zeynep', 'last_name' => 'Kaya'] + $order->shipping_address,
            'billing_address' => ['first_name' => 'Ayşe', 'last_name' => 'Kaya'] + ($order->billing_address ?? []),
            'gift_message' => 'Yeni evin hep güzel koksun. Mutlu yıllar!',
            'carrier' => 'yurtici',
            'tracking_number' => '123456789012',
            'estimated_delivery_from' => '2026-12-17',
            'estimated_delivery_to' => '2026-12-18',
        ]);

        $mail = new GiftOrderShipped($order, 'zeynep.kaya@fevehan.com');
        $mail->assertTo('zeynep.kaya@fevehan.com');
        $this->assertMatchesDesign($mail);

        $order->update(['gift_message' => 'May your new home always smell lovely. Happy New Year!']);
        $english = new GiftOrderShipped($order->fresh(), 'zeynep.kaya@fevehan.com');
        $this->assertMatchesDesign($english, 'en');
        $english->assertDontSeeInHtml('TL');
    }
}
