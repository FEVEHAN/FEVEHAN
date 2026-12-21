<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Shared\Display;
use App\Models\Order;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** The ten newest orders, each a link to its page; the full list is one click away. */
class RecentOrders extends TableWidget
{
    protected static ?int $sort = 8;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->is_admin && OrderResource::allows('viewAny');
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('Son Siparişler'))
            ->description(__('En son verilen on sipariş.'))
            ->query(fn () => Order::query()->latest('placed_at')->limit(10))
            ->columns([
                TextColumn::make('number')
                    ->label(__('Sipariş No'))
                    ->fontFamily(FontFamily::Mono),
                TextColumn::make('customer_name')
                    ->label(__('Müşteri'))
                    ->description(fn (Order $record): ?string => $record->email),
                TextColumn::make('grand_total')
                    ->label(__('Tutar'))
                    ->formatStateUsing(fn (?int $state): string => Display::money($state))
                    ->alignEnd()
                    ->extraAttributes(['class' => 'tabular-nums']),
                TextColumn::make('payment_status')
                    ->label(__('Ödeme Durumu'))
                    ->badge(),
                TextColumn::make('status')
                    ->label(__('Durum'))
                    ->formatStateUsing(fn (Order $record): string => $record->status_label)
                    ->badge(),
                TextColumn::make('placed_at')
                    ->label(__('Tarih'))
                    ->formatStateUsing(fn ($state): ?string => Display::dateTime($state)),
            ])
            ->recordUrl(fn (Order $record): ?string => OrderResource::canView($record) ? OrderResource::getUrl('view', ['record' => $record]) : null)
            ->paginated(false)
            ->headerActions([
                Action::make('orders')
                    ->label(__('Siparişler'))
                    ->link()
                    ->url(fn (): string => OrderResource::getUrl('index')),
            ])
            ->emptyStateHeading(__('Henüz sipariş yok'));
    }
}
