<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailables\Address;

/**
 * Davet bağlantısı, isteyen üyenin kendisine (arkadaşına iletir; arkadaşına biz yazmayız: İYS, KVKK). Arkadaş Daveti › Bağlantıyı Bana Gönder.
 *
 * Design system: design-system/emails/referral-invite.html (75-emails.md).
 */
class ReferralInvite extends ShopMailable
{
    public function __construct(public User $user)
    {
        $this->locale($user->locale);
    }

    public function subjectLine(): string
    {
        return __('Davet Bağlantınız');
    }

    public function preheader(): string
    {
        return __('Arkadaşınıza :amount indirim, size :points puan.', ['amount' => money((int) config('loyalty.referral_friend_discount')), 'points' => number_text((int) config('loyalty.referral'))]);
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::userRecipient($this->user)];
    }

    protected function data(): array
    {
        $url = shop_url(route('referral-landing', ['code' => $this->user->referral_code], false));
        $discount = money((int) config('loyalty.referral_friend_discount'));

        return [
            'url' => $url,
            'shownUrl' => (string) preg_replace('#^https?://#', '', $url),
            'rows' => [
                [__('Arkadaşınıza'), __(':amount indirim', ['amount' => $discount])],
                [__('Size'), trans_choice(':count puan', (int) (config('loyalty.referral')), ['count' => number_text((int) config('loyalty.referral'))])],
            ],
            'minBasket' => money((int) config('loyalty.referral_friend_min_basket')),
            'returnDays' => (int) config('loyalty.return_window_days'),
        ];
    }
}
