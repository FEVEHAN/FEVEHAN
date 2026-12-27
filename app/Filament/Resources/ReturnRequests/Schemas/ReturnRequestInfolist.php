<?php

namespace App\Filament\Resources\ReturnRequests\Schemas;

use App\Domain\Orders\OrderStatusTransitions;
use App\Enums\ReturnStatus;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Schemas\RefundsSection;
use App\Filament\Resources\ReturnRequests\Support\ReturnPhotos;
use App\Filament\Resources\Shared\Display;
use App\Models\ReturnItem;
use App\Models\ReturnRequest;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Enums\FontWeight;

/** The return page (docs/40-blueprints/return-requests.md › Görüntüleme). */
class ReturnRequestInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make(__('Özet'))
                    ->columns(['default' => 1, 'sm' => 2, 'lg' => 4])
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('status')
                            ->label(__('Durum'))
                            ->badge(),
                        TextEntry::make('resolution')
                            ->label(__('Çözüm')),
                        TextEntry::make('reason_label')
                            ->label(__('Neden'))
                            ->helperText(fn (ReturnRequest $record): ?string => $record->reason_note),
                        TextEntry::make('created_at')
                            ->label(__('Talep Tarihi'))
                            ->formatStateUsing(fn ($state): ?string => Display::dateTime($state)),
                        TextEntry::make('return_method')
                            ->label(__('Gönderim'))
                            ->formatStateUsing(fn (?string $state): ?string => isset(ReturnRequest::RETURN_METHODS[$state]) ? __(ReturnRequest::RETURN_METHODS[$state]) : $state),
                        TextEntry::make('refund_to')
                            ->label(__('Para Nereye'))
                            ->formatStateUsing(fn (?string $state): ?string => isset(ReturnRequest::REFUND_TO[$state]) ? __(ReturnRequest::REFUND_TO[$state]) : $state)
                            ->placeholder(__('Yok')),
                        TextEntry::make('return_code')
                            ->label(__('İade Kodu'))
                            ->fontFamily(FontFamily::Mono)
                            ->copyable()
                            ->helperText(fn (ReturnRequest $record): ?string => $record->return_code_expires_at !== null
                                ? __(':date tarihine kadar geçerli.', ['date' => Display::date($record->return_code_expires_at)])
                                : null)
                            ->placeholder(__('Yok')),
                        TextEntry::make('tracking_number')
                            ->label(__('Kargo ve Takip No'))
                            ->formatStateUsing(fn (ReturnRequest $record, ?string $state): string => trim((string) config('shop.carriers.'.$record->carrier, $record->carrier).' '.$state))
                            ->fontFamily(FontFamily::Mono)
                            ->placeholder(__('Yok')),
                        TextEntry::make('received_at')
                            ->label(__('Bize Ulaştı'))
                            ->formatStateUsing(fn ($state): ?string => Display::dateTime($state))
                            ->placeholder(__('Yok')),
                        TextEntry::make('inspect_by')
                            ->label(__('Kontrol Son Günü'))
                            ->formatStateUsing(fn ($state): ?string => Display::dateTime($state))
                            ->color(fn (ReturnRequest $record): ?string => $record->status === ReturnStatus::Inspecting && $record->inspect_by?->isPast() ? 'danger' : null)
                            ->visible(fn (ReturnRequest $record): bool => $record->status === ReturnStatus::Inspecting),
                        TextEntry::make('refunded_at')
                            ->label(__('Sonuçlandı'))
                            ->formatStateUsing(fn ($state): ?string => Display::dateTime($state))
                            ->visible(fn (ReturnRequest $record): bool => $record->refunded_at !== null),
                        TextEntry::make('reject_reason')
                            ->label(__('Ret Gerekçesi'))
                            ->color('danger')
                            ->visible(fn (ReturnRequest $record): bool => filled($record->reject_reason))
                            ->columnSpanFull(),
                    ]),
                Section::make(__('İade Edilen Ürünler'))
                    ->columnSpan(['default' => 'full', 'xl' => 2])
                    ->schema([
                        RepeatableEntry::make('items')
                            ->hiddenLabel()
                            ->table([
                                TableColumn::make(__('Ürün')),
                                TableColumn::make(__('Neden')),
                                TableColumn::make(__('Adet'))->alignment(Alignment::End),
                                TableColumn::make(__('İade Tutarı'))->alignment(Alignment::End),
                            ])
                            ->schema([
                                TextEntry::make('orderItem.name')->label(__('Ürün'))
                                    ->helperText(fn (ReturnItem $record): ?string => collect([
                                        $record->orderItem?->variant_name,
                                        $record->exchangeVariant !== null ? __('Değişim: :variant', ['variant' => $record->exchangeVariant->name]) : null,
                                        $record->unopened ? __('Müşteri beyanı: ambalajı açılmadı') : null,
                                    ])->filter()->implode(' · ') ?: null),
                                TextEntry::make('reason')->label(__('Neden'))
                                    ->formatStateUsing(fn (?string $state): ?string => isset(ReturnRequest::REASONS[$state]) ? __(ReturnRequest::REASONS[$state]) : $state)
                                    ->placeholder(__('Yok')),
                                TextEntry::make('quantity')->label(__('Adet'))
                                    ->formatStateUsing(fn (int $state): string => number_text($state))
                                    ->alignEnd(),
                                TextEntry::make('refund_amount')->label(__('İade Tutarı'))
                                    ->formatStateUsing(fn (?int $state): string => Display::money($state))
                                    ->alignEnd(),
                            ]),
                    ]),
                Section::make(__('Para'))
                    ->columnSpan(['default' => 'full', 'xl' => 1])
                    ->schema([
                        TextEntry::make('suggested')
                            ->label(__('Satırların İade Tutarı'))
                            ->state(fn (ReturnRequest $record): int => app(OrderStatusTransitions::class)->suggestedRefund($record))
                            ->formatStateUsing(fn (int $state): string => Display::money($state))
                            ->alignEnd(),
                        TextEntry::make('refund_amount')
                            ->label(__('İade Edilen'))
                            ->formatStateUsing(fn (?int $state): string => Display::money($state))
                            ->weight(FontWeight::SemiBold)
                            ->alignEnd()
                            ->visible(fn (ReturnRequest $record): bool => $record->status === ReturnStatus::Refunded),
                        TextEntry::make('order.number')
                            ->label(__('Sipariş'))
                            ->fontFamily(FontFamily::Mono)
                            ->url(fn (ReturnRequest $record): ?string => $record->order !== null && OrderResource::canView($record->order)
                                ? OrderResource::getUrl('view', ['record' => $record->order])
                                : null)
                            ->alignEnd(),
                        TextEntry::make('order.payment_method')
                            ->label(__('Ödeme Yöntemi'))
                            ->alignEnd(),
                        TextEntry::make('refund_iban')
                            ->label(__('İade IBAN’ı'))
                            ->fontFamily(FontFamily::Mono)
                            ->copyable()
                            ->alignEnd()
                            ->visible(fn (ReturnRequest $record): bool => filled($record->refund_iban)),
                        TextEntry::make('refund_account_holder')
                            ->label(__('Hesap Sahibi'))
                            ->alignEnd()
                            ->visible(fn (ReturnRequest $record): bool => filled($record->refund_account_holder)),
                        TextEntry::make('refundable')
                            ->label(__('Siparişte İade Edilebilir'))
                            ->state(fn (ReturnRequest $record): int => $record->order !== null ? app(OrderStatusTransitions::class)->returnableAmount($record->order) : 0)
                            ->formatStateUsing(fn (int $state): string => Display::money($state))
                            ->alignEnd(),
                        TextEntry::make('customer')
                            ->label(__('Müşteri'))
                            ->state(fn (ReturnRequest $record): array => array_values(array_filter([$record->order?->customer_name, $record->order?->email])))
                            ->listWithLineBreaks(),
                        TextEntry::make('photos')
                            ->label(__('Fotoğraflar'))
                            ->state(fn (ReturnRequest $record): string => ($count = count(ReturnPhotos::for($record))) > 0
                                ? __(':count fotoğraf', ['count' => number_text($count)])
                                : __('Fotoğraf yok')),
                    ]),
                RefundsSection::make()->columnSpanFull(),
            ]);
    }
}
