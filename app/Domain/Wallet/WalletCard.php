<?php

namespace App\Domain\Wallet;

use App\Enums\LoyaltyTier;
use App\Models\GiftCard;
use App\Models\LoyaltyAccount;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * What a wallet card shows, for both Apple and Google: the big value on
 * its face, the lines under it, the code a till reads. No phone, e-mail or
 * address is on it.
 */
final readonly class WalletCard
{
    /**
     * @param  string  $kind  loyalty | gift-card (one class each at Google)
     * @param  string  $serial  stable for the same card: adding it again updates it
     * @param  array<string, array{0: string, 1: string}>  $fields  key => [label, value]
     */
    public function __construct(
        public string $kind,
        public string $serial,
        public string $title,
        public string $label,
        public string $value,
        public array $fields,
        public string $barcode,
        public ?CarbonInterface $expiresAt = null,
    ) {}

    public static function loyalty(User $user, LoyaltyAccount $account): self
    {
        $tier = $account->tier ?? LoyaltyTier::Member;
        $number = sprintf('%08d', $user->getKey());

        return new self(
            kind: 'loyalty',
            serial: 'loyalty-'.$number,
            title: __('Üyelik Kartı'),
            label: __('Puan'),
            value: number_text((int) $account->balance_available),
            fields: [
                'member' => [__('Üye'), (string) $user->full_name],
                'tier' => [__('Seviye'), $tier->label()],
                'number' => [__('Üyelik Numarası'), $number],
            ],
            barcode: $number,
        );
    }

    public static function giftCard(GiftCard $card): self
    {
        return new self(
            kind: 'gift-card',
            serial: 'gift-card-'.substr(hash('sha256', (string) $card->token), 0, 24),
            title: __('Hediye Kartı'),
            label: __('Bakiye'),
            value: money((int) $card->balance),
            fields: [
                'expires' => [__('Son Kullanma'), date_text($card->expires_at)],
                'code' => [__('Kod'), (string) $card->code],
            ],
            barcode: (string) $card->code,
            expiresAt: $card->expires_at?->endOfDay(),
        );
    }
}
