<?php

namespace App\Mail;

use App\Domain\Orders\OrderSummary;
use App\Domain\Orders\RefundDestination;
use App\Enums\PaymentMethod;
use App\Mail\Concerns\AttachesContracts;
use App\Mail\Support\MailText;
use App\Models\Order;
use App\Models\OrderItem;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;

/**
 * Sipariş değişti (adres, iletişim, kargo, tahmini teslim), bir ürün eklendi, bir kısmı iptal
 * edildi ya da iadesiz para iadesi yapıldı. Olay: OrderUpdated.
 *
 * $changes is the event's (OrderStatusTransitions::update / cancelLines /
 * refund, OrderAddOns::add): column => ['from' => …, 'to' => …]; shipping_address carries the
 * address lines (or ['title' => 'Ev', 'lines' => […]], written "Ev ·
 * Kadıköy / İstanbul"); lines => ['to' => [['name' => translations,
 * 'quantity' => 1], …], 'reason' => …], the units taken out; refund =>
 * ['to' => kuruş, 'gift_card' => its part on the gift card, 'reason' => …];
 * points => ['to' => the points that came back]; added => ['to' => as
 * lines, 'amount' => kuruş paid], the product added after the order; the
 * contracts of that sale are attached; grand_total.
 *
 * Design system: design-system/emails/order-updated.html (75-emails.md).
 */
class OrderUpdated extends ShopMailable
{
    use AttachesContracts;

    /** @param  array<string, array<string, mixed>>  $changes */
    public function __construct(
        public Order $order,
        public array $changes = [],
    ) {
        $this->locale($order->locale);
    }

    public function subjectLine(): string
    {
        return __('Siparişiniz Güncellendi · :number', ['number' => $this->order->number]);
    }

    public function preheader(): string
    {
        return match (true) {
            array_keys($this->changes) === ['shipping_address'] => __('Teslimat adresi değişti; tutar ve tarih aynı.'),
            isset($this->changes['added']) => __('Siparişinize bir ürün eklendi.'),
            default => __('Siparişinizde değişiklik yaptık.'),
        };
    }

