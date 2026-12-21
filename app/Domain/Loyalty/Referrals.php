<?php

namespace App\Domain\Loyalty;

use App\Enums\CouponSource;
use App\Enums\CouponType;
use App\Enums\ReferralStatus;
use App\Events\CouponAssigned;
use App\Models\Coupon;
use App\Models\Referral;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Invitations (docs/30-operations/50-loyalty.md › davet): the friend who
 * came through a member's link (/davet/{code}/) is tied to the referrer
 * when signed in or signed up, and gets the first-order discount as a
 * personal coupon (referral_friend_discount off a basket of at least
 * referral_friend_min_basket). The referrer's points follow the friend's
 * first final order (LoyaltyService::rewardReferral).
 */
class Referrals
{
    /** The session key and the cookie the landing page keeps the code in. */
    public const SESSION_KEY = 'referral_code';

    public const COOKIE = 'referral';

    public const COOKIE_DAYS = 30;

    private const CODE_PREFIX = 'DAVET-';

    /** The referrer behind a code, or null for an unknown one. */
    public function referrer(?string $code): ?User
    {
        $code = Str::lower(trim((string) $code));

        if ($code === '' || strlen($code) > 32) {
            return null;
        }

        return User::query()->where('referral_code', $code)->first();
    }

    /** Whether this member may still be invited: not the referrer, no order yet. */
    public function canBeInvited(User $friend, User $referrer): bool
    {
        return ! $friend->is($referrer) && ! $friend->orders()->exists();
    }

    /** The code the visitor arrived with (session first, then the cookie). */
    public function codeFrom(Request $request): ?string
    {
        $code = $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null;

        return $code ?: $request->cookie(self::COOKIE);
    }

    /**
     * Ties the signed-in friend to the referrer: the referral is opened, the
     * account remembers who invited it and the discount coupon is given.
     * The first invitation stands; a later link from someone else changes
     * nothing. Returns the friend's coupon, or null.
     */
    public function attach(User $friend, User $referrer): ?Coupon
    {
        if (! $this->canBeInvited($friend, $referrer)) {
            return null;
        }

        if ($friend->referred_by_id !== null && (int) $friend->referred_by_id !== (int) $referrer->getKey()) {
            return null;
        }

        return DB::transaction(function () use ($friend, $referrer): ?Coupon {
            Referral::query()->firstOrCreate(
                ['referrer_id' => $referrer->getKey(), 'referred_user_id' => $friend->getKey()],
                [
                    'referred_name' => $friend->short_name,
                    'referred_email' => $friend->email,
                    'status' => ReferralStatus::Opened,
                    'opened_at' => now(),
                ],
            );

            if ($friend->referred_by_id === null) {
                $friend->forceFill(['referred_by_id' => $referrer->getKey()])->save();
            }

            return $this->grantCoupon($friend, $referrer);
        });
    }

    /** The friend's first-order coupon, given once. */
    private function grantCoupon(User $friend, User $referrer): ?Coupon
    {
        $own = $friend->coupons()->where('source', CouponSource::Referral)->first();

        if ($own instanceof Coupon) {
            return null;
        }

        $amount = (int) config('loyalty.referral_friend_discount');

        if ($amount <= 0) {
            return null;
        }

        $coupon = $friend->coupons()->create([
            'code' => $this->code(),
            'type' => CouponType::Amount,
            'value' => $amount,
            'min_basket' => (int) config('loyalty.referral_friend_min_basket', 0),
            'starts_at' => now(),
            'expires_at' => now()->addDays(self::COOKIE_DAYS * 3)->endOfDay(),
            'usage_limit' => 1,
            'per_user_limit' => 1,
            'single_use' => true,
            'is_combinable' => false,
            'source' => CouponSource::Referral,
            'description' => [
                'tr' => 'Arkadaşınızın davetiyle ilk siparişinize özel indirim.',
                'en' => 'A first-order discount from your friend’s invitation.',
            ],
            'is_active' => true,
        ]);

        CouponAssigned::dispatch($coupon, $friend);

        return $coupon;
    }

    private function code(): string
    {
        do {
            $code = self::CODE_PREFIX.Str::upper(Str::random(6));
        } while (Coupon::query()->where('code', $code)->exists());

        return $code;
    }
}
