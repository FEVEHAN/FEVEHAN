<?php

namespace App\Mail;

use App\Models\Order;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;

/**
 * e-Arşiv fatura düzenlendi. Olay: InvoiceIssued (OrderStatusTransitions::issueInvoice).
 *
 * The number is the integrator's (orders.invoice_number, or the one
 * given); the PDF is attached when its path is given, otherwise the e-mail
 * points to the download on the order page.
 *
 * Design system: design-system/emails/invoice-ready.html (75-emails.md).
 */
class InvoiceReady extends ShopMailable
{
    public function __construct(
        public Order $order,
        public ?string $invoiceNumber = null,
        public ?string $pdfPath = null,
    ) {
        $this->locale($order->locale);
    }

    public function subjectLine(): string
    {
        return __('e-Arşiv Faturanız · :number', ['number' => $this->order->number]);
    }

    public function preheader(): string
    {
        return $this->hasPdf() ? __('Faturanız ekte.') : __('Faturanız hazır.');
    }

    /** "EAR2026000000318": given, the order's, or derived from the order number (EAR + year + 9 digits). */
    public function number(): string
    {
        if (filled($this->invoiceNumber)) {
            return (string) $this->invoiceNumber;
        }

        if (filled($this->order->getAttribute('invoice_number'))) {
            return (string) $this->order->getAttribute('invoice_number');
        }

        [$year, $sequence] = preg_match('/(\d{4})\D*(\d+)$/', $this->order->number, $match) === 1
            ? [$match[1], $match[2]]
            : [now()->format('Y'), (string) $this->order->getKey()];

        return 'EAR'.$year.str_pad($sequence, 9, '0', STR_PAD_LEFT);
    }

    public function issuedAt(): CarbonInterface
    {
        $issued = $this->order->getAttribute('invoiced_at');

        return filled($issued) ? CarbonImmutable::parse($issued) : now();
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::orderRecipient($this->order)];
    }

    /** @return array<int, Attachment> */
    public function attachments(): array
    {
        return $this->hasPdf()
            ? [Attachment::fromPath((string) $this->pdfPath)->as($this->number().'.pdf')->withMime('application/pdf')]
            : [];
    }

    protected function data(): array
    {
        return [
            'attached' => $this->hasPdf(),
            'rows' => [
                [__('Fatura Numarası'), $this->number()],
                [__('Tarih'), date_text($this->issuedAt())],
                [__('Tutar (KDV dâhil)'), money($this->order->grand_total)],
            ],
        ];
    }

    private function hasPdf(): bool
    {
        return filled($this->pdfPath) && is_file((string) $this->pdfPath);
    }
}
