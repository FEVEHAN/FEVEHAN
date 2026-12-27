<?php

namespace App\Filament\Resources\Orders\Support;

use App\Domain\Orders\OrderStatusTransitions;
use App\Domain\Orders\RefundDestination;
use App\Enums\PaymentMethod;
use App\Filament\Resources\Shared\Display;
use App\Models\Order;

/**
 * What a refund does, in the words the team reads before confirming it:
 * how much goes back, to which card, account or gift card, and whether the
 * provider sends it or the team makes the transfer.
 */
final class RefundText
{
    /**
     * What cancelling these units gives back (none: the whole order).
     *
     * @param  array<int, int>  $units  order_item_id => units
     */
    public static function ofCancel(Order $order, array $units = []): string
    {
        $parts = app(OrderStatusTransitions::class)->cancelParts($order, $units);
        $destination = new RefundDestination($order, $parts['money'], $parts['gift_card']);

        $sentences = match (true) {
            $order->isPaid() => [self::sentence($destination)],
            $parts['whole'] => [
                __('Bu sipariş için ödeme alınmadı.'),
                $parts['gift_card'] > 0 ? __('Hediye kartına :amount geri yüklenir.', ['amount' => Display::money($parts['gift_card'])]) : null,
            ],
            default => [
                __('Müşterinin ödeyeceği tutar :amount olur.', ['amount' => Display::money($parts['payable'])]),
                $parts['gift_card'] > 0 ? __('Hediye kartına :amount geri yüklenir.', ['amount' => Display::money($parts['gift_card'])]) : null,
            ],
        };

        return implode(' ', array_filter([
            ...$sentences,
            $parts['points'] > 0 ? trans_choice('{1} Müşteriye :count puan geri verilir.|[0,*] Müşteriye :count puan geri verilir.', $parts['points'], ['count' => number_text($parts['points'])]) : null,
            $parts['kept'] > 0 ? __('Harcama yapılan hediye kartının :amount tutarındaki bedeli iade edilmez.', ['amount' => Display::money($parts['kept'])]) : null,
        ]));
    }

    /** “Müşteriye 1.250,00 TL iade edilir: Visa •••• 4242.”, and what the team has to do for it. */
    public static function sentence(RefundDestination $destination): string
    {
        if ($destination->total() === 0) {
            return __('İade edilecek tutar yok.');
        }

        return implode(' ', array_filter([
            __('Müşteriye :amount iade edilir: :places.', ['amount' => Display::money($destination->total()), 'places' => self::places($destination)]),
            $destination->money > 0 && ! $destination->toCard()
                ? __('Havaleyi siz yaparsınız; ardından “Para İadeleri” bölümünde gönderildi olarak işaretleyin.')
                : null,
        ]));
    }

    /** “Visa •••• 4242”, or each place with its part: “Visa •••• 4242 1.000,00 TL, Hediye Kartı 250,00 TL”. */
    public static function places(RefundDestination $destination): string
    {
        $parts = array_filter([
            self::moneyPlace($destination) => $destination->money,
            __('Hediye Kartı') => $destination->giftCard,
            __('Yeni Hediye Kartı Bakiyesi') => $destination->storeCredit,
        ]);

        return count($parts) === 1
            ? (string) array_key_first($parts)
            : implode(', ', array_map(fn (string $place, int $amount): string => $place.' '.Display::money($amount), array_keys($parts), array_values($parts)));
    }

    private static function moneyPlace(RefundDestination $destination): string
    {
        return match (true) {
            $destination->toCard() => $destination->card() ?? __('Müşterinin Kartı'),
            $destination->account() !== null => __('Müşterinin Banka Hesabı (:account)', ['account' => $destination->account()]),
            default => PaymentMethod::BankTransfer->label(),
        };
    }
}
