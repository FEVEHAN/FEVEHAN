<?php

namespace App\Filament\Resources\Orders\Tables;

use App\Domain\Orders\DeliveryPlan;
use App\Domain\Orders\StorePickup;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Filament\Exports\OrderExporter;
use App\Filament\Resources\Orders\Actions\OrderBulkActions;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Shared\DateRangeFilter;
use App\Filament\Resources\Shared\Display;
use App\Models\Order;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\ExportAction;
use Filament\Actions\ExportBulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\QueryBuilder;
use Filament\Tables\Filters\QueryBuilder\Constraints\DateConstraint;
use Filament\Tables\Filters\QueryBuilder\Constraints\SelectConstraint;
use Filament\Tables\Filters\QueryBuilder\Constraints\TextConstraint;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The order list (docs/40-blueprints/orders.md › Tablo): newest first,
 * amounts right-aligned, every status as a labelled badge, the filters in
 * one row above the table and kept in the address.
 */
class OrdersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withExists(['events as cancellation_waits' => fn (Builder $events) => $events->unansweredCancellation()]))
            ->columns([
                TextColumn::make('number')
                    ->label(__('Sipariş No'))
                    ->fontFamily(FontFamily::Mono)
                    ->searchable()
                    ->copyable()
                    ->sortable(),
                TextColumn::make('customer_name')
                    ->label(__('Müşteri'))
                    ->description(fn (Order $record): ?string => $record->email)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(function (Builder $query) use ($search): void {
                        $query->where('email', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', '%'.preg_replace('/\D+/', '', $search).'%')
                            ->orWhere('shipping_address->first_name', 'like', "%{$search}%")
                            ->orWhere('shipping_address->last_name', 'like', "%{$search}%");
                    })),
                TextColumn::make('grand_total')
                    ->label(__('Tutar'))
                    ->formatStateUsing(fn (?int $state): string => Display::money($state))
                    ->alignEnd()
                    ->extraAttributes(['class' => 'tabular-nums'])
                    ->summarize(Sum::make()->label(__('Toplam'))->formatStateUsing(fn ($state): string => Display::money((int) $state)))
                    ->sortable(),
                TextColumn::make('payment_method')
                    ->label(__('Ödeme Yöntemi')),
                TextColumn::make('payment_status')
                    ->label(__('Ödeme Durumu'))
                    ->badge(),
                TextColumn::make('status')
                    ->label(__('Durum'))
                    ->formatStateUsing(fn (Order $record): string => $record->status_label)
                    ->description(fn (Order $record): ?string => match (true) {
                        (bool) $record->getAttribute('cancellation_waits') => __('İptal istendi'),
                        $record->waitsForChosenDay() => __('Kargo günü: :date', ['date' => date_text(DeliveryPlan::dispatchOf($record), 'day')]),
                        default => null,
                    })
                    ->badge(),
                TextColumn::make('carrier')
                    ->label(__('Kargo'))
                    ->formatStateUsing(fn (Order $record): ?string => $record->carrier_name)
                    ->placeholder(__('Yok'))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('placed_at')
                    ->label(__('Tarih'))
                    ->formatStateUsing(fn ($state): ?string => Display::dateTime($state))
                    ->sortable(),
            ])
            ->defaultSort('placed_at', 'desc')
            ->groups([
                Group::make('status')->label(__('Durum'))->getTitleFromRecordUsing(fn (Order $record): string => $record->status_label),
                Group::make('placed_at')->label(__('Gün'))->date('d.m.Y'),
            ])
            ->recordClasses(fn (Order $record): ?string => $record->status === OrderStatus::PendingPayment
                && $record->payment_method?->value === PaymentMethod::BankTransfer->value
                && $record->transfer_due_at?->isPast() ? 'bg-danger-50 dark:bg-danger-400/10' : null)
            ->filters([
                QueryBuilder::make()
                    ->label(__('Gelişmiş Süzgeç'))
                    ->constraints([
                        TextConstraint::make('number')->label(__('Sipariş No')),
                        TextConstraint::make('email')->label(__('E-posta')),
                        DateConstraint::make('placed_at')->label(__('Sipariş Tarihi')),
                        SelectConstraint::make('status')->label(__('Durum'))->options(OrderStatus::class)->multiple(),
                        TextConstraint::make('coupon_code')->label(__('Kupon')),
                    ]),
                SelectFilter::make('status')
                    ->label(__('Durum'))
                    ->options(OrderStatus::class)
                    ->multiple(),
                SelectFilter::make('payment_method')
                    ->label(__('Ödeme Yöntemi'))
                    ->options(PaymentMethod::class),
                SelectFilter::make('payment_status')
                    ->label(__('Ödeme Durumu'))
                    ->options(PaymentStatus::class),
                SelectFilter::make('carrier')
                    ->label(__('Kargo Firması'))
                    ->options(fn (): array => [...(array) config('shop.carriers'), StorePickup::METHOD => __('Mağazadan Teslim')]),
                DateRangeFilter::make('placed_at', __('Sipariş Tarihi')),
                Filter::make('amount')
                    ->label(__('Tutar Aralığı'))
                    ->schema([
                        Grid::make(2)->schema([
                            TextInput::make('min')->label(__('En Az (TL)'))->numeric()->minValue(0),
                            TextInput::make('max')->label(__('En Çok (TL)'))->numeric()->minValue(0),
                        ]),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when(filled($data['min'] ?? null), fn (Builder $query): Builder => $query->where('grand_total', '>=', (int) round((float) $data['min'] * 100)))
                        ->when(filled($data['max'] ?? null), fn (Builder $query): Builder => $query->where('grand_total', '<=', (int) round((float) $data['max'] * 100))))
                    ->indicateUsing(fn (array $data): array => array_values(array_filter([
                        filled($data['min'] ?? null) ? Indicator::make(__('En az :amount', ['amount' => money((int) round((float) $data['min'] * 100))]))->removeField('min') : null,
                        filled($data['max'] ?? null) ? Indicator::make(__('En çok :amount', ['amount' => money((int) round((float) $data['max'] * 100))]))->removeField('max') : null,
                    ]))),
                Filter::make('transfer_overdue')
                    ->label(__('Havale Süresi Geçenler'))
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query
                        ->where('status', OrderStatus::PendingPayment->value)
                        ->where('payment_method', PaymentMethod::BankTransfer->value)
                        ->where('transfer_due_at', '<', now())),
                Filter::make('cancellation_requested')
                    ->label(__('İptal İstenenler'))
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query->awaitingCancellation()),
                Filter::make('refund_waiting')
                    ->label(__('Para İadesi Bekleyenler'))
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query->whereHas('paymentRefunds', fn (Builder $refunds) => $refunds->open())),
            ])
            ->filtersLayout(FiltersLayout::AboveContentCollapsible)
            ->filtersFormColumns(['md' => 3, 'xl' => 6])
            ->persistFiltersInSession()
            // The page and everything the filters match are two separate choices; a long move goes to the queue.
            ->selectCurrentPageOnly(false)
            ->maxSelectableRecords(null)
            ->headerActions([
                ExportAction::make()
                    ->label(__('Dışa Aktar'))
                    ->exporter(OrderExporter::class)
                    ->visible(fn (): bool => OrderResource::allows('export')),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    ...OrderBulkActions::all(),
                    ExportBulkAction::make()
                        ->label(__('Seçilenleri Dışa Aktar'))
                        ->exporter(OrderExporter::class)
                        ->visible(fn (): bool => OrderResource::allows('export')),
                ]),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->emptyStateHeading(__('Sipariş bulunamadı'))
            ->emptyStateDescription(__('Filtreleri değiştirerek yeniden deneyin.'));
    }
}
