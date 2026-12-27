<?php

namespace App\Filament\Resources\Products\Pages;

use App\Domain\Product\SafetySheets;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Products\Schemas\ProductForm;
use App\Filament\Resources\Products\Schemas\ProductFormData;
use App\Filament\Support\CleansFormData;
use App\Filament\Support\Concerns\SavesEditsSafely;
use App\Filament\Support\RedirectsToNewAddress;
use App\Filament\Support\SafetySheetsAction;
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
            SafetySheetsAction::make(fn (Product $record): array => self::safetySheets($record)),
            ViewAction::make(),
            DeleteAction::make()
                ->before(function (DeleteAction $action, Product $record): void {
                    $blocker = ProductFormData::deletionBlocker($record);

                    if ($blocker !== null) {
                        Notification::make()->danger()->title(__('Ürün Silinemedi'))->body($blocker)->send();
                        $action->cancel();
                    }
                }),
        ];
    }

    /**
     * The product's own safety data sheet, named after the code of its
     * default size; a product that is not shipped (a gift card, a ticket)
     * has none.
     *
     * @return array<string, string>
     */
    private static function safetySheets(Product $product): array
    {
        $name = $product->type->isPhysical() ? SafetySheets::nameFor($product) : null;

        return $name === null ? [] : [$name => (string) $product->name];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return [...ProductFormData::fill($data), ...ProductForm::noteRows($this->getRecord())];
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
