<?php

namespace App\Mail;

use App\Mail\Support\MailText;
use App\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Mailables\Address;

/**
 * Mağaza siparişi müşterinin isteğiyle değiştirdi (adres, iletişim, kargo, tahmini teslim) ya da
 * iadesiz para iadesi yaptı. Olay: OrderUpdated.
 *
 * $changes is the event's (OrderStatusTransitions::update / refund):
 * column => ['from' => …, 'to' => …]; shipping_address carries the address
 * lines (or ['title' => 'Ev', 'lines' => […]], written "Ev · Kadıköy /
 * İstanbul"); refund => ['from' => null, 'to' => kuruş, 'reason' => …].
 *
 * Design system: design-system/emails/order-updated.html (75-emails.md).
 */
class OrderUpdated extends ShopMailable
{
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
        return array_keys($this->changes) === ['shipping_address']
            ? __('Teslimat adresi değişti; tutar ve tarih aynı.')
            : __('Siparişinizde değişiklik yaptık.');
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::orderRecipient($this->order)];
    }

    protected function data(): array
    {
        $refund = isset($this->changes['refund']) ? (int) ($this->changes['refund']['to'] ?? 0) : 0;
        $dateChanged = isset($this->changes['estimated_delivery_from']) || isset($this->changes['estimated_delivery_to']);

        return [
            'requested' => $refund === 0,
            'rows' => $this->rows(),
            'refund' => $refund,
            'refundedToCard' => $refund > 0 && static::cardLabel($this->order) !== null,
            'delivery' => $dateChanged ? '' : MailText::dayRange($this->order->estimated_delivery_from, $this->order->estimated_delivery_to),
        ];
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

        if (isset($changes['refund'])) {
            $rows[] = [__('İade Edilen Tutar'), money((int) ($changes['refund']['to'] ?? 0))];
            $rows[] = [__('Yöntem'), static::refundMethod($this->order)];
        }

        return array_values(array_filter($rows, fn (array $row): bool => $row[1] !== ''));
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
