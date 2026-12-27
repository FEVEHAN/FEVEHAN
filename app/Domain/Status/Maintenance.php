<?php

namespace App\Domain\Status;

use Carbon\CarbonImmutable;

/** A planned maintenance window on the status page. */
final readonly class Maintenance
{
    public function __construct(
        public string $id,
        public string $title,
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
        public string $text,
    ) {}

    /** Under way now (the badge says “Sürüyor” instead of “Planlandı”). */
    public function isUnderway(?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();

        return $this->startsAt->lessThanOrEqualTo($now) && $this->endsAt->greaterThan($now);
    }

    public function label(): string
    {
        return $this->isUnderway() ? __('Sürüyor') : __('Planlandı');
    }

    public function tone(): string
    {
        return $this->isUnderway() ? 'warning' : 'info';
    }

    /** “22 Aralık 2026, 03:00–04:00”. */
    public function when(): string
    {
        return __ctx('planned', ':time', ['time' => StatusBoard::span($this->startsAt, $this->endsAt)]);
    }
}