    /** @return array<int, Attachment> */
    public function attachments(): array
    {
        $added = isset($this->changes['added']) ? $this->order->items->first(fn (OrderItem $item): bool => $item->isAddOn()) : null;

        return $added !== null ? $this->contracts($this->order, $added) : [];
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::orderRecipient($this->order)];
    }

    protected function data(): array
    {
        return [
            /* The address and the contact change when the customer writes to us, a product is added by the customer; the rest is the shop's. */
            'requested' => isset($this->changes['added']) || array_diff(array_keys($this->changes), ['shipping_address', 'email', 'phone', 'delivery_note']) === [],
            'rows' => $this->rows(),
            'notes' => $this->notes(),
        ];
    }

    /** @return list<string> */
    private function notes(): array
    {
        $changes = $this->changes;

        $delivery = isset($changes['estimated_delivery_from']) || isset($changes['estimated_delivery_to'])
            ? ''
            : MailText::dayRange($this->order->estimated_delivery_from, $this->order->estimated_delivery_to);

        if (isset($changes['added'])) {
            return [filled($delivery)
                ? __('Ürün siparişinizle aynı kutuda gelir. Teslim tarihi aynı: :date.', ['date' => $delivery])
                : __('Ürün siparişinizle aynı kutuda gelir.')];
        }

        if (! isset($changes['lines']) && ! isset($changes['refund'])) {
            return [filled($delivery) ? __('Tutar değişmedi. Teslim tarihi aynı: :date.', ['date' => $delivery]) : __('Tutar değişmedi.')];
        }

        $unpaid = $this->order->paid_at === null && $this->order->payable_amount > 0;

        return array_values(array_filter([
            ...$this->destination()->notes(),
            static::pointsBackText($this->order, (int) ($changes['points']['to'] ?? 0)),
            match (true) {
                ! $unpaid => null,
                $this->order->payment_method === PaymentMethod::BankTransfer => __('Havalede göndereceğiniz yeni tutar: :amount.', ['amount' => money($this->order->payable_amount)]),
                $this->order->payment_method === PaymentMethod::CashOnDelivery => __('Teslimatta ödeyeceğiniz yeni tutar: :amount.', ['amount' => money($this->order->payable_amount)]),
                default => null,
            },
        ]));
    }

    /** What went back to the payment and to the gift card. */
    private function destination(): RefundDestination
    {
        $amount = (int) ($this->changes['refund']['to'] ?? 0);
        $giftCard = min($amount, (int) ($this->changes['refund']['gift_card'] ?? 0));

        return new RefundDestination($this->order, $amount - $giftCard, $giftCard);
    }

    /** @return list<array{0: string, 1: string}> */
    private function rows(): array
    {
        $rows = [];
        $changes = $this->changes;

        if (isset($changes['shipping_address'])) {
            $rows[] = [__('Teslimat Adresi'), $this->addressText($changes['shipping_address']['to'] ?? null)];
            $rows[] = [__('Önceki Adres'), $this->addressText($changes['shipping_address']['from'] ?? null)];
        }

        if (isset($changes['estimated_delivery_from']) || isset($changes['estimated_delivery_to'])) {
            $rows[] = [__('Tahmini Teslim'), MailText::dayRange($this->order->estimated_delivery_from, $this->order->estimated_delivery_to)];
            $rows[] = [__('Önceki Tahmin'), MailText::dayRange(
                $this->date($changes['estimated_delivery_from']['from'] ?? $this->order->estimated_delivery_from),
                $this->date($changes['estimated_delivery_to']['from'] ?? $this->order->estimated_delivery_to),
            )];
        }

        $labels = [
            'carrier' => __('Kargo Firması'),
            'tracking_number' => __('Takip Numarası'),
            'email' => __('E-posta'),
            'phone' => __('Telefon'),
            'delivery_note' => __('Teslimat Notu'),
        ];

        foreach ($labels as $key => $label) {
            if (isset($changes[$key])) {
                $value = (string) ($changes[$key]['to'] ?? '');
                $rows[] = [$label, $key === 'carrier' ? (string) config('shop.carriers.'.$value, $value) : $value];
            }
        }

        foreach ((array) ($changes['added']['to'] ?? []) as $line) {
            $rows[] = [__('Eklenen Ürün'), $this->lineName((array) ($line['name'] ?? [])).' × '.(int) ($line['quantity'] ?? 1)];
        }

        if (isset($changes['added'])) {
            $rows[] = [__('Ödenen Tutar'), money((int) ($changes['added']['amount'] ?? 0))];
        }

        foreach ((array) ($changes['lines']['to'] ?? []) as $line) {
            $rows[] = [__('Çıkarılan Ürün'), $this->lineName((array) ($line['name'] ?? [])).' × '.(int) ($line['quantity'] ?? 1)];
        }

        if (($reason = static::reasonText($changes['lines']['reason'] ?? $changes['refund']['reason'] ?? null)) !== null) {
            $rows[] = [__('Neden'), $reason];
        }

        if (isset($changes['refund'])) {
            $rows[] = [__('İade Tutarı'), money($this->destination()->total())];
            array_push($rows, ...$this->destination()->rows());
        }

        if (isset($changes['grand_total'])) {
            $rows[] = [__('Yeni Toplam'), OrderSummary::total($this->order)];
        }

        return array_values(array_filter($rows, fn (array $row): bool => $row[1] !== ''));
    }

    /** @param  array<string, string>  $names  the name in each language */
    private function lineName(array $names): string
    {
        return (string) ($names[app()->getLocale()] ?? $names['tr'] ?? '');
    }

    /** "Ev · Kadıköy / İstanbul" with the address title, else the lines on one line. */
    private function addressText(mixed $value): string
    {
        $value = (array) $value;

        if (isset($value['lines'])) {
            $lines = array_values(array_filter((array) $value['lines']));
            $last = (string) end($lines);

            return filled($value['title'] ?? null) ? __((string) $value['title']).' · '.$last : implode(', ', $lines);
        }

        return implode(', ', array_filter($value, 'is_string'));
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        return filled($value) ? CarbonImmutable::parse($value) : null;
    }
}
