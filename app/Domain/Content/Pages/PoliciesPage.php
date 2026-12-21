<?php

namespace App\Domain\Content\Pages;

use App\Models\Page;

/** Politikalarımız: the notices, statements and rules. */
class PoliciesPage extends LegalHub
{
    protected function keys(): array
    {
        return Page::POLICIES;
    }
}
