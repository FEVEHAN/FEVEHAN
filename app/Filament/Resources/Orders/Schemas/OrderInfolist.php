<?php

namespace App\Filament\Resources\Orders\Schemas;

use App\Domain\Orders\DeliveryPlan;
use App\Domain\Orders\OrderStatusTransitions;
use App\Enums\BillingType;
use App\Enums\OrderStatus;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Orders\Actions\OrderActions;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\ReturnRequests\ReturnRequestResource;
use App\Filament\Resources\Shared\Display;
use App\Filament\Support\Fields;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\ReturnRequest;
use App\Models\Shipment;
use App\Support\Format;
use App\Support\Localization\Locales;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Enums\FontWeight;

/**
 * The order page (docs/40-blueprints/orders.md › Görüntüleme): the
 * customer's cancellation request while it waits, the state, then the lines
 * and the totals, the customer and the addresses, the money and the
 * parcels, and the timeline the customer sees.
 */
class OrderInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                self::cancellationRequest()->columnSpanFull(),
                self::summary()->columnSpanFull(),
                Grid::make(1)
                    ->columnSpan(['default' => 'full', 'xl' => 2])
                    ->schema([self::lines(), self::payments(), RefundsSection::make(), self::shipments(), self::timeline(), self::returns()]),
                Grid::make(1)
                    ->columnSpan(['default' => 'full', 'xl' => 1])
                    ->schema([self::totals(), self::customer(), self::addresses()]),
            ]);
    }

    /** What the customer wants cancelled, with the move that answers it: the whole order, or the lines they chose. */
    private static function cancellationRequest(): Callout
    {
        $asksWhole = fn (Order $order): bool => ($order->cancellationRequest()?->request['units'] ?? []) === [];

        return Callout::make(__('Müşteri iptal istiyor'))
            ->key('cancellationRequest')
            ->warning()
            ->visible(fn (Order $record): bool => $record->cancellationRequest() !== null)
            ->description(fn (Order $record): string => implode(' ', array_filter([
                __(':request, :date.', ['request' => $record->cancellationRequest()->note, 'date' => Display::dateTime($record->cancellationRequest()->happened_at)]),
                __('Paketi durdurun; müşteri sonucu aynı gün bekliyor.'),
                OrderResource::allows('cancel') ? null : __('İptali ve para iadesini yönetici yapar.'),
            ])))
            ->actions([
                OrderActions::cancel()->hidden(fn (Order $record): bool => ! $asksWhole($record)),
                OrderActions::cancelLines()->hidden(fn (Order $record): bool => $asksWhole($record)),
            ]);
    }

    private static function summary(): Section
    {
        return Section::make(__('Özet'))
            ->columns(['default' => 1, 'sm' => 2, 'lg' => 4])
            ->schema([
                TextEntry::make('status')
                    ->label(__('Durum'))
                    ->formatStateUsing(fn (Order $record): string => $record->status_label)
                    ->badge(),
                TextEntry::make('payment_status')
                    ->label(__('Ödeme Durumu'))
                    ->badge(),
                TextEntry::make('payment_method')
                    ->label(__('Ödeme Yöntemi')),
                TextEntry::make('placed_at')
                    ->label(__('Sipariş Tarihi'))
                    ->formatStateUsing(fn ($state): ?string => Display::dateTime($state)),
                TextEntry::make('transfer_due_at')
                    ->label(__('Son Ödeme Günü'))
                    ->formatStateUsing(fn ($state): ?string => Display::dateTime($state))
                    ->color(fn (Order $record): ?string => $record->transfer_due_at?->isPast() ? 'danger' : null)
                    ->visible(fn (Order $record): bool => $record->status === OrderStatus::PendingPayment && $record->transfer_due_at !== null),
                TextEntry::make('carrier')
                    ->label(__('Kargo Firması'))
                    ->formatStateUsing(fn (Order $record): ?string => $record->carrier_name)
                    ->placeholder(__('Yok')),
                TextEntry::make('tracking_number')
                    ->label(__('Takip No'))
                    ->fontFamily(FontFamily::Mono)
                    ->copyable()
                    ->placeholder(__('Yok')),
                TextEntry::make('eta')
                    ->label(__('Tahmini Teslim'))
                    ->formatStateUsing(fn ($state): ?string => is_string($state) ? $state : Display::date($state))
                    ->placeholder(__('Yok'))
                    ->visible(fn (Order $record): bool => $record->delivered_at === null && $record->status->isOpen()),
                TextEntry::make('delivery_date')
                    ->label(__('Müşterinin Seçtiği Gün'))
                    ->formatStateUsing(fn (string $state): ?string => Display::date($state))
                    ->helperText(fn (Order $record): string => __('Kargo günü: :date', ['date' => date_text(DeliveryPlan::dispatchOf($record), 'day')]))
                    ->visible(fn (Order $record): bool => $record->waitsForChosenDay()),
                TextEntry::make('delivered_at')
                    ->label(__('Teslim Tarihi'))
                    ->formatStateUsing(fn ($state): ?string => Display::dateTime($state))
                    ->visible(fn (Order $record): bool => $record->delivered_at !== null),
                TextEntry::make('cancel_reason')
                    ->label(__('İptal Nedeni'))
                    ->visible(fn (Order $record): bool => $record->status === OrderStatus::Cancelled),
                TextEntry::make('invoice_number')
                    ->label(__('Fatura No'))
                    ->fontFamily(FontFamily::Mono)
                    ->url(fn (Order $record): ?string => $record->getAttribute('invoice_url'), shouldOpenInNewTab: true)
                    ->placeholder(__('Kesilmedi')),
                TextEntry::make('refundable')
                    ->label(__('İade Edilebilir'))
                    ->state(fn (Order $record): int => app(OrderStatusTransitions::class)->returnableAmount($record))
                    ->formatStateUsing(fn (int $state): string => Display::money($state))
                    ->visible(fn (Order $record): bool => app(OrderStatusTransitions::class)->canRefund($record)),
            ]);
    }

    private static function lines(): Section
    {
        return Section::make(__('Ürünler'))
            ->schema([
                RepeatableEntry::make('items')
                    ->hiddenLabel()
                    ->table([
                        TableColumn::make(__('Ürün')),
                        TableColumn::make(__('SKU')),
                        TableColumn::make(__('Adet'))->alignment(Alignment::End),
                        TableColumn::make(__('Birim Fiyat'))->alignment(Alignment::End),
                        TableColumn::make(__('Tutar'))->alignment(Alignment::End),
                    ])
                    ->schema([
                        TextEntry::make('name')
                            ->label(__('Ürün'))
                            ->helperText(fn (OrderItem $record): ?string => implode(' · ', array_filter([$record->variant_name, $record->isAddOn() ? __('Sonradan eklendi') : null])) ?: null),
                        TextEntry::make('sku')
                            ->label(__('SKU'))
                            ->fontFamily(FontFamily::Mono)
                            ->placeholder(__('Yok')),
                        TextEntry::make('quantity')
                            ->label(__('Adet'))
                            ->formatStateUsing(fn (OrderItem $record): string => $record->returned_quantity > 0
                                ? __(':quantity (:returned iade)', ['quantity' => number_text($record->quantity), 'returned' => number_text($record->returned_quantity)])
                                : number_text($record->quantity))
                            ->alignEnd(),
                        TextEntry::make('unit_price')
                            ->label(__('Birim Fiyat'))
                            ->formatStateUsing(fn (?int $state): string => Display::money($state))
                            ->alignEnd(),
                        TextEntry::make('line_total')
                            ->label(__('Tutar'))
                            ->formatStateUsing(fn (?int $state): string => Display::money($state))
                            ->weight(FontWeight::SemiBold)
                            ->alignEnd(),
                    ]),
            ]);
    }

    private static function totals(): Section
    {
        $amount = fn (string $column, string $label, bool $discount = false): TextEntry => TextEntry::make($column)
            ->label($label)
            ->formatStateUsing(fn (?int $state): string => ($discount ? '−' : '').Display::money($state))
            ->alignEnd()
            ->visible(fn (Order $record): bool => (int) $record->getAttribute($column) > 0);

        return Section::make(__('Tutarlar'))
            ->schema([
                TextEntry::make('subtotal')
                    ->label(__('Ara Toplam'))
                    ->formatStateUsing(fn (?int $state): string => Display::money($state))
                    ->alignEnd(),
                $amount('discount_total', __('İndirim'), true)
                    ->helperText(fn (Order $record): ?string => $record->coupon_code !== null ? __('Kupon: :code', ['code' => $record->coupon_code]) : null),
                TextEntry::make('shipping_total')
                    ->label(__('Kargo'))
                    ->formatStateUsing(fn (?int $state): string => (int) $state > 0 ? Display::money($state) : __('Ücretsiz'))
                    ->alignEnd()
                    ->visible(fn (Order $record): bool => ! $record->isDigitalOnly()),
                $amount('cod_fee', __('Kapıda Ödeme Bedeli')),
                $amount('installment_fee', __('Taksit Farkı')),
                $amount('gift_wrap_total', __('Hediye Paketi')),
                $amount('transfer_discount', __('Havale İndirimi'), true),
                $amount('points_value', __('Puan'), true),
                $amount('gift_card_total', __('Hediye Kartı'), true),
                TextEntry::make('tax_total')
                    ->label(__('KDV (dâhil)'))
                    ->formatStateUsing(fn (?int $state): string => Display::money($state))
                    ->alignEnd(),
                TextEntry::make('grand_total')
                    ->label(__('Toplam'))
                    ->formatStateUsing(fn (?int $state): string => Display::money($state))
                    ->weight(FontWeight::Bold)
                    ->alignEnd(),
                TextEntry::make('payable_amount')
                    ->label(__('Ödenecek'))
                    ->formatStateUsing(fn (?int $state): string => Display::money($state))
                    ->alignEnd()
                    ->visible(fn (Order $record): bool => $record->gift_card_total > 0),
            ]);
    }

    private static function customer(): Section
    {
        return Section::make(__('Müşteri'))
            ->schema([
                TextEntry::make('customer_name')
                    ->label(__('Ad Soyad'))
                    ->url(fn (Order $record): ?string => $record->user_id !== null && CustomerResource::canView($record->user)
                        ? CustomerResource::getUrl('view', ['record' => $record->user_id])
                        : null)
                    ->helperText(fn (Order $record): string => $record->user_id !== null
                        ? __('Müşteri no: :number', ['number' => $record->user->customer_number])
                        : __('Üye olmadan sipariş verdi.')),
                TextEntry::make('email')
                    ->label(__('E-posta'))
                    ->copyable(),
                TextEntry::make('phone')
                    ->label(__('Telefon'))
                    ->copyable()
                    ->placeholder(__('Yok')),
                TextEntry::make('locale')
                    ->label(__('Dil'))
                    ->formatStateUsing(fn (?string $state): string => Fields::localeLabel($state ?: Locales::DEFAULT)),
                TextEntry::make('customer_note')
                    ->label(__('Müşteri Notu'))
                    ->placeholder(__('Yok')),
                TextEntry::make('gift_message')
                    ->label(__('Hediye Mesajı'))
                    ->visible(fn (Order $record): bool => filled($record->gift_message)),
            ]);
    }

    private static function addresses(): Section
    {
        return Section::make(__('Adresler'))
            ->schema([
                TextEntry::make('shipping_address')
                    ->label(__('Teslimat Adresi'))
                    ->state(fn (Order $record): array => self::addressLines($record->shipping_address ?? []))
                    ->listWithLineBreaks()
                    ->visible(fn (Order $record): bool => ! $record->isDigitalOnly()),
                TextEntry::make('delivery_note')
                    ->label(__('Teslimat Notu'))
                    ->state(fn (Order $record): ?string => $record->delivery_note ?? ($record->shipping_address['delivery_note'] ?? null))
                    ->placeholder(__('Yok'))
                    ->visible(fn (Order $record): bool => ! $record->isDigitalOnly()),
                TextEntry::make('billing_address')
                    ->label(__('Fatura Adresi'))
                    ->state(fn (Order $record): array => self::billingLines($record))
                    ->listWithLineBreaks(),
                TextEntry::make('national_id')
                    ->label(__('T.C. Kimlik Numarası'))
                    ->state(fn (Order $record): ?string => Format::maskedIdentity($record->national_id))
                    ->placeholder(__('Yazılmadı; fatura :number ile kesilir.', ['number' => config('shop.end_consumer_national_id')]))
                    ->visible(fn (Order $record): bool => ! self::isCorporateInvoice($record)),
            ]);
    }

    private static function payments(): Section
    {
        return Section::make(__('Ödeme Kayıtları'))
            ->collapsible()
            ->schema([
                RepeatableEntry::make('payments')
                    ->hiddenLabel()
                    ->placeholder(__('Henüz ödeme kaydı yok.'))
                    ->table([
                        TableColumn::make(__('Tarih')),
                        TableColumn::make(__('Yöntem')),
                        TableColumn::make(__('Durum')),
                        TableColumn::make(__('Referans')),
                        TableColumn::make(__('Tutar'))->alignment(Alignment::End),
                        TableColumn::make(__('İade Edilen'))->alignment(Alignment::End),
                    ])
                    ->schema([
                        TextEntry::make('paid_at')
                            ->label(__('Tarih'))
                            ->formatStateUsing(fn ($state): ?string => Display::dateTime($state))
                            ->placeholder(__('Yok')),
                        TextEntry::make('method')
                            ->label(__('Yöntem'))
                            ->helperText(fn (Payment $record): ?string => implode(' · ', array_filter([
                                $record->card_label,
                                $record->isAddOn() ? __('Sonradan eklenen ürün') : null,
                                $record->wasSentBack() ? __('Karta geri gönderildi') : null,
                            ])) ?: null),
                        TextEntry::make('status')
                            ->label(__('Durum'))
                            ->badge(),
                        TextEntry::make('reference')
                            ->label(__('Referans'))
                            ->fontFamily(FontFamily::Mono)
                            ->placeholder(__('Yok')),
                        TextEntry::make('amount')
                            ->label(__('Tutar'))
                            ->formatStateUsing(fn (?int $state): string => Display::money($state))
                            ->alignEnd(),
                        TextEntry::make('refunded_amount')
                            ->label(__('İade Edilen'))
                            ->formatStateUsing(fn (?int $state): string => (int) $state > 0 ? Display::money($state) : __('Yok'))
                            ->alignEnd(),
                    ]),
            ]);
    }

    private static function shipments(): Section
    {
        return Section::make(__('Kargo Paketleri'))
            ->collapsible()
            ->visible(fn (Order $record): bool => $record->shipments->isNotEmpty())
            ->schema([
                RepeatableEntry::make('shipments')
                    ->hiddenLabel()
                    ->table([
                        TableColumn::make(__('Firma ve Gönderim')),
                        TableColumn::make(__('Takip No')),
                        TableColumn::make(__('Durum')),
                        TableColumn::make(__('Etiket')),
                        TableColumn::make(__('Paketteki Ürünler')),
                    ])
                    ->schema([
                        TextEntry::make('carrier_name')
                            ->label(__('Firma ve Gönderim'))
                            ->helperText(fn (Shipment $record): ?string => Display::dateTime($record->shipped_at)),
                        TextEntry::make('tracking_number')
                            ->label(__('Takip No'))
                            ->fontFamily(FontFamily::Mono)
                            ->extraAttributes(['class' => 'whitespace-nowrap'])
                            ->copyable(),
                        TextEntry::make('status')
                            ->label(__('Durum'))
                            ->badge(),
                        TextEntry::make('label')
                            ->label(__('Etiket'))
                            ->state(fn (Shipment $record): ?string => filled($record->label) ? __('Etiketi İndir') : null)
                            ->url(fn (Shipment $record): ?string => filled($record->label) ? route('shipment-label', $record) : null)
                            ->openUrlInNewTab()
                            ->placeholder(__('Yok')),
                        TextEntry::make('parcel_items')
                            ->label(__('Paketteki Ürünler'))
                            ->state(fn (Shipment $record): array => self::parcelLines($record))
                            ->listWithLineBreaks(),
                    ]),
            ]);
    }

    private static function timeline(): Section
    {
        return Section::make(__('Hareketler'))
            ->description(__('Müşterinin sipariş sayfasında gördüğü adımlar.'))
            ->collapsible()
            ->schema([
                RepeatableEntry::make('events')
                    ->hiddenLabel()
                    ->placeholder(__('Henüz hareket yok.'))
                    ->table([
                        TableColumn::make(__('Zaman')),
                        TableColumn::make(__('Adım')),
                        TableColumn::make(__('Ayrıntı')),
                        TableColumn::make(__('Bildirildi'))->alignment(Alignment::Center),
                        TableColumn::make(__('İşlemi Yapan')),
                    ])
                    ->schema([
                        TextEntry::make('happened_at')
                            ->label(__('Zaman'))
                            ->formatStateUsing(fn ($state): ?string => Display::dateTime($state)),
                        TextEntry::make('title')
                            ->label(__('Adım'))
                            ->state(fn (OrderEvent $record): string => self::eventTitle($record)),
                        TextEntry::make('note')
                            ->label(__('Ayrıntı'))
                            ->state(fn (OrderEvent $record): ?string => collect([$record->note, $record->location])->filter()->implode(' · ') ?: null)
                            ->placeholder(__('Yok')),
                        IconEntry::make('notify_customer')
                            ->label(__('Bildirildi'))
                            ->boolean()
                            ->alignCenter(),
                        TextEntry::make('user.full_name')
                            ->label(__('İşlemi Yapan'))
                            ->placeholder(__('Sistem')),
                    ]),
            ]);
    }

    private static function returns(): Section
    {
        return Section::make(__('İade Talepleri'))
            ->collapsible()
            ->visible(fn (Order $record): bool => $record->returns->isNotEmpty())
            ->schema([
                RepeatableEntry::make('returns')
                    ->hiddenLabel()
                    ->table([
                        TableColumn::make(__('İade No')),
                        TableColumn::make(__('Durum')),
                        TableColumn::make(__('Neden')),
                        TableColumn::make(__('Tarih')),
                    ])
                    ->schema([
                        TextEntry::make('number')
                            ->label(__('İade No'))
                            ->fontFamily(FontFamily::Mono)
                            ->url(fn (ReturnRequest $record): ?string => ReturnRequestResource::canView($record)
                                ? ReturnRequestResource::getUrl('view', ['record' => $record])
                                : null),
                        TextEntry::make('status')
                            ->label(__('Durum'))
                            ->badge(),
                        TextEntry::make('reason_label')
                            ->label(__('Neden')),
                        TextEntry::make('created_at')
                            ->label(__('Tarih'))
                            ->formatStateUsing(fn ($state): ?string => Display::dateTime($state)),
                    ]),
            ]);
    }

    /** "Kargoya Verildi", or the order status's name for a status step. */
    private static function eventTitle(OrderEvent $event): string
    {
        if (isset(OrderEvent::TITLES[$event->status])) {
            return __(OrderEvent::TITLES[$event->status]);
        }

        return OrderStatus::tryFrom($event->status)?->label() ?? $event->status;
    }

    /**
     * @param  array<string, mixed>  $address
     * @return array<int, string>
     */
    private static function addressLines(array $address): array
    {
        return array_values(array_filter([
            trim(($address['first_name'] ?? '').' '.($address['last_name'] ?? '')),
            ...($address['lines'] ?? []),
            $address['postal_code'] ?? null,
            $address['phone'] ?? null,
        ]));
    }

    /** @return array<int, string> */
    private static function billingLines(Order $order): array
    {
        $billing = $order->billing_address ?? [];
        $lines = self::addressLines($billing);

        if ($order->isDigitalOnly()) {
            /* Nothing is shipped: the invoice address is the only one, written out. */
            $lines = $lines ?: self::addressLines($order->shipping_address ?? []);
        } elseif ($lines === [] || $lines === self::addressLines($order->shipping_address ?? [])) {
            $lines = [__('Teslimat adresiyle aynı.')];
        }

        if (self::isCorporateInvoice($order)) {
            array_unshift($lines, (string) ($billing['company'] ?? ''));
            $lines[] = __('Vergi dairesi: :office, vergi no: :number', [
                'office' => $billing['tax_office'] ?? __('Yok'),
                'number' => $billing['tax_number'] ?? __('Yok'),
            ]);
            $lines[] = ($billing['e_invoice'] ?? false) ? __('e-Fatura mükellefi') : null;
        }

        return array_values(array_filter($lines));
    }

    private static function isCorporateInvoice(Order $order): bool
    {
        return ($order->billing_address['billing_type'] ?? null) === BillingType::Corporate->value;
    }

    /** @return array<int, string> */
    private static function parcelLines(Shipment $shipment): array
    {
        $lines = $shipment->parcel_items;

        if ($lines === []) {
            return [__('Siparişin tamamı')];
        }

        $items = $shipment->order->items->keyBy('id');

        return array_map(fn (array $line): string => __(':quantity × :name', [
            'quantity' => number_text((int) $line['quantity']),
            'name' => $items->get($line['order_item_id'])?->name ?? '#'.$line['order_item_id'],
        ]), $lines);
    }
}
