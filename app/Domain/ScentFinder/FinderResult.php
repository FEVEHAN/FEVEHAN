<?php

namespace App\Domain\ScentFinder;

use App\Models\Product;
use App\Models\ScentFamily;
use Illuminate\Support\Collection;

/**
 * One result of the five answers: the three picks (the chosen family,
 * filled from a neighbouring family when it has fewer), the neighbouring
 * families' best matches, and each card's status line.
 */
final readonly class FinderResult
{
    /**
     * @param  Collection<int, Product>  $picks
     * @param  Collection<int, Product>  $near
     * @param  Collection<int, ScentFamily>  $neighbours  in the families' order
     * @param  array<string, array{0: string, 1: string}>  $notes  product slug => [text, tone]
     */
    public function __construct(
        public Answers $answers,
        public ScentFamily $family,
        public Collection $picks,
        public Collection $near,
        public Collection $neighbours,
        public array $notes,
    ) {}
}
