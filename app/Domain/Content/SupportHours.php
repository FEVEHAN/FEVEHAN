<?php

namespace App\Domain\Content;

use Carbon\CarbonInterface;

/**
 * When a person answers (contact page “Şu an açığız”, the assistant's
 * hours and its hand-over): weekdays within a span written the shop's
 * way, “09:00–18:00”. The team's hours are config('shop.company.hours');
 * live support's are config('shop.company.live_hours'), the team's when
 * not set.
 */
final class SupportHours
{
    /** ISO weekdays a person answers: Monday to Friday. */
    private const DAYS = [1, 2, 3, 4, 5];

    public function __construct(private readonly string $span) {}

    public static function team(): self
    {
        return new self((string) config('shop.company.hours', '09:00–18:00'));
    }

    public static function live(): self
    {
        return new self((string) (config('shop.company.live_hours') ?: config('shop.company.hours', '09:00–18:00')));
    }

    /** Whether someone answers at the given time (now by default, the shop's time zone). */
    public function isOpen(?CarbonInterface $at = null): bool
    {
        $at ??= now();
        [$opens, $closes] = $this->bounds();

        if ($opens === null || ! in_array($at->dayOfWeekIso, self::DAYS, true)) {
            return false;
        }

        $minute = $at->hour * 60 + $at->minute;

        return $minute >= $opens && $minute < $closes;
    }

    /** The span in the page's language: “09:00–18:00” / “09:00–18:00”. */
    public function text(): string
    {
        return (string) preg_replace_callback(
            '/\b(\d{1,2})[.:](\d{2})\b/',
            fn (array $time): string => time_text(sprintf('%02d:%02d', $time[1], $time[2])),
            $this->span,
        );
    }

    /**
     * schema.org OpeningHoursSpecification, null when the span cannot be read.
     *
     * @return array{'@type': string, dayOfWeek: list<string>, opens: string, closes: string}|null
     */
    public function schema(): ?array
    {
        [$opens, $closes] = $this->bounds();

        return $opens === null || $closes === null ? null : [
            '@type' => 'OpeningHoursSpecification',
            'dayOfWeek' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'],
            'opens' => sprintf('%02d:%02d', intdiv($opens, 60), $opens % 60),
            'closes' => sprintf('%02d:%02d', intdiv($closes, 60), $closes % 60),
        ];
    }

    /** “Hafta içi 09:00–18:00”. */
    public function weekdays(): string
    {
        return __('Hafta içi :hours', ['hours' => $this->text()]);
    }

    /** @return array{0: ?int, 1: ?int} minutes from midnight */
    private function bounds(): array
    {
        if (preg_match('/(\d{1,2})[.:](\d{2})\s*[–-]\s*(\d{1,2})[.:](\d{2})/u', $this->span, $match) !== 1) {
            return [null, null];
        }

        return [(int) $match[1] * 60 + (int) $match[2], (int) $match[3] * 60 + (int) $match[4]];
    }
}
