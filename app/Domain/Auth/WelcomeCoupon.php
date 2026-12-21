<?php

namespace App\Domain\Auth;

use App\Enums\CouponSource;
use App\Enums\CouponType;
use App\Events\CouponAssigned;
use App\Models\Coupon;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * İlk Siparişe %10 (register aside, email-verified): a new member who
 * verifies the address gets a personal, single-use code on the terms of
 * the shop's welcome offer (the newsletter's first-order code: its
 * percent, minimum basket and last day). It is listed in Kuponlarım and at
 * checkout; CouponAssigned sends it by e-mail. A customer who has ordered
 * before, or already has the code, gets nothing new.
 */
final class WelcomeCoupon
{
    public const PREFIX = 'HOSGELDIN-';

    /** The shop's welcome offer, or null when there is none running. */
    public static function offer(): ?Coupon
    {
        return Coupon::query()
            ->active()
            ->where('source', CouponSource::Newsletter)
            ->where('type', CouponType::Percent)
            ->whereNull('user_id')
            ->orderBy('id')
            ->first();
    }

    /** The offer's percent for the copy ("10"), or null. */
    public static function percent(): ?int
    {
        $offer = self::offer();

        return $offer !== null ? (int) $offer->value : null;
    }

    /** Gives the code once; returns the member's welcome code, or null when there is no offer or no right to it. */
    public function grant(User $user): ?Coupon
    {
        $own = $user->coupons()->where('source', CouponSource::Welcome)->first();

        if ($own instanceof Coupon) {
            return $own;
        }

        $offer = self::offer();

        if ($offer === null || $user->orders()->exists()) {
            return null;
        }

        $coupon = $user->coupons()->create([
            'code' => $this->code(),
            'type' => CouponType::Percent,
            'value' => (int) $offer->value,
            'min_basket' => (int) $offer->min_basket,
            'max_discount' => $offer->max_discount,
            'starts_at' => now(),
            'expires_at' => $offer->expires_at,
            'usage_limit' => 1,
            'per_user_limit' => 1,
            'single_use' => true,
            'is_combinable' => (bool) $offer->is_combinable,
            'source' => CouponSource::Welcome,
            'description' => [
                'tr' => 'Hesabınızı doğruladığınız için ilk siparişe özel indirim.',
                'en' => 'A first-order discount for verifying your account.',
            ],
            'is_active' => true,
        ]);

        CouponAssigned::dispatch($coupon, $user);

        return $coupon;
    }

    private function code(): string
    {
        do {
            $code = self::PREFIX.Str::upper(Str::random(4));
        } while (Coupon::query()->where('code', $code)->exists());

        return $code;
    }
}
