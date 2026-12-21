<?php

namespace App\Mail;

use App\Mail\Support\MailLines;
use App\Mail\Support\MailText;
use App\Mail\Support\SignedLinks;
use App\Models\Order;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailables\Address;

/**
 * Mağazanın gönderdiği ödeme bağlantısı (telefonla alınan sipariş). Olay: PaymentLinkSent.
 *
 * Design system: design-system/emails/payment-link.html (75-emails.md).
 */
class PaymentLink extends ShopMailable
{
    /** Days a payment link works when no deadline is given (until the end of that day). */
    public const VALID_DAYS = 1;

    public function __construct(
        public Order $order,
        public ?string $url = null,
        public ?CarbonInterface $expiresAt = null,
    ) {
        $this->locale($order->locale);
    }

    public function subjectLine(): string
    {
        return __('Ödeme Bağlantınız · :number', ['number' => $this->order->number]);
    }

    public function preheader(): string
    {
        return __('Bağlantı :deadline:suffix kadar geçerli.', $this->deadlineParameters());
    }

    /** The link's last moment: given, read from the signed link, or the end of the next day. */
    public function deadline(): CarbonInterface
    {
        if ($this->expiresAt !== null) {
            return $this->expiresAt;
        }

        parse_str((string) parse_url((string) $this->url, PHP_URL_QUERY), $query);

        return isset($query['expires']) && is_numeric($query['expires'])
            ? now()->setTimestamp((int) $query['expires'])
            : now()->addDays(self::VALID_DAYS)->endOfDay();
    }

    /** The payment page: the link the store sent, else a signed one until the deadline. */
    public function payUrl(): string
    {
        return filled($this->url) ? (string) $this->url : SignedLinks::payOrder($this->order, $this->deadline());
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::orderRecipient($this->order)];
    }

    protected function data(): array
    {
        return [
            'firstName' => static::orderFirstName($this->order),
            'lines' => MailLines::fromOrderItems($this->order->items),
            'payUrl' => $this->payUrl(),
            'deadlineParameters' => $this->deadlineParameters(),
        ];
    }

    /** @return array{deadline: string, suffix: string} */
    private function deadlineParameters(): array
    {
        $deadline = MailText::dateTime($this->deadline());

        return ['deadline' => $deadline, 'suffix' => tr_suffix($deadline, 'dative')];
    }
}
