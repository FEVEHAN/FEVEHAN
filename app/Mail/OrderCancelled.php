<?php

namespace App\Mail;

use App\Domain\Orders\RefundDestination;
use App\Domain\Orders\StorePickup;
use App\Mail\Support\MailLines;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Support\Collection;

/**
 * Sipariş gönderilmeden iptal edildi; ödenen tutar iade ediliyor. Olay: OrderCancelled (transfer_expired dışında).
 *
 * The words follow the reason (OrderStatusTransitions::CANCEL_REASONS):
 * store, the shop cannot send it (Mesafeli Sözleşmeler Yönetmeliği, madde
 * 18) and apologises; customer, it was asked for; payment, the payment
 * could not be taken; pickup_expired, nobody came for it at the shop.
 *
 * The order's cancel_reason is part of the shop's sentence when it is
 * written as a Turkish causal clause ("depodaki son ürün hasarlı çıktığı
 * için"), else it has its own row; it is translated like any text, so the
 * usual reasons have their English.
 *
 * Design system: design-system/emails/order-cancelled.html (75-emails.md).
 */
class OrderCancelled extends ShopMailable
{
    /** @param  array{money: int, gift_card: int, kept: int}|null  $refund  what went back (OrderCancelled event); null for all that was paid */
    public function __construct(
        public Order $order,
        public string $reasonCode = 'store',
        public ?array $refund = null,
    ) {
        $this->locale($order->locale);
    }

    public function subjectLine(): string
    {
        return __('Siparişiniz İptal Edildi · :number', ['number' => $this->order->number]);
    }

    public function preheader(): string
    {
        return match (true) {
            $this->reasonCode === 'customer' => __('İsteğiniz üzerine siparişinizi iptal ettik.'),
            $this->reasonCode === 'payment' => __('Ödeme alınamadığı için siparişinizi iptal ettik.'),
            $this->reasonCode === 'pickup_expired' => __('Mağazadan teslim süresi dolduğu için siparişinizi iptal ettik.'),
            $this->paysAllBack() => __('Ürün gönderilemediği için siparişi iptal ettik; ödediğiniz tutarın tamamını iade ediyoruz.'),
            default => __('Siparişinizi iptal ettik.'),
        };
    }

