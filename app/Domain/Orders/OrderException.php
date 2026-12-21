<?php

namespace App\Domain\Orders;

use RuntimeException;

/**
 * The order could not be placed as it stands (a product sold out while
 * the form was open, a code used up meanwhile). field: the form field the
 * message goes under; the message is for the customer.
 */
class OrderException extends RuntimeException
{
    public function __construct(string $message, public readonly string $field = 'cart')
    {
        parent::__construct($message);
    }

    public static function emptyCart(): self
    {
        return new self(__('Sepetiniz boş. Ödemeye geçmek için ürün ekleyin.'));
    }

    public static function soldOut(string $product, int $left): self
    {
        return new self($left > 0
            ? __(':product için son :count adet kaldı; sepetinizi güncelledik.', ['product' => $product, 'count' => $left])
            : __(':product tükendi; sepetinizden çıkarın ya da stok bildirimi alın.', ['product' => $product]));
    }

    public static function codeUsedUp(): self
    {
        return new self(__('Bu kodun kullanım hakkı doldu.'), 'coupon_code');
    }

    public static function giftCardBalance(): self
    {
        return new self(__('Hediye kartının bakiyesi değişti; kodu yeniden uygulayın.'), 'coupon_code');
    }

    public static function cashOnDeliveryClosed(): self
    {
        return new self(__('Kapıda ödeme bu sipariş için kullanılamıyor; başka bir yöntem seçin.'), 'payment_method');
    }

    public static function installmentsClosed(): self
    {
        return new self(__('Bu taksit seçeneği sepetinize uygun değil; başka bir seçenek seçin.'), 'installments');
    }

    /** A subscription is charged again and again with the saved card: no transfer, no cash on delivery, no gift card or points that cover it all. */
    public static function subscriptionNeedsCard(): self
    {
        return new self(__('Abonelik yalnızca kartla başlatılır; kartınız sonraki gönderimler için saklanır. Ödeme yöntemi olarak kartı seçin ya da Tek Seferlik alın.'), 'payment_method');
    }

    /** The card provider in use keeps no card for the shop, so nothing could be charged later. */
    public static function subscriptionClosed(): self
    {
        return new self(__('Abonelik şu an başlatılamıyor. Ürünü Tek Seferlik olarak sepetinize ekleyebilirsiniz.'), 'cart');
    }
}
