<?php

namespace App\Mail;

use App\Enums\LoyaltyTier;
use App\Models\User;
use Illuminate\Mail\Mailables\Address;

/**
 * Üyelik seviyesi yükseldi. Olay: TierUpgraded.
 *
 * Design system: design-system/emails/tier-upgraded.html (75-emails.md).
 */
class TierUpgraded extends ShopMailable
{
    public function __construct(
        public User $user,
        public LoyaltyTier|string $tier,
    ) {
        $this->locale($user->locale);
    }

    public function subjectLine(): string
    {
        return __('Artık :tier Üyesiniz', ['tier' => $this->tier()->label()]);
    }

    public function preheader(): string
    {
        $rate = ['rate' => number_text($this->tier()->rate(), $this->rateDecimals())];

        return match ($this->tier()) {
            LoyaltyTier::Gold => __("Her 10\u{00A0}TL’ye :rate puan ve yeni kokulara erken erişim.", $rate),
            LoyaltyTier::Silver => __("Her 10\u{00A0}TL’ye :rate puan ve her siparişte ücretsiz kargo.", $rate),
            LoyaltyTier::Member => __("Her 10\u{00A0}TL’ye :rate puan.", $rate),
        };
    }

    public function tier(): LoyaltyTier
    {
        return $this->tier instanceof LoyaltyTier ? $this->tier : LoyaltyTier::from($this->tier);
    }

    /** 1,5 keeps its decimal, 2 does not. */
    public function rateDecimals(): int
    {
        return floor($this->tier()->rate()) === $this->tier()->rate() ? 0 : 1;
    }

    protected function data(): array
    {
        $tier = $this->tier();
        $validUntil = $this->user->loyaltyAccount?->tier_valid_until;
        $validDate = $validUntil !== null ? date_text($validUntil) : null;

        return [
            'tierName' => $tier->label(),
            'months' => (int) config('loyalty.tier_window_months'),
            'threshold' => money($tier->threshold()),
            'perks' => [
                trans_choice("Her 10\u{00A0}TL’ye :rate puan", $tier->rate(), ['rate' => number_text($tier->rate(), $this->rateDecimals())]),
                ...$tier->benefits(),
                __('Doğum gününüzde :count puan', ['count' => number_text($tier->birthdayPoints())]),
            ],
            'validDate' => $validDate,
            'validSuffix' => $validDate !== null ? tr_suffix($validDate, 'dative') : '',
        ];
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::userRecipient($this->user)];
    }
}
