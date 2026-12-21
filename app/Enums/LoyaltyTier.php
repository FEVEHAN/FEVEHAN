<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use Filament\Support\Contracts\HasLabel;

/**
 * Membership tier (decision 0099). Every number comes from
 * config/loyalty.php › tiers; the enum only names the tiers in order.
 */
enum LoyaltyTier: string implements HasLabel
{
    use HasLabelOptions;

    case Member = 'member';
    case Silver = 'silver';
    case Gold = 'gold';

    public function label(): string
    {
        return __($this->config('name'));
    }

    /** Yearly spend (kuruş) that reaches the tier. */
    public function threshold(): int
    {
        return (int) $this->config('threshold');
    }

    /** Points per 10 TL of product total. */
    public function rate(): float
    {
        return (float) $this->config('rate');
    }

    public function birthdayPoints(): int
    {
        return (int) $this->config('birthday');
    }

    public function hasFreeShipping(): bool
    {
        return (bool) $this->config('free_shipping');
    }

    /** @return array<int, string> translated benefit lines */
    public function benefits(): array
    {
        return array_map(fn (string $benefit): string => __($benefit), $this->config('benefits') ?? []);
    }

    public function next(): ?self
    {
        return match ($this) {
            self::Member => self::Silver,
            self::Silver => self::Gold,
            self::Gold => null,
        };
    }

    /** The tier a yearly spend (kuruş) reaches. */
    public static function forSpend(int $spend): self
    {
        $reached = self::Member;

        foreach (self::cases() as $tier) {
            if ($spend >= $tier->threshold()) {
                $reached = $tier;
            }
        }

        return $reached;
    }

    private function config(string $key): mixed
    {
        return config("loyalty.tiers.{$this->value}.{$key}");
    }
}
