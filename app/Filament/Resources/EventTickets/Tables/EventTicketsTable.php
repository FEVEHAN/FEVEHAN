<?php

namespace App\Filament\Resources\EventTickets\Tables;

use App\Enums\ProductType;
use App\Events\EventTicketsIssued;
use App\Filament\Resources\EventTickets\EventTicketResource;
use App\Filament\Resources\Shared\Display;
use App\Models\EventTicket;
use App\Models\Product;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** The tickets list: one row per seat, newest first; a code or a holder's name finds it. */
class EventTicketsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['product', 'orderItem.order']))
            ->columns([
                TextColumn::make('code')
                    ->label(__('Bilet Kodu'))
                    ->fontFamily(FontFamily::Mono)
                    ->copyable()
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereRaw(
                        "replace(code, '-', '') like ?",
                        ['%'.mb_strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $search)).'%'],
                    )),
                TextColumn::make('product.name')
                    ->label(__('Etkinlik'))
                    ->description(fn (EventTicket $record): ?string => $record->product?->eventStartsAt() ? Display::dateTime($record->product->eventStartsAt()) : null)
                    ->wrap(),
                TextColumn::make('holder_name')
                    ->label(__('Bilet Sahibi'))
                    ->placeholder(__('Yok'))
                    ->searchable(),
                TextColumn::make('orderItem.order.number')
                    ->label(__('Sipariş'))
                    ->fontFamily(FontFamily::Mono)
                    ->toggleable(),
                TextColumn::make('status')
                    ->label(__('Durum'))
                    ->badge()
                    ->state(fn (EventTicket $record): string => EventTicketResource::status($record)[0])
                    ->color(fn (EventTicket $record): string => EventTicketResource::status($record)[1]),
                TextColumn::make('checked_in_at')
                    ->label(__('Giriş'))
                    ->formatStateUsing(fn (mixed $state): ?string => Display::dateTime($state))
                    ->placeholder(__('Yok'))
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label(__('Oluşturulma'))
                    ->formatStateUsing(fn (mixed $state): ?string => Display::dateTime($state))
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('product_id')
                    ->label(__('Etkinlik'))
                    ->options(fn (): array => Product::query()->where('type', ProductType::EventTicket)->orderBy('id')->get()->mapWithKeys(fn (Product $product): array => [$product->id => (string) $product->name])->all()),
                SelectFilter::make('status')
                    ->label(__('Durum'))
                    ->options([
                        'valid' => __('Geçerli'),
                        'checked_in' => __('Giriş Yaptı'),
                        'unpaid' => __('Ödeme Bekliyor'),
                        'cancelled' => __('İptal Edildi'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'valid' => $query->valid()->whereNull('checked_in_at'),
                        'checked_in' => $query->valid()->whereNotNull('checked_in_at'),
                        'unpaid' => $query->whereNull('issued_at')->whereNull('cancelled_at'),
                        'cancelled' => $query->whereNotNull('cancelled_at'),
                        default => $query,
                    }),
            ])
            ->recordActions([
                Action::make('resend')
                    ->label(__('E-postayı Yeniden Gönder'))
                    ->icon(Heroicon::OutlinedPaperAirplane)
                    ->requiresConfirmation()
                    ->modalDescription(__('Bu siparişteki geçerli biletler, kodlarıyla alıcıya yeniden e-postalanır.'))
                    ->visible(fn (EventTicket $record): bool => $record->isValid() && EventTicketResource::allows('checkIn'))
                    ->authorize(fn (): bool => EventTicketResource::allows('checkIn'))
                    ->action(function (EventTicket $record): void {
                        $ids = EventTicket::query()->valid()->where('order_item_id', $record->order_item_id)->orderBy('id')->pluck('id')->all();
                        EventTicketsIssued::dispatch($record->orderItem->order, $ids, resent: true);
                        Notification::make()->success()->title(__('Biletler yeniden gönderildi.'))->send();
                    }),
                Action::make('undoCheckIn')
                    ->label(__('Girişi Geri Al'))
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->requiresConfirmation()
                    ->modalDescription(__('Bilet yanlışlıkla okutulduysa yeniden kullanılabilir olur.'))
                    ->visible(fn (EventTicket $record): bool => $record->checked_in_at !== null && EventTicketResource::allows('checkIn'))
                    ->authorize(fn (): bool => EventTicketResource::allows('checkIn'))
                    ->action(function (EventTicket $record): void {
                        $record->forceFill(['checked_in_at' => null, 'checked_in_by' => null])->save();
                        Notification::make()->success()->title(__('Giriş geri alındı.'))->send();
                    }),
                Action::make('cancel')
                    ->label(__('Bileti İptal Et'))
                    ->icon(Heroicon::OutlinedXCircle)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription(__('Yalnız bu bilet geçersiz olur: para iade edilmez, koltuk satışa dönmez. Ücreti de iade edecekseniz siparişin sayfasındaki “Siparişten Ürün Çıkar” eylemini kullanın.'))
                    ->visible(fn (EventTicket $record): bool => $record->cancelled_at === null && EventTicketResource::allows('cancel'))
                    ->authorize(fn (): bool => EventTicketResource::allows('cancel'))
                    ->action(function (EventTicket $record): void {
                        $record->forceFill(['cancelled_at' => now()])->save();
                        Notification::make()->success()->title(__('Bilet iptal edildi.'))->send();
                    }),
            ]);
    }
}
