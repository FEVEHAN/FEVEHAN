<?php

namespace App\Domain\Payments;

/**
 * What the card's first digits (the BIN) tell: the programme shown above the
 * instalments ("Bonus kart · Garanti BBVA") and which instalment counts the
 * card allows (a debit card allows only the single payment).
 */
final readonly class CardProgram
{
    /** @param  list<int>  $counts */
    public function __construct(
        public string $name,
        public array $counts,
    ) {}
}
