<?php

namespace App\Filament\Resources\GiftCards\Tables;

use App\Filament\Resources\GiftCards\GiftCardActions;
use App\Filament\Resources\GiftCards\GiftCardResource;
use App\Filament\Resources\Shared\Display;
use App\Models\GiftCard;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The gift cards list. The code is money: the table shows its last four
 * characters only (•••• 4PLD); a full or partial code finds the card.
 */
class GiftCardsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->label(__('Kod'))
                    ->fontFamily(FontFamily::Mono)
                    ->formatStateUsing(fn (GiftCard $record): string => $record->masked_code)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereRaw(
                        "replace(code, '-', '') like ?",
                        ['%'.mb_strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $search)).'%'],
                    )),
                TextColumn::make('initial_amount')
                    ->label(__('İlk Tutar'))
                    ->formatStateUsing(fn (int $state): string => Display::money($state))
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('balance')
                    ->label(__('Bakiye'))
                    ->formatStateUsing(fn (int $state): string => Display::money($state))
                    ->weight('medium')
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('recipient_name')
                    ->label(__('Alıcı'))
                    ->description(fn (GiftCard $record): ?string => $record->recipient_email)
                    ->placeholder(__('Yok'))
                    ->searchable(['recipient_name', 'recipient_email']),
                TextColumn::make('expires_at')
                    ->label(__('Son Kullanma'))
                    ->formatStateUsing(fn (mixed $state): ?string => Display::date($state))
                    ->color(fn (GiftCard $record): ?string => $record->is_expired ? 'danger' : null)
                    ->sortable(),
                TextColumn::make('status')
                    ->label(__('Durum'))
                    ->badge()
                    ->state(fn (GiftCard $record): string => GiftCardResource::status($record)[0])
                    ->color(fn (GiftCard $record): string => GiftCardResource::status($record)[1]),
                IconColumn::make('delivered_at')
                    ->label(__('Gönderildi'))
                    ->state(fn (GiftCard $record): bool => $record->delivered_at !== null)
                    ->boolean(),
                TextColumn::make('created_at')
                    ->label(__('Oluşturulma'))
                    ->formatStateUsing(fn (mixed $state): ?string => Display::dateTime($state))
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Durum'))
                    ->options([
                        'unpaid' => __('Ödeme Bekleniyor'),
                        'usable' => __('Kullanılabilir'),
                        'spent' => __('Bakiyesi Bitti'),
                        'expired' => __('Süresi Doldu'),
                        'inactive' => __('Devre Dışı'),
                        'closed' => __('Kapatıldı'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'unpaid' => $query->awaitingPayment(),
                        'usable' => $query->usable(),
                        'spent' => $query->where('is_active', true)->where('balance', '<=', 0),
                        'expired' => $query->where('is_active', true)->whereDate('expires_at', '<', today()),
                        'inactive' => $query->where('is_active', false)->whereNull('closed_at')->whereNot(fn (Builder $query) => $query->awaitingPayment()),
                        'closed' => $query->whereNotNull('closed_at'),
                        default => $query,
                    }),
                TernaryFilter::make('delivered_at')
                    ->label(__('Gönderim'))
                    ->nullable()
                    ->placeholder(__('Tümü'))
                    ->trueLabel(__('Gönderildi'))
                    ->falseLabel(__('Gönderilmedi')),
                TernaryFilter::make('order_item_id')
                    ->label(__('Kaynak'))
                    ->nullable()
                    ->placeholder(__('Tümü'))
                    ->trueLabel(__('Satın Alma'))
                    ->falseLabel(__('İade Alacağı')),
            ])
            ->recordActions([
                ViewAction::make(),
                ActionGroup::make([
                    GiftCardActions::resend(),
                    GiftCardActions::reissue(),
                    GiftCardActions::refund(),
                    GiftCardActions::toggle(),
                    EditAction::make(),
                ]),
            ]);
    }
}
