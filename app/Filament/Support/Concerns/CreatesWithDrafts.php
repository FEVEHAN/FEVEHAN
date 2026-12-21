<?php

namespace App\Filament\Support\Concerns;

use Filament\Resources\Pages\CreateRecord;

/**
 * A create page that keeps a draft (StoresDrafts); creating clears it.
 *
 * @mixin CreateRecord
 */
trait CreatesWithDrafts
{
    use StoresDrafts;

    public function create(bool $another = false): void
    {
        parent::create($another);

        $this->forgetDraft();
    }
}
