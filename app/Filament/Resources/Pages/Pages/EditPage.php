<?php

namespace App\Filament\Resources\Pages\Pages;

use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\Pages\Schemas\PageForm;
use App\Filament\Support\CleansFormData;
use App\Filament\Support\Concerns\SavesEditsSafely;
use App\Filament\Support\StorefrontAction;
use App\Filament\Support\Trash;
use App\Models\Page;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditPage extends EditRecord
{
    use CleansFormData, SavesEditsSafely;

    protected static string $resource = PageResource::class;

    /** A service page has a form of its own. */
    public function mount(int|string $record): void
    {
        parent::mount($record);

        /** @var Page $page */
        $page = $this->getRecord();

        if (($url = PageResource::serviceFormUrl($page)) !== null) {
            $this->redirect($url);
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            ...Trash::pageActions(),
            StorefrontAction::make(fn (Page $record): ?string => PageResource::storefrontUrl($record)),
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }

    protected function prepareFormData(array $data): array
    {
        /** @var Page $page */
        $page = $this->getRecord();

        return PageForm::prepare($data, $page);
    }
}
