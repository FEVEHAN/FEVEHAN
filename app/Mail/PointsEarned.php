<?php

namespace App\Mail;

use App\Models\Order;
use App\Models\User;
use Illuminate\Mail\Mailables\Address;

/**
 * Puanlar kullanılabilir oldu (iade süresi doldu). Olay: PointsEarned.
 *
 * Design system: design-system/emails/points-earned.html (75-emails.md).
 */
class PointsEarned extends ShopMailable
{
    public function __construct(
        public User $user,
        public int $points,
        public ?Order $order = null,
    ) {
        $this->locale($user->locale);
    }

    public function subjectLine(): string
    {
        return trans_choice(':count Puan Kazandınız', $this->points, ['count' => number_text($this->points)]);
    }

    public function preheader(): string
    {
        return trans_choice('Puanlarınız kullanılabilir; toplam :total puan.', $this->balance(), ['total' => number_text($this->balance())]);
    }

    /** Points the customer can spend now. */
    public function balance(): int
    {
        return (int) ($this->user->loyaltyAccount?->balance_available ?? $this->points);
    }

    protected function data(): array
    {
        $tier = $this->user->tier();
        $rate = $this->order?->points_rate ?? $tier->rate();
        $pointValue = (int) config('loyalty.point_value');
        $minimum = (int) config('loyalty.min_redeem');

        return [
            'pointsText' => number_text($this->points),
            'returnDays' => (int) config('loyalty.return_window_days'),
            'returned' => $this->order !== null && $this->order->returns()->exists(),
            'memberPhrase' => $tier->memberPhrase(),
            'earning' => trans_choice(':rate puan', $rate, ['rate' => number_text($rate, floor($rate) === $rate ? 0 : 1)]),
            'rows' => array_values(array_filter([
                $this->order !== null ? [__('Bu Sipariş'), trans_choice(':rate puan', $this->points, ['rate' => number_text($this->points)])] : null,
                [__('Toplam Puanınız'), trans_choice(':count puan', (int) ($this->balance()), ['count' => number_text($this->balance())])],
                [__('Karşılığı'), money($this->balance() * $pointValue)],
            ])),
            'minimum' => number_text($minimum),
            'minimumValue' => self::proseAmount($minimum * $pointValue),
            'expiryMonths' => (int) config('loyalty.expiry_months'),
        ];
    }

    /**
     * An amount inside a sentence: Turkish writes "10,00 TL", English a
     * whole amount without its pence ("TRY 10"), as the design system does.
     */
    private static function proseAmount(int $minor): string
    {
        return money($minor, app()->getLocale() === 'tr' || $minor % 100 !== 0);
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::userRecipient($this->user)];
    }
}
