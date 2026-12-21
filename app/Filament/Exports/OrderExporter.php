<?php

namespace App\Filament\Exports;

use App\Models\Order;
use Filament\Actions\Exports\ExportColumn;

/** Siparişler: one row per order, amounts in lira. */
class OrderExporter extends PanelExporter
{
    protected static ?string $model = Order::class;

    /** @return array<int, ExportColumn> */
    public static function getColumns(): array
    {
        return [
            ExportColumn::make('number')->label(__('Sipariş No')),
            self::day(ExportColumn::make('placed_at')->label(__('Tarih'))),
            ExportColumn::make('status')->label(__('Durum'))->state(fn (Order $record): string => $record->status_label),
            ExportColumn::make('payment_status')->label(__('Ödeme Durumu'))->state(fn (Order $record): string => (string) $record->payment_status?->label()),
            ExportColumn::make('payment_method')->label(__('Ödeme Yöntemi'))->state(fn (Order $record): string => (string) $record->payment_method?->label()),
            ExportColumn::make('customer_name')->label(__('Müşteri')),
            ExportColumn::make('email')->label(__('E-posta')),
            ExportColumn::make('phone')->label(__('Telefon')),
            self::lira(ExportColumn::make('subtotal')->label(__('Ara Toplam'))),
            self::lira(ExportColumn::make('discount_total')->label(__('İndirim'))),
            self::lira(ExportColumn::make('shipping_total')->label(__('Kargo'))),
            self::lira(ExportColumn::make('tax_total')->label(__('KDV'))),
            self::lira(ExportColumn::make('grand_total')->label(__('Toplam'))),
            ExportColumn::make('coupon_code')->label(__('Kupon')),
            ExportColumn::make('carrier')->label(__('Kargo Firması'))->state(fn (Order $record): ?string => $record->carrier_name),
            ExportColumn::make('tracking_number')->label(__('Takip No')),
        ];
    }
}
