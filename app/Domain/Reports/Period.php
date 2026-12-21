<?php

namespace App\Domain\Reports;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * A report period, inclusive of both days, in the shop's time zone, and
 * the period it is compared with: the same number of days right before it
 * (docs/40-blueprints/reports.md › Dönem).
 */
final readonly class Period
{
    /** Presets of the period field and their labels. */
    public const PRESETS = [
        'today' => 'Bugün',
        '7d' => 'Son 7 Gün',
        '30d' => 'Son 30 Gün',
        'this_month' => 'Bu Ay',
        'last_month' => 'Geçen Ay',
        '90d' => 'Son 90 Gün',
        'this_year' => 'Bu Yıl',
        'custom' => 'Tarih Aralığı',
    ];

    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $until,
    ) {}

    public static function between(CarbonInterface|string $from, CarbonInterface|string $until): self
    {
        $start = CarbonImmutable::parse($from)->startOfDay();
        $end = CarbonImmutable::parse($until)->endOfDay();

        return $start->greaterThan($end) ? new self($end->startOfDay(), $start->endOfDay()) : new self($start, $end);
    }

    /** A preset, or the custom days; an unknown preset is the last 30 days. */
    public static function fromPreset(?string $preset, ?string $from = null, ?string $until = null): self
    {
        $today = CarbonImmutable::now();

        return match ($preset) {
            'today' => self::between($today, $today),
            '7d' => self::between($today->subDays(6), $today),
            'this_month' => self::between($today->startOfMonth(), $today),
            'last_month' => self::between($today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()),
            '90d' => self::between($today->subDays(89), $today),
            'this_year' => self::between($today->startOfYear(), $today),
            'custom' => filled($from) && filled($until) ? self::between($from, $until) : self::between($today->subDays(29), $today),
            default => self::between($today->subDays(29), $today),
        };
    }

    public function days(): int
    {
        return (int) $this->from->diffInDays($this->until->startOfDay()) + 1;
    }

    /** The same number of days just before. */
    public function previous(): self
    {
        $days = $this->days();

        return self::between($this->from->subDays($days), $this->from->subDay());
    }

    /** "1–17 Aralık 2026", or one day. */
    public function label(): string
    {
        if ($this->from->isSameDay($this->until)) {
            return date_text($this->from, 'long');
        }

        return date_text($this->from, 'long').' – '.date_text($this->until, 'long');
    }

    /** How the chart groups the days: by day up to a month, by week up to four months, then by month. */
    public function grain(): string
    {
        return match (true) {
            $this->days() <= 31 => 'day',
            $this->days() <= 120 => 'week',
            default => 'month',
        };
    }

    /** The bucket a day falls in ("2026-12-14" for its week's Monday, "2026-12" for a month). */
    public function bucketOf(CarbonInterface|string $day): string
    {
        $day = CarbonImmutable::parse($day);

        return match ($this->grain()) {
            'week' => $day->startOfWeek(CarbonInterface::MONDAY)->toDateString(),
            'month' => $day->format('Y-m'),
            default => $day->toDateString(),
        };
    }

    /**
     * Every bucket of the period, in order, with its label ("14 Aralık", "14 Aralık haftası", "Aralık 2026").
     *
     * @return array<string, string>
     */
    public function buckets(): array
    {
        $buckets = [];
        $day = $this->from;

        while ($day->lessThanOrEqualTo($this->until)) {
            $key = $this->bucketOf($day);
            $buckets[$key] ??= match ($this->grain()) {
                'week' => __(':date haftası', ['date' => date_text(CarbonImmutable::parse($key), 'day')]),
                'month' => date_text($day, 'month'),
                default => date_text($day, 'day'),
            };
            $day = $day->addDay();
        }

        return $buckets;
    }
}
