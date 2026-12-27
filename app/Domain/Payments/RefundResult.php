<?php

namespace App\Domain\Payments;

/**
 * A provider's answer to a refund. refunded is what it did send back
 * (kuruş), also when it stopped half way: the rest is still owed. parts
 * names it by basket item (the provider's transaction id => kuruş) where
 * the provider refunds item by item.
 */
final readonly class RefundResult
{
    /** No answer, or one that cannot be read: the refund may have been made all the same. */
    public const NO_ANSWER = 'Ödeme kuruluşundan yanıt alınamadı; iade yapılmış olabilir.';

    public const NOTHING_LEFT = 'Ödeme kuruluşunun kaydında bu ödemeden iade edilecek tutar kalmamış.';

    /**
     * @param  string|null  $error  the provider's own words, or one of the sentences above
     * @param  array<string, int>  $parts
     */
    public function __construct(
        public bool $successful,
        public int $refunded,
        public ?string $reference = null,
        public ?string $error = null,
        public array $parts = [],
    ) {}
}
