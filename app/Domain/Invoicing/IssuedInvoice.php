<?php

namespace App\Domain\Invoicing;

use Carbon\CarbonInterface;

/** What the integrator returns for an issued invoice. */
final readonly class IssuedInvoice
{
    public function __construct(
        public string $number,
        public ?string $url,
        public CarbonInterface $issuedAt,
    ) {}
}
