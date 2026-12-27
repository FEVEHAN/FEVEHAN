<?php

namespace App\Domain\Cart;

use RuntimeException;

/**
 * A cart action the rules refuse (sold out, a code that does not apply). The
 * message is already translated for the customer; `field` is the form field
 * it belongs to, so a controller can show it under that field.
 */
final class CartException extends RuntimeException
{
    public function __construct(string $message, public readonly string $field = 'product')
    {
        parent::__construct($message);
    }

    public static function soldOut(): self
    {
        return new self(__('Bu ürün tükendi.'));
    }

    public static function unavailable(): self
    {
        return new self(__('Bu ürün şu anda satışta değil.'));
    }

    public static function stockLimit(int $left): self
    {
        return new self(__('Stokta son :count adet kaldı; daha fazla eklenemiyor.', ['count' => $left]), 'quantity');
    }

    public static function invalidCode(): self
    {
        return new self(__('Bu kod geçerli değil. Kodu kontrol edin.'), 'coupon_code');
    }

    public static function expiredCode(): self
    {
        return new self(__('Bu kodun süresi doldu.'), 'coupon_code');
    }

    public static function usedUpCode(): self
    {
        return new self(__('Bu kodun kullanım hakkı doldu.'), 'coupon_code');
    }

    public static function signInForCode(): self
    {
        return new self(__('Bu kodu kullanmak için giriş yapın.'), 'coupon_code');
    }

    public static function minimumBasket(int $amount): self
    {
        return new self(__('Bu kod :amount ve üzeri sepetlerde geçerli.', ['amount' => money($amount)]), 'coupon_code');
    }

    public static function notEnoughPoints(int $minimum): self
    {
        return new self(trans_choice('{1} Puan kullanmak için en az :count puanınız olmalı.|[0,*] Puan kullanmak için en az :count puanınız olmalı.', (int) $minimum, ['count' => number_text($minimum)]), 'use_points');
    }
}
