<?php

namespace App\Filament\Resources\Customers\Tables;

use App\Enums\LoyaltyTier;
use App\Enums\OrderStatus;
use App\Filament\Exports\CustomerExporter;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Shared\DateRangeFilter;
use App\Filament\Resources\Shared\Display;
use App\Models\User;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ExportAction;
use Filament\Actions\ExportBulkAction;
use Filament\Actions\ViewAction;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The customer list (docs/40-blueprints/customers.md › Tablo): newest
 * accounts first, the order count and the spend right-aligned.
 */
class CustomersTable
{
    /** Orders that count as spend: placed and not cancelled or unpaid. */
    private const UNCOUNTED = [OrderStatus::PendingPayment, OrderStatus::Cancelled];

    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with('loyaltyAccount')
                ->withCount('orders')
                ->withSum(['orders as spend_total' => fn (Builder $query): Builder => $query->whereNotIn('status', array_map(fn (OrderStatus $status): string => $status->value, self::UNCOUNTED))], 'grand_total'))
            ->columns([
                TextColumn::make('customer_number')
                    ->label(__('Müşteri No'))
                    ->fontFamily(FontFamily::Mono)
                    ->searchable()
                    ->copyable(),
                TextColumn::make('full_name')
                    ->label(__('Ad Soyad'))
                    ->description(fn (User $record): string => $record->email)
                    ->searchable(['first_name', 'last_name', 'email'])
                    ->sortable(['first_name', 'last_name']),
                TextColumn::make('phone')
                    ->label(__('Telefon'))
                    ->searchable()
                    ->placeholder(__('Yok'))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('orders_count')
                    ->label(__('Sipariş'))
                    ->numeric(locale: 'tr')
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('spend_total')
                    ->label(__('Harcama'))
                    ->formatStateUsing(fn ($state): string => Display::money((int) $state))
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('loyaltyAccount.tier')
                    ->label(__('Seviye'))
                    ->badge()
                    ->placeholder(__('Üye')),
                TextColumn::make('loyaltyAccount.balance_available')
                    ->label(__('Puan'))
                    ->formatStateUsing(fn ($state): string => number_text((int) $state))
                    ->placeholder('0')
                    ->alignEnd(),
                IconColumn::make('marketing_email')
                    ->label(__('E-posta İzni'))
                    ->boolean()
                    ->alignCenter(),
                TextColumn::make('last_login_at')
                    ->label(__('Son Giriş'))
                    ->formatStateUsing(fn ($state): ?string => Display::dateTime($state))
                    ->placeholder(__('Yok'))
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->label(__('Kayıt'))
                    ->formatStateUsing(fn ($state): ?string => Display::date($state))
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('tier')
                    ->label(__('Seviye'))
                    ->options(LoyaltyTier::class)
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $query, string $tier): Builder => $tier === LoyaltyTier::Member->value
                            ? $query->where(fn (Builder $query): Builder => $query
                                ->whereDoesntHave('loyaltyAccount')
                                ->orWhereHas('loyaltyAccount', fn (Builder $query): Builder => $query->where('tier', $tier)))
                            : $query->whereHas('loyaltyAccount', fn (Builder $query): Builder => $query->where('tier', $tier)),
                    )),
                TernaryFilter::make('marketing_email')
                    ->label(__('E-posta İzni')),
                TernaryFilter::make('marketing_sms')
                    ->label(__('SMS İzni')),
                Filter::make('without_orders')
                    ->label(__('Siparişi Olmayanlar'))
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query->whereDoesntHave('orders')),
                Filter::make('deletion_requested')
                    ->label(__('Silme Talebi Olanlar'))
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query->whereNotNull('deletion_requested_at')),
                DateRangeFilter::make('created_at', __('Kayıt Tarihi')),
            ])
            ->filtersLayout(FiltersLayout::AboveContentCollapsible)
            ->filtersFormColumns(['md' => 3, 'xl' => 6])
            ->persistFiltersInSession()
            ->headerActions([
                ExportAction::make()
                    ->label(__('Dışa Aktar'))
                    ->exporter(CustomerExporter::class)
                    ->visible(fn (): bool => CustomerResource::allows('export')),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    ExportBulkAction::make()
                        ->label(__('Seçilenleri Dışa Aktar'))
                        ->exporter(CustomerExporter::class)
                        ->visible(fn (): bool => CustomerResource::allows('export')),
                ]),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->emptyStateHeading(__('Müşteri bulunamadı'));
    }
}
