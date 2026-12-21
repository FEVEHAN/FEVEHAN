<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Products\Schemas\ProductForm;
use App\Filament\Resources\Products\Schemas\ProductFormData;
use App\Filament\Support\CleansFormData;
use App\Filament\Support\Concerns\CreatesWithDrafts;
use App\Filament\Support\CreatesInSteps;
use App\Models\Product;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Component;

class CreateProduct extends CreateRecord
{
    use CleansFormData, CreatesWithDrafts;
    use CreatesInSteps;

    protected static string $resource = ProductResource::class;

    protected function prepareFormData(array $data): array
    {
        return ProductFormData::prepare($data, (array) $this->form->getRawState());
    }

    protected function afterCreate(): void
    {
        /** @var Product $product */
        $product = $this->getRecord();

        ProductFormData::afterSave($product, (array) $this->form->getRawState());
    }

    protected function getRedirectUrl(): string
    {
        return ProductResource::getUrl('edit', ['record' => $this->getRecord()]);
    }

    /** @return array<string, Component> */
    protected function formParts(): array
    {
        return ProductForm::parts();
    }
}
