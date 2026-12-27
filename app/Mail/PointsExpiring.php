<?php

namespace App\Mail;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailables\Address;

/**
 * Puanların süresi doluyor (30 gün önce, bir kez). Otomasyon: puan takvimi.
 *
 * Design system: design-system/emails/points-expiring.html (75-emails.md).
 */
class PointsExpiring extends ShopMailable
{
    public function __construct(
        public User $user,
        public int $points,
        public CarbonInterface $expiresAt,
    ) {
        $this->locale($user->locale);
    }

    public function subjectLine(): string
    {
        return trans_choice(':count Puanınızın Süresi Doluyor', $this->points, ['count' => number_text($this->points)]);
    }

    public function preheader(): string
    {
        return __(':date:suffix kadar kullanabilirsiniz.', ['date' => $date = date_text($this->expiresAt, 'day'), 'suffix' => tr_suffix($date, 'dative')]);
    }

    protected function data(): array
    {
        $date = date_text($this->expiresAt);
        $value = $this->points * (int) config('loyalty.point_value');

        return [
            'pointsText' => number_text($this->points),
            'date' => $date,
            'dateSuffix' => tr_suffix($date, 'locative'),
            /* Turkish writes "20,00 TL", English a whole amount without its pence ("TRY 20"), as the design system does. */
            'value' => money($value, app()->getLocale() === 'tr' || $value % 100 !== 0),
            'noticeDays' => (int) config('loyalty.expiry_notice_days'),
        ];
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::userRecipient($this->user)];
    }
}
