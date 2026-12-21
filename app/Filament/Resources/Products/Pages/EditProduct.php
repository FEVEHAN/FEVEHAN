<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Products\Schemas\ProductForm;
use App\Filament\Resources\Products\Schemas\ProductFormData;
use App\Filament\Support\CleansFormData;
use App\Filament\Support\Concerns\SavesEditsSafely;
use App\Filament\Support\RedirectsToNewAddress;
use App\Filament\Support\StorefrontAction;
use App\Filament\Support\Trash;
use App\Models\Product;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditProduct extends EditRecord
{
    use CleansFormData, RedirectsToNewAddress, SavesEditsSafely;

    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...Trash::pageActions(),
            StorefrontAction::make(),
            ViewAction::make(),
            DeleteAction::make()
                ->before(function (DeleteAction $action, Product $record): void {
                    $blocker = ProductFormData::deletionBlocker($record);

                    if ($blocker !== null) {
                        Notification::make()->danger()->title(__('Ürün silinemedi'))->body($blocker)->send();
                        $action->cancel();
                    }
                }),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return [...$data, ...ProductForm::noteRows($this->getRecord())];
    }

    protected function prepareFormData(array $data): array
    {
        /** @var Product $product */
        $product = $this->getRecord();

        return ProductFormData::prepare($data, (array) $this->form->getRawState(), $product);
    }

    protected function afterSave(): void
    {
        /** @var Product $product */
        $product = $this->getRecord();

        ProductFormData::afterSave($product, (array) $this->form->getRawState());
    }
}
