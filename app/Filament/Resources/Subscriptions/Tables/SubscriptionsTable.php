<?php

namespace App\Filament\Resources\Subscriptions\Tables;

use App\Enums\SubscriptionStatus;
use App\Filament\Resources\Shared\Display;
use App\Filament\Resources\Subscriptions\SubscriptionActions;
use App\Filament\Resources\Subscriptions\SubscriptionResource;
use App\Models\Subscription;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SubscriptionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'variant.product']))
            ->columns([
                TextColumn::make('number')
                    ->label(__('Numara'))
                    ->fontFamily(FontFamily::Mono)
                    ->weight('medium')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where('number', 'like', '%'.mb_strtoupper(trim($search)).'%')),
                TextColumn::make('user.full_name')
                    ->label(__('Müşteri'))
                    ->description(fn (Subscription $record): ?string => $record->user?->email)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('user', fn (Builder $query) => $query
                        ->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%"))),
                TextColumn::make('product')
                    ->label(__('Ürün'))
                    ->state(fn (Subscription $record): string => SubscriptionResource::productText($record)),
                TextColumn::make('interval_months')
                    ->label(__('Sıklık'))
                    ->formatStateUsing(fn (Subscription $record): string => $record->interval_label),
                TextColumn::make('next_delivery_at')
                    ->label(__('Sonraki Teslimat'))
                    ->formatStateUsing(fn (mixed $state): ?string => Display::date($state))
                    ->placeholder(__('Yok'))
                    ->sortable(),
                TextColumn::make('status')
                    ->label(__('Durum'))
                    ->badge(),
                TextColumn::make('price')
                    ->label(__('Teslimat Başı Tutar'))
                    ->state(fn (Subscription $record): int => $record->unit_price * $record->quantity)
                    ->formatStateUsing(fn (int $state): string => Display::money($state))
                    ->alignEnd(),
                TextColumn::make('created_at')
                    ->label(__('Başlangıç'))
                    ->formatStateUsing(fn (mixed $state): ?string => Display::date($state))
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Durum'))
                    ->options(SubscriptionStatus::class),
                SelectFilter::make('interval_months')
                    ->label(__('Sıklık'))
                    ->options(collect((array) config('shop.subscription.intervals'))
                        ->mapWithKeys(fn (int $months): array => [$months => $months === 1 ? __('Her Ay') : __(':count Ayda Bir', ['count' => $months])])
                        ->all()),
                Filter::make('next_delivery_at')
                    ->label(__('Sonraki Teslimat'))
                    ->schema([
                        DatePicker::make('from')->label(__('Sonraki teslimat, başlangıç')),
                        DatePicker::make('until')->label(__('Sonraki teslimat, bitiş')),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date) => $query->whereDate('next_delivery_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, string $date) => $query->whereDate('next_delivery_at', '<=', $date)))
                    ->indicateUsing(fn (array $data): array => array_filter([
                        'from' => filled($data['from'] ?? null) ? __('Teslimat :date ve sonrası', ['date' => Display::date($data['from'])]) : null,
                        'until' => filled($data['until'] ?? null) ? __('Teslimat :date ve öncesi', ['date' => Display::date($data['until'])]) : null,
                    ])),
            ])
            ->recordActions([
                ViewAction::make(),
                ActionGroup::make(SubscriptionActions::all()),
            ]);
    }
}
