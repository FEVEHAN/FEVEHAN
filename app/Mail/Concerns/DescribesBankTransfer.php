<?php

namespace App\Mail\Concerns;

use App\Mail\Support\MailText;
use App\Models\Order;
use Carbon\CarbonInterface;

/**
 * The bank transfer e-mails (transfer-instructions, transfer-reminder,
 * transfer-cancelled): the payment deadline and the shop's account
 * (config shop.banks, the first one: the account the checkout shows).
 *
 * @property Order $order
 */
trait DescribesBankTransfer
{
    /** The last moment to pay: the order's deadline, else placed + shop.transfer_days, at 23:59. */
    protected function transferDeadline(): CarbonInterface
    {
        return $this->order->transfer_due_at
            ?? ($this->order->placed_at ?? now())->copy()->addDays((int) config('shop.transfer_days', 3))->setTime(23, 59);
    }

    /** "21 Aralık 2026, 23:59". */
    protected function transferDeadlineText(): string
    {
        return MailText::dateTime($this->transferDeadline());
    }

    /**
     * Bank, recipient, IBAN and the order number to write as the reference.
     *
     * @return list<array{0: string, 1: string}>
     */
    protected function bankRows(): array
    {
        $bank = (array) (config('shop.banks')[0] ?? []);

        return [
            [__('Banka'), (string) ($bank['name'] ?? '')],
            [__('Alıcı'), (string) ($bank['holder'] ?? '')],
            [__('IBAN'), (string) ($bank['iban'] ?? '')],
            [__('Açıklama'), $this->order->number],
        ];
    }
}
