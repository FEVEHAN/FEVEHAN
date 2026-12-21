<?php

namespace App\Filament\Widgets;

use App\Domain\Reports\ProductPerformanceReport;
use App\Filament\Pages\Reports\ProductPerformance;
use App\Filament\Resources\Shared\Display;
use App\Filament\Widgets\Concerns\UsesDashboardPeriod;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** The chosen period's five best-selling products by revenue. */
class BestSellers extends TableWidget
{
    use UsesDashboardPeriod;

    protected static ?int $sort = 6;

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('Çok Satanlar'))
            ->description(fn (): string => __(':period, ciroya göre.', ['period' => $this->period()->label()]))
            ->records(fn (): array => app(ProductPerformanceReport::class)
                ->rows($this->period(), 5)
                ->mapWithKeys(fn (array $row, int $index): array => [$index + 1 => $row])
                ->all())
            ->columns([
                TextColumn::make('name')
                    ->label(__('Ürün')),
                TextColumn::make('units')
                    ->label(__('Adet'))
                    ->formatStateUsing(fn (int $state): string => number_text($state))
                    ->alignEnd(),
                TextColumn::make('revenue')
                    ->label(__('Ciro'))
                    ->formatStateUsing(fn (int $state): string => Display::money($state))
                    ->alignEnd(),
            ])
            ->paginated(false)
            ->headerActions([
                Action::make('report')
                    ->label(__('Ürün Performansı'))
                    ->link()
                    ->url(ProductPerformance::getUrl()),
            ])
            ->emptyStateHeading(__('Bu dönemde satış yok'));
    }
}
