<?php

namespace App\Filament\Resources\Orders\Schemas;

use App\Enums\PaymentMethod;
use App\Enums\PaymentRefundStatus;
use App\Filament\Resources\Orders\Actions\PaymentRefundActions;
use App\Filament\Resources\Shared\Display;
use App\Models\Order;
use App\Models\PaymentRefund;
use App\Models\ReturnRequest;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Enums\FontWeight;

/**
 * The money that went back to the payments, or still has to
 * (docs/40-blueprints/orders.md › Para iadeleri): where each part goes,
 * whether it left, and the team's move on it. The order page shows all of
 * the order's refunds, the return page its own.
 */
final class RefundsSection
{
    /** The providers as they write themselves. */
    private const PROVIDERS = ['iyzico' => 'iyzico', 'paytr' => 'PayTR'];

    public static function make(): Section
    {
        return Section::make(__('Para İadeleri'))
            ->description(__('Kart iadesini ödeme kuruluşu gönderir; havaleyi siz yapar, ardından gönderildi olarak işaretlersiniz.'))
            ->collapsible()
            ->visible(fn (Order|ReturnRequest $record): bool => $record->paymentRefunds->isNotEmpty())
            ->schema([
                RepeatableEntry::make('paymentRefunds')
                    ->hiddenLabel()
                    ->table([
                        TableColumn::make(__('Tarih')),
                        TableColumn::make(__('Nereye')),
                        TableColumn::make(__('Durum')),
                        TableColumn::make(__('Referans')),
                        TableColumn::make(__('Tutar'))->alignment(Alignment::End),
                        TableColumn::make(__('İşlem'))->alignment(Alignment::End),
                    ])
                    ->schema([
                        TextEntry::make('created_at')
                            ->label(__('Tarih'))
                            ->state(fn (PaymentRefund $record): ?string => Display::dateTime($record->completed_at ?? $record->created_at)),
                        TextEntry::make('place')
                            ->label(__('Nereye'))
                            ->state(fn (PaymentRefund $record): string => self::place($record))
                            ->helperText(fn (PaymentRefund $record): ?string => self::placeNote($record))
                            ->copyable(fn (PaymentRefund $record): bool => filled($record->returnRequest?->refund_iban) && ! $record->isAutomatic()),
                        TextEntry::make('status')
                            ->label(__('Durum'))
                            ->badge()
                            ->helperText(fn (PaymentRefund $record): ?string => $record->status === PaymentRefundStatus::Failed ? $record->errorText() : $record->user?->full_name),
                        TextEntry::make('reference')
                            ->label(__('Referans'))
                            ->fontFamily(FontFamily::Mono)
                            ->placeholder(__('Yok')),
                        TextEntry::make('amount')
                            ->label(__('Tutar'))
                            ->formatStateUsing(fn (int $state): string => Display::money($state))
                            ->weight(FontWeight::SemiBold)
                            ->alignEnd(),
                        Actions::make([PaymentRefundActions::retry(), PaymentRefundActions::markSent()])
                            ->key('actions')
                            ->alignEnd(),
                    ]),
            ]);
    }

    /** The card, or the account the transfer goes to. */
    private static function place(PaymentRefund $refund): string
    {
        return match (true) {
            $refund->isAutomatic() => $refund->payment->card_label ?? __('Müşterinin Kartı'),
            filled($refund->returnRequest?->refund_iban) => (string) $refund->returnRequest->refund_iban,
            $refund->payment->method === PaymentMethod::BankTransfer => __('Havalenin Geldiği Hesap'),
            default => __('Müşterinin Banka Hesabı'),
        };
    }

    /** Who sends it, the account's holder, or where the team finds the account. */
    private static function placeNote(PaymentRefund $refund): ?string
    {
        return match (true) {
            $refund->isAutomatic() => self::PROVIDERS[$refund->payment->provider] ?? __('Deneme ödemesi'),
            filled($refund->returnRequest?->refund_iban) => $refund->returnRequest->refund_account_holder,
            $refund->payment->method === PaymentMethod::BankTransfer => filled($refund->payment->reference) ? __('Dekont: :reference', ['reference' => $refund->payment->reference]) : null,
            default => __('IBAN’ı müşteri e-postayı yanıtlayarak yazar.'),
        };
    }
}
