<?php

namespace App\Domain\Status;

/**
 * The state of one service on the status page (x-status-board): its tone,
 * its word (“Çalışıyor”, “Gecikmeli”, “Kesinti”) and the day bar it leaves
 * (ok, minor, major).
 */
enum Health: string
{
    case Operational = 'success';
    case Degraded = 'warning';
    case Outage = 'danger';

    public function label(): string
    {
        return match ($this) {
            self::Operational => __('Çalışıyor'),
            self::Degraded => __('Gecikmeli'),
            self::Outage => __('Kesinti'),
        };
    }

    /** The day bar this state leaves in the 30-day history. */
    public function day(): string
    {
        return match ($this) {
            self::Operational => 'ok',
            self::Degraded => 'minor',
            self::Outage => 'major',
        };
    }

    public function severity(): int
    {
        return match ($this) {
            self::Operational => 0,
            self::Degraded => 1,
            self::Outage => 2,
        };
    }

    /** The worse of two states. */
    public function worst(self $other): self
    {
        return $other->severity() > $this->severity() ? $other : $this;
    }

    /** A stored value: the tone (success, warning, danger) or the case name; unknown values read as operational. */
    public static function fromStored(mixed $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        $value = strtolower((string) $value);

        return self::tryFrom($value) ?? match ($value) {
            'degraded', 'minor', 'delayed' => self::Degraded,
            'outage', 'major', 'down' => self::Outage,
            default => self::Operational,
        };
    }
}
