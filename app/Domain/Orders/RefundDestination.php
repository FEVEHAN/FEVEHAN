<?php

namespace App\Domain\Orders;

use App\Domain\Returns\ReturnWindow;
use App\Enums\PaymentMethod;
use App\Enums\ReturnStatus;
use App\Models\Order;
use App\Models\ReturnRequest;

/**
 * Where a refund goes, in the words the customer reads: what was paid with
 * money to the card or the bank account, what was paid with a gift card
 * back to that card, or the whole as a gift card balance when the return
 * asked for it. The pages, the e-mails and the panel name it from here, so
 * none of them says “your card” to an order that no card paid.
 */
final readonly class RefundDestination
{
    public function __construct(
        public Order $order,
        public int $money = 0,
        public int $giftCard = 0,
        public int $storeCredit = 0,
        private ?ReturnRequest $return = null,
    ) {}

    /**
     * An amount the order gives back without a return, split as it would be
     * paid now.
     *
     * @param  int  $added  the part of it a product added later was paid with (ReturnWindow::addedPart)
     */
    public static function ofAmount(Order $order, int $amount, int $added = 0): self
    {
        $split = app(OrderRefunds::class)->split($order, $amount, $added);

        return new self($order, $split['money'], $split['gift_card']);
    }

    /** What a return pays back: as it was paid once it is refunded, until then as it would be paid now. */
    public static function ofReturn(ReturnRequest $return, int $amount): self
    {
        if ($return->refund_to === 'store_credit') {
            return new self($return->order, storeCredit: $amount, return: $return);
        }

        $giftCard = $return->status === ReturnStatus::Refunded
            ? min($amount, (int) $return->gift_card_amount)
            : app(OrderRefunds::class)->split($return->order, $amount, (new ReturnWindow($return->order))->addedPart($return->items->pluck('quantity', 'order_item_id')->all()))['gift_card'];

        return new self($return->order, $amount - $giftCard, $giftCard, return: $return);
    }

    public function total(): int
    {
        return $this->money + $this->giftCard + $this->storeCredit;
    }

    /** The money part reaches the card that paid; a bank transfer brings it otherwise. */
    public function toCard(): bool
    {
        return $this->order->refundsToCard();
    }

    /** “Visa •••• 4242”: that card, when one is known; the sentences say “your card” without it. */
    public function card(): ?string
    {
        return $this->toCard() ? $this->order->refundCard() : null;
    }

    /** “•••• 1326”: the bank account the customer named for the return. */
    public function account(): ?string
    {
        $iban = (string) $this->return?->refund_iban;

        return $iban !== '' ? '•••• '.substr($iban, -4) : null;
    }

    /** Where the money part goes: “Visa •••• 4242”, “Kartınız”, “Banka hesabınız (•••• 1326)”, “Havale / EFT”. */
    public function moneyName(): string
    {
        return match (true) {
            $this->toCard() => $this->card() ?? __('Kartınız'),
            $this->account() !== null => __('Banka hesabınız (:account)', ['account' => $this->account()]),
            default => PaymentMethod::BankTransfer->label(),
        };
    }

    /**
     * The rows under a refund's amount: the one place it goes, or each
     * place with its part.
     *
     * @return list<array{0: string, 1: string}>
     */
    public function rows(): array
    {
        $parts = array_filter([
            $this->moneyName() => $this->money,
            __('Hediye Kartı') => $this->giftCard,
            __(ReturnRequest::REFUND_TO['store_credit']) => $this->storeCredit,
        ]);

        return match (count($parts)) {
            0 => [],
            1 => [[__('Yöntem'), (string) array_key_first($parts)]],
            default => array_map(fn (string $name, int $amount): array => [$name, money($amount)], array_keys($parts), array_values($parts)),
        };
    }

    /**
     * What the customer waits for once the refund is made, a sentence for
     * each part (the e-mails).
     *
     * @return list<string>
     */
    public function notes(): array
    {
        return array_values(array_filter([
            $this->money > 0 ? $this->moneyNote() : null,
            $this->giftCard > 0 ? __(':amount, siparişte kullandığınız hediye kartına geri yüklendi.', ['amount' => money($this->giftCard)]) : null,
            $this->storeCredit > 0 ? __('Bakiyeyi ödeme adımında hediye kartı koduyla kullanabilirsiniz.') : null,
        ]));
    }

    private function moneyNote(): string
    {
        return match (true) {
            $this->toCard() => __('İadeyi bugün başlattık; tutarın ekstrenize yansıması bankanıza göre 2–10 iş günü sürebilir.'),
            $this->account() !== null => __('Tutarı banka hesabınıza gönderiyoruz; en geç iade bildiriminizden sonraki 14 gün içinde hesabınızda olur.'),
            $this->order->payment_method === PaymentMethod::BankTransfer => __('Tutarı ödeme yaptığınız hesaba iade ediyoruz; en geç 14 gün içinde hesabınıza geçer.'),
            default => __('Tutarı banka hesabınıza göndereceğiz; IBAN’ınızı ve hesap sahibinin adını bu e-postayı yanıtlayarak yazın.'),
        };
    }
}
