<?php

namespace App\Domain\ScentFinder;

use App\Enums\Room;

/**
 * The scent finder's answers as the address carries them
 * (?room=living&time=evening&family=woody&strength=medium&type=any): only
 * known codes are kept, so a hand-edited address can never reach the
 * ranking with a value it does not know. The family is checked against
 * the families in the catalogue.
 */
final readonly class Answers
{
    /** @param  array<string, string>  $values  name => code, in question order */
    private function __construct(public array $values) {}

    /**
     * @param  array<string, mixed>  $input  the query string (or a stored profile)
     * @param  list<string>  $families  the family keys in the catalogue
     */
    public static function from(array $input, array $families): self
    {
        $allowed = [
            'room' => array_map(fn (Room $room): string => $room->value, Room::cases()),
            'time' => Questions::TIMES,
            'family' => $families,
            'strength' => Questions::STRENGTHS,
            'type' => Questions::TYPES,
        ];

        $values = [];

        foreach (Questions::NAMES as $name) {
            $value = $input[$name] ?? null;

            if (is_string($value) && in_array($value, $allowed[$name], true)) {
                $values[$name] = $value;
            }
        }

        return new self($values);
    }

    public function get(string $name): ?string
    {
        return $this->values[$name] ?? null;
    }

    public function has(string $name): bool
    {
        return isset($this->values[$name]);
    }

    /** Every question is answered: the result can be drawn. */
    public function isComplete(): bool
    {
        return count($this->values) === count(Questions::NAMES);
    }

    /** The number (1–5) of the first question without an answer, or null. */
    public function firstMissingStep(): ?int
    {
        foreach (Questions::NAMES as $index => $name) {
            if (! $this->has($name)) {
                return $index + 1;
            }
        }

        return null;
    }

    /**
     * The answers as query parameters, in question order.
     *
     * @return array<string, string>
     */
    public function query(): array
    {
        return $this->values;
    }
}
