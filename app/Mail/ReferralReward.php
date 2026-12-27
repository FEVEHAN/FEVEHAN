<?php

namespace App\Mail;

use App\Models\Referral;
use Illuminate\Mail\Mailables\Address;

/**
 * Davet puanı hesaba geçti (arkadaşın ilk siparişinin iade süresi doldu). Olay: ReferralRewarded.
 *
 * Design system: design-system/emails/referral-reward.html (75-emails.md).
 */
class ReferralReward extends ShopMailable
{
    public function __construct(
        public Referral $referral,
        public int $points,
    ) {
        $this->locale($referral->referrer?->locale);
    }

    public function subjectLine(): string
    {
        return __('Davetiniz :count Puan Kazandırdı', ['count' => number_text($this->points)]);
    }

    public function preheader(): string
    {
        return __('Arkadaşınızın ilk siparişi tamamlandı.');
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::userRecipient($this->referral->referrer)];
    }

    protected function data(): array
    {
        $balance = (int) ($this->referral->referrer->loyaltyAccount?->balance_available ?? $this->points);

        return [
            'friend' => $this->referral->referred_name,
            'pointsText' => number_text($this->points),
            'rows' => [
                [__('Bu Davet'), trans_choice(':count puan', (int) ($this->points), ['count' => number_text($this->points)])],
                [__('Toplam Puanınız'), trans_choice(':count puan', (int) ($balance), ['count' => number_text($balance)])],
                [__('Karşılığı'), money($balance * (int) config('loyalty.point_value'))],
            ],
            'cap' => (int) config('loyalty.referral_yearly_cap'),
        ];
    }
}
