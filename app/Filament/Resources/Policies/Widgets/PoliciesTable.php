<?php

namespace App\Filament\Resources\Policies\Widgets;

use App\Models\Page;

class PoliciesTable extends LegalTextsTable
{
    protected function keys(): array
    {
        return Page::POLICIES;
    }

    protected function title(): string
    {
        return __('Politikalar');
    }

    protected function description(): string
    {
        return __('Aydınlatma metinleri, beyanlar ve kurallar.');
    }
}
