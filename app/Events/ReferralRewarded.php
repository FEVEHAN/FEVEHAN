<?php

namespace App\Events;

use App\Models\Referral;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * An invited friend's first order became final: the referrer's points are in. E-mail: referral-reward.
 */
class ReferralRewarded
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Referral $referral,
        public int $points,
    ) {}
}
