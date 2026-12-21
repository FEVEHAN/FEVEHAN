<?php

namespace App\Domain\Content\Pages;

use App\Models\Page;

/** Sözleşmelerimiz: the agreements and terms. */
class AgreementsPage extends LegalHub
{
    protected function keys(): array
    {
        return Page::AGREEMENTS;
    }
}
