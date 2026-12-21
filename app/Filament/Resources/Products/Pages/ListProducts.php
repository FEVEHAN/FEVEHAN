<?php

namespace App\Filament\Resources\Products\Pages;

use App\Enums\ProductStatus;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Support\Concerns\UndoesBulkActions;
use App\Models\Product;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListProducts extends ListRecords
{
    use UndoesBulkActions;

    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        $counts = Product::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $tab = fn (ProductStatus $status): Tab => Tab::make($status->label())
            ->badge((int) ($counts[$status->value] ?? 0))
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', $status));

        return [
            'all' => Tab::make(__('Tümü'))->badge((int) $counts->sum()),
            'active' => $tab(ProductStatus::Active),
            'draft' => $tab(ProductStatus::Draft),
            'archived' => $tab(ProductStatus::Archived),
        ];
    }
}