    /** What goes back and where (nothing for an order that was not paid). */
    public function destination(): RefundDestination
    {
        $paid = $this->order->paid_at !== null;

        return new RefundDestination(
            $this->order,
            $this->refund['money'] ?? ($paid ? (int) $this->order->payable_amount : 0),
            $this->refund['gift_card'] ?? ($paid ? (int) $this->order->gift_card_total : 0),
        );
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::orderRecipient($this->order)];
    }

    protected function data(): array
    {
        $items = $this->items();
        $back = $this->destination();
        $byStore = ! in_array($this->reasonCode, ['customer', 'payment', 'pickup_expired'], true);
        $reason = $byStore || $this->reasonCode === 'customer' ? static::reasonText($this->order->cancel_reason) : null;
        $clause = $byStore ? $this->reasonClause() : null;
        $soldOut = $byStore
            ? $items->first(fn (OrderItem $item): bool => $item->variant !== null && $item->variant->stock !== null && $item->variant->stock <= 0)
            : null;
        $category = $items->first()?->product?->category;

        return [
            'heading' => $byStore ? __('Siparişinizi İptal Etmek Zorunda Kaldık') : __('Siparişiniz İptal Edildi'),
            'intro' => $byStore ? $this->apology($this->names($items), $clause) : $this->intro(),
            'lines' => MailLines::fromOrderItems($items, fn (OrderItem $item): int => $item->quantity - $item->returned_quantity),
            'rows' => array_values(array_filter([
                [__('Sipariş Numarası'), $this->order->number],
                $reason !== null && $clause === null ? [__('Neden'), $reason] : null,
                $back->total() > 0 ? [__('İade Tutarı'), money($back->total())] : null,
                ...$back->rows(),
            ])),
            'notes' => array_values(array_filter([
                ...$back->notes(),
                static::pointsBackText($this->order, (int) $this->order->points_used),
                ($this->refund['kept'] ?? 0) > 0 ? __('Bu siparişle aldığınız hediye kartından harcama yapıldığı için kartın bedeli iade edilmedi; kart kalan bakiyesiyle geçerli.') : null,
            ])),
            'action' => match (true) {
                $byStore => [__('Benzer Kokulara Göz At'), $category !== null ? route('collection', $category) : route('home')],
                $this->reasonCode === 'customer' => [__('Siparişi Görüntüle'), route('order-detail', $this->order)],
                default => [__('Yeniden Sipariş Ver'), route('order-reorder', $this->order)],
            },
            'soldOut' => $soldOut !== null ? (string) $soldOut->name : null,
        ];
    }

    /** All that was paid goes back: money, gift card, and no spent gift card's price stays. */
    private function paysAllBack(): bool
    {
        return $this->destination()->total() > 0 && ($this->refund['kept'] ?? 0) === 0;
    }

    /** The shop cannot send the order: whose fault it is not. */
    private function apology(string $products, ?string $reason): string
    {
        $words = ['number' => $this->order->number, 'products' => $products, 'reason' => (string) $reason];

        return match (true) {
            $reason !== null && $this->paysAllBack() => __('Özür dileriz: :number numaralı siparişinizdeki :products, :reason gönderilemiyor. Siparişinizi iptal ettik; ödediğiniz tutarın tamamını iade ediyoruz.', $words),
            $reason !== null => __('Özür dileriz: :number numaralı siparişinizdeki :products, :reason gönderilemiyor. Siparişinizi iptal ettik.', $words),
            $this->paysAllBack() => __('Özür dileriz: :number numaralı siparişinizdeki :products gönderilemiyor. Siparişinizi iptal ettik; ödediğiniz tutarın tamamını iade ediyoruz.', $words),
            default => __('Özür dileriz: :number numaralı siparişinizdeki :products gönderilemiyor. Siparişinizi iptal ettik.', $words),
        };
    }

    private function intro(): string
    {
        $days = StorePickup::holdDays();

        return match ($this->reasonCode) {
            'customer' => __('İsteğiniz üzerine :number numaralı siparişinizi iptal ettik.', ['number' => $this->order->number]),
            'pickup_expired' => trans_choice('{1} :number numaralı siparişiniz mağazada :days gün bekledi ama teslim alınmadı; süresi dolduğu için iptal ettik.|[0,*] :number numaralı siparişiniz mağazada :days gün bekledi ama teslim alınmadı; süresi dolduğu için iptal ettik.', $days, ['number' => $this->order->number, 'days' => $days]),
            default => __(':number numaralı siparişinizin ödemesi alınamadı; siparişinizi iptal ettik.', ['number' => $this->order->number]),
        };
    }

    /** @return Collection<int, OrderItem> */
    private function items(): Collection
    {
        return $this->order->items->filter(fn (OrderItem $item): bool => $item->quantity > $item->returned_quantity)->values();
    }

    /**
     * "Bal ve Vanilya", "Amber ve Sedir ve Yeşil İncir" as a sentence lists them.
     *
     * @param  Collection<int, OrderItem>  $items
     */
    private function names(Collection $items): string
    {
        $names = $items->map(fn (OrderItem $item): string => (string) $item->name)->unique()->values();

        if ($names->count() < 2) {
            return (string) $names->first();
        }

        return __(':first ve :last', ['first' => $names->slice(0, -1)->implode(', '), 'last' => $names->last()]);
    }

    /** The reason as a clause ending in "için", translated; null when the order has none written so. */
    private function reasonClause(): ?string
    {
        $reason = trim((string) $this->order->cancel_reason);

        return $reason !== '' && str_ends_with(tr_lower($reason), ' için') ? __($reason) : null;
    }
}
