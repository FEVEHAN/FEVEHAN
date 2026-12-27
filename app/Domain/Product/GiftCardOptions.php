<?php

namespace App\Domain\Product;

use App\Domain\Notifications\AutomationSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\HtmlString;

/**
 * The digital gift card's form and promises (pages_shop.py ›
 * product_gift_card; config shop.gift_card): the ready amounts inside the
 * shop's limits, the one chosen first, how long a card lasts, the hour a
 * chosen send day goes out at and the questions people ask before buying
 * one.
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

    /** A card bought today runs until this day (the term starts on the purchase day). */
    public function expires(): CarbonImmutable
    {
        return $this->today->addYears($this->years);
    }

    /** The last day a send date may be set to. */
    public function lastSendDate(): CarbonImmutable
    {
        return $this->today->addYear();
    }

    /** When a card whose send day was chosen goes out (Ayarlar › Otomasyonlar › Hediye Kartı). */
    public static function sendAt(string $day): CarbonImmutable
    {
        return CarbonImmutable::instance(app(AutomationSettings::class)->timeOn('gift_card', 'at', CarbonImmutable::parse($day)));
    }

    /** What the send date field says: when an empty one goes, at what hour a chosen day does. */
    public function sendDateHint(): string
    {
        $time = time_text(self::sendAt($this->today->toDateString()));

        return __('Boş bırakırsanız ödeme onaylanınca birkaç dakika içinde, gün seçerseniz o gün saat :time:suffix gönderilir.', ['time' => $time, 'suffix' => tr_suffix($time)]);
    }

    /**
     * The questions under the form, also the page's FAQPage.
     *
     * @return list<array{0: string, 1: string|HtmlString}>
     */
    public function faq(): array
    {
        $time = time_text(self::sendAt($this->today->toDateString()));

        return [
            [__('Hediye kartı ne zaman gönderilir?'), __('Gönderim tarihi seçerseniz o gün saat :time:suffix, seçmezseniz ödeme onaylanınca birkaç dakika içinde gider. Kart gönderilene kadar alıcının bilgilerini ve gönderim gününü hesabınızdaki sipariş sayfasından değiştirebilirsiniz. İsterseniz bize yazın, biz değiştirelim.', ['time' => $time, 'suffix' => tr_suffix($time)])],
            [__('Kart ne kadar süre geçerli?'), trans_choice('{1} Satın alındığı günden itibaren :years yıl. Son kullanma tarihi kartta ve e-postada yazar.|[0,*] Satın alındığı günden itibaren :years yıl. Son kullanma tarihi kartta ve e-postada yazar.', (int) ($this->years), ['years' => $this->years])],
            [__('Tamamını tek seferde kullanmak gerekir mi?'), __('Hayır. Sipariş tutarı karttan düşülür, kalan bakiye sonraki siparişlerde kullanılır. Sipariş tutarı bakiyeden fazlaysa farkı başka bir ödeme yöntemiyle ödersiniz.')],
            [__('Bakiyemi nasıl öğrenirim?'), tagged(__('<0>Bakiye Sorgulama</0> sayfasında kodu girmeniz yeterli.'), ['<a href="'.e(route('gift-card-balance')).'">'])],
            [__('İade edebilir miyim?'), trans_choice('{1} Hiç kullanılmamış kartın bedeli, satın alma tarihinden itibaren :days gün içinde iade edilir; bunun için bize yazmanız yeterli. Çevrim içi iade formu hediye kartlarında kullanılmaz. Hediye kartı nakde çevrilemez.|[0,*] Hiç kullanılmamış kartın bedeli, satın alma tarihinden itibaren :days gün içinde iade edilir; bunun için bize yazmanız yeterli. Çevrim içi iade formu hediye kartlarında kullanılmaz. Hediye kartı nakde çevrilemez.', (int) config('shop.return_days', 14), ['days' => (int) config('shop.return_days', 14)])],
            [__('Kod kaybolursa ya da başkası kullanırsa?'), __('Bize hemen yazın. Kodu kapatır, o an kalan bakiyeyi yeni bir kodla e-posta adresinize göndeririz. Bildirimden önce harcanan tutar geri yüklenemez.')],
        ];
    }
}
