<?php

namespace App\Domain\Status;

use Carbon\CarbonImmutable;

/**
 * One incident on the status page: open (investigating, monitoring) or
 * resolved; its updates newest first.
 */
final readonly class Incident
{
    /**
     * @param  list<array{at: CarbonImmutable, text: string}>  $updates
     */
    public function __construct(
        public string $id,
        public string $title,
        public IncidentState $state,
        public CarbonImmutable $startedAt,
        public ?CarbonImmutable $resolvedAt,
        public string $text,
        public array $updates,
    ) {}

    public function isOpen(): bool
    {
        return $this->state !== IncidentState::Resolved;
    }

    /**
     * The meta line: “16 Aralık 2026, 10:20’den beri” while open, the span
     * “11 Aralık 2026, 21:05–21:40” once resolved.
     */
    public function when(): string
    {
        if (! $this->isOpen()) {
            return $this->resolvedAt === null
                ? date_text($this->startedAt).', '.time_text($this->startedAt)
                : StatusBoard::span($this->startedAt, $this->resolvedAt);
        }

        $time = time_text($this->startedAt);

        return __(':date, :time:from beri', [
            'date' => date_text($this->startedAt),
            'time' => $time,
            'from' => tr_suffix($time, 'ablative'),
        ]);
    }

    /** An update's time; with its date when it is not the day the incident began. */
    public function at(CarbonImmutable $time): string
    {
        return $time->isSameDay($this->startedAt) ? time_text($time) : date_text($time).', '.time_text($time);
    }
}
