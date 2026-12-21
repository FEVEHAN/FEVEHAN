<?php

namespace App\Filament\Resources\Policies\Widgets;

use App\Models\Page;

class AgreementsTable extends LegalTextsTable
{
    protected function keys(): array
    {
        return Page::AGREEMENTS;
    }

    protected function title(): string
    {
        return __('Sözleşmeler');
    }

    protected function description(): string
    {
        return __('Müşterinin onayladığı sözleşmeler ve katılım koşulları.');
    }
}
