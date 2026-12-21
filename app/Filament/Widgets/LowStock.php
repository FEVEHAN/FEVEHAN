<?php

namespace App\Filament\Widgets;

use App\Domain\Reports\ProductPerformanceReport;
use App\Filament\Pages\Stock;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** Active variants at or under their low-stock line, sold-out ones first. */
class LowStock extends TableWidget
{
    protected static ?int $sort = 7;

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->is_admin && OrderResource::allows('viewAny');
    }

    public function table(Table $table): Table
    {
        $ids = app(ProductPerformanceReport::class)->lowStock(10)->modelKeys();

        return $table
            ->heading(__('Azalan Stok'))
            ->description(__('Eşiğin altındaki etkin ürün seçenekleri.'))
            ->query(fn () => ProductVariant::query()->with('product:id,name')->whereKey($ids)->orderBy('stock'))
            ->columns([
                TextColumn::make('product.name')
                    ->label(__('Ürün'))
                    ->description(fn (ProductVariant $record): ?string => $record->name),
                TextColumn::make('sku')
                    ->label(__('SKU'))
                    ->fontFamily(FontFamily::Mono)
                    ->placeholder(__('Yok')),
                TextColumn::make('stock')
                    ->label(__('Stok'))
                    ->badge()
                    ->formatStateUsing(fn (int $state): string => $state <= 0 ? __('Tükendi') : number_text($state))
                    ->color(fn (int $state): string => $state <= 0 ? 'danger' : 'warning')
                    ->alignEnd(),
            ])
            ->recordUrl(function (ProductVariant $record): ?string {
                $resource = Filament::getModelResource(Product::class);

                if ($resource === null || $record->product === null || ! $resource::canView($record->product)) {
                    return null;
                }

                return $resource::hasPage('view') ? $resource::getUrl('view', ['record' => $record->product]) : ($resource::hasPage('edit') ? $resource::getUrl('edit', ['record' => $record->product]) : null);
            })
            ->paginated(false)
            ->headerActions([
                Action::make('stock')
                    ->label(__('Stok'))
                    ->link()
                    ->visible(fn (): bool => Stock::canAccess())
                    ->url(fn (): string => Stock::getUrl()),
            ])
            ->emptyStateHeading(__('Eşiğin altında ürün yok'));
    }
}
