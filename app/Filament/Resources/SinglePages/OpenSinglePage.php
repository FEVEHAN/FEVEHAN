<?php

namespace App\Filament\Resources\SinglePages;

use App\Filament\Resources\ServicePages\ServicePageResource;
use App\Models\Page;
use Filament\Resources\Pages\ListRecords;

/** The menu item's address: straight on to the page's form. */
abstract class OpenSinglePage extends ListRecords
{
    public function mount(): void
    {
        $resource = static::getResource();
        abort_unless($resource::canAccess(), 403);
        ServicePageResource::ensure();

        $this->redirect($resource::getUrl('edit', ['record' => Page::query()->where('key', $resource::key())->firstOrFail()]), navigate: true);
    }
}
