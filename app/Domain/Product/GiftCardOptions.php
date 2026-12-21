<?php

namespace App\Domain\Product;

use Carbon\CarbonImmutable;
use Illuminate\Support\HtmlString;

/**
 * The digital gift card's form and promises (pages_shop.py ›
 * product_gift_card; config shop.gift_card): the ready amounts inside the
 * shop's limits, the one chosen first, how long a card lasts and the
 * questions people ask before buying one.
 */
final readonly class GiftCardOptions
{
    /** The ready amounts, lira. */
    public const AMOUNTS = [500, 1000, 1500, 2500, 5000];

    /** The amount chosen when the page opens, lira. */
    public const DEFAULT_AMOUNT = 1000;

    /**
     * @param  list<int>  $amounts  lira
     */
    public function __construct(
        public array $amounts,
        public int $default,
        public int $min,
        public int $max,
        public int $years,
        public CarbonImmutable $today,
    ) {}

    public static function make(): self
    {
        $limits = (array) config('shop.gift_card');
        $min = intdiv((int) $limits['min'], 100);
        $max = intdiv((int) $limits['max'], 100);
        $amounts = array_values(array_filter(self::AMOUNTS, fn (int $amount): bool => $amount >= $min && $amount <= $max));
        $default = in_array(self::DEFAULT_AMOUNT, $amounts, true) ? self::DEFAULT_AMOUNT : ($amounts[0] ?? $min);

        return new self($amounts, $default, $min, $max, (int) $limits['years'], CarbonImmutable::today());
    }

    /** The position of the amount chosen first among the radios. */
    public function checked(): int
    {
        return max(0, (int) array_search($this->default, $this->amounts, true));
    }

    /** A card sent today runs until this day. */
    public function expires(): CarbonImmutable
    {
        return $this->today->addYears($this->years);
    }

    /** The last day a send date may be set to. */
    public function lastSendDate(): CarbonImmutable
    {
        return $this->today->addYear();
    }

    /**
     * The questions under the form, also the page's FAQPage.
     *
     * @return list<array{0: string, 1: string|HtmlString}>
     */
    public function faq(): array
    {
        return [
            [__('Hediye kartı ne zaman gönderilir?'), __('Gönderim tarihi seçmezseniz ödeme onaylanınca birkaç dakika içinde, seçerseniz o gün alıcının e-posta adresine gider. O güne kadar alıcı bilgilerini hesabınızdan değiştirebilirsiniz.')],
            [__('Kart ne kadar süre geçerli?'), __('Gönderildiği tarihten itibaren :years yıl. Son kullanma tarihi kartta ve e-postada yazar.', ['years' => $this->years])],
            [__('Tamamını tek seferde kullanmak gerekir mi?'), __('Hayır. Sipariş tutarı karttan düşülür, kalan bakiye sonraki siparişlerde kullanılır. Sipariş tutarı bakiyeden fazlaysa farkı başka bir ödeme yöntemiyle ödersiniz.')],
            [__('Bakiyemi nasıl öğrenirim?'), tagged(__('<0>Bakiye Sorgulama</0> sayfasında kodu girmeniz yeterli.'), ['<a href="'.e(route('gift-card-balance')).'">'])],
            [__('İade edebilir miyim?'), __('Hiç kullanılmamış kartın bedeli, satın alma tarihinden itibaren :days gün içinde iade edilir. Hediye kartı nakde çevrilemez.', ['days' => (int) config('shop.return_days', 14)])],
            [__('Kod kaybolursa ya da başkası kullanırsa?'), __('Bize hemen yazın; kullanılmamış bakiye yeni bir koda aktarılır.')],
        ];
    }
}
