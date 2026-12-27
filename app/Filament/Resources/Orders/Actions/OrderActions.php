<?php

namespace App\Filament\Resources\Orders\Actions;

use App\Domain\Invoicing\InvoiceException;
use App\Domain\Invoicing\InvoiceManager;
use App\Domain\Orders\DeliveryPlan;
use App\Domain\Orders\OrderStatusTransitions;
use App\Domain\Orders\RefundDestination;
use App\Domain\Returns\OrderCancellation;
use App\Domain\Shipping\CarrierException;
use App\Domain\Shipping\CarrierManager;
use App\Domain\Shipping\ParcelLabel;
use App\Enums\PaymentMethod;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Support\RefundText;
use App\Filament\Resources\Shared\Display;
use App\Filament\Resources\Shared\RevealIdentity;
use App\Filament\Support\Fields;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Support\Localization\Locales;
use Carbon\CarbonImmutable;
use Closure;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Livewire;

/**
 * The order page's status actions (docs/40-blueprints/orders.md › Durum
 * geçişleri). Each one is shown only when the move is possible and the
 * role may make it, asks only what the move needs, and hands the work to
 * OrderStatusTransitions; a refused move comes back as an error notice with
 * the reason and changes nothing.
 */
final class OrderActions
{
    /** @return array<int, Action> */
    public static function primary(): array
    {
        return [self::markPaid(), self::process(), self::ship(), self::readyForPickup(), self::carrierReport(), self::deliver()];
    }

    /**
     * The documents the team prints for the order (admin.html › Baskı ve PDF
     * Şablonları): the gift documents only when the order has them.
     *
     * @return array<int, Action>
     */
    public static function prints(): array
    {
        return [
            Action::make('printPackingList')
                ->label(__('Paket Listesi'))
                ->icon(Heroicon::OutlinedPrinter)
                ->authorize(fn (): bool => OrderResource::allows('ship'))
                ->url(fn (Order $record): string => route('print.packing-list', ['orders' => $record->getKey()]), shouldOpenInNewTab: true),
            Action::make('printGiftNote')
                ->label(__('Hediye Notu Kartı'))
                ->icon(Heroicon::OutlinedPrinter)
                ->authorize(fn (): bool => OrderResource::allows('ship'))
                ->visible(fn (Order $record): bool => filled($record->gift_message))
                ->url(fn (Order $record): string => route('print.gift-note', $record), shouldOpenInNewTab: true),
            Action::make('printGiftReceipt')
                ->label(__('Hediye Fişi'))
                ->icon(Heroicon::OutlinedPrinter)
                ->authorize(fn (): bool => OrderResource::allows('ship'))
                ->visible(fn (Order $record): bool => $record->giftReceiptRecord()->exists())
                ->url(fn (Order $record): string => route('print.gift-receipt', $record), shouldOpenInNewTab: true),
        ];
    }

    /** @return array<int, Action> */
    public static function secondary(): array
    {
        return [...self::prints(), self::sendPaymentLink(), self::revealIdentity(), self::issueInvoiceWithProvider(), self::issueInvoice(), self::update(), self::refund(), self::cancelLines(), self::cancel()];
    }

    public static function markPaid(): Action
    {
        return self::make('markPaid', fn (OrderStatusTransitions $flow, Order $order): bool => $flow->canMarkPaid($order))
            ->label(__('Ödendi Olarak İşaretle'))
            ->icon(Heroicon::OutlinedBanknotes)
            ->color('success')
            ->modalHeading(__('Ödendi Olarak İşaretle'))
            ->modalDescription(fn (Order $record): string => __(':amount tutarındaki ödeme kaydedilir ve sipariş hazırlığa alınır.', [
                'amount' => Display::money($record->payable_amount),
            ]))
            ->modalSubmitActionLabel(__('Ödendi Olarak İşaretle'))
            ->schema([
                DateTimePicker::make('paid_at')
                    ->label(__('Ödeme Zamanı'))
                    ->seconds(false)
                    ->default(now())
                    ->maxDate(now()->endOfDay())
                    ->required(),
                TextInput::make('reference')
                    ->label(__('Dekont ya da Referans No'))
                    ->maxLength(80),
            ])
            ->action(fn (array $data, Order $record): bool => self::run($record, __('Ödeme kaydedildi.'), fn (OrderStatusTransitions $flow, User $by) => $flow->markPaid(
                $record,
                $by,
                filled($data['reference'] ?? null) ? trim($data['reference']) : null,
                Carbon::parse($data['paid_at']),
            )));
    }

    public static function process(): Action
    {
        return self::make('process', fn (OrderStatusTransitions $flow, Order $order): bool => $flow->canProcess($order))
            ->label(__('Hazırlanıyor'))
            ->icon(Heroicon::OutlinedWrenchScrewdriver)
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading(__('Hazırlığa Al'))
            ->modalDescription(__('Ödeme beklemede kalır; sipariş hazırlanmaya başlar.'))
            ->modalSubmitActionLabel(__('Hazırlığa Al'))
            ->action(fn (Order $record): bool => self::run($record, __('Sipariş hazırlığa alındı.'), fn (OrderStatusTransitions $flow, User $by) => $flow->process($record, $by)));
    }

    public static function ship(): Action
    {
        return self::make('ship', fn (OrderStatusTransitions $flow, Order $order): bool => $flow->canShip($order))
            ->label(__('Kargoya Ver'))
            ->icon(Heroicon::OutlinedTruck)
            ->color('primary')
            ->modalHeading(__('Kargoya Ver'))
            ->modalDescription(fn (Order $record): ?string => trim(self::requestWarning($record).' '.self::earlyWarning($record)) ?: null)
            ->modalSubmitActionLabel(__('Kargoya Ver'))
            ->modalWidth(Width::TwoExtraLarge)
            ->fillForm(function (Order $record): array {
                $carrier = $record->carrier ?? (string) array_key_first((array) config('shop.carriers'));
                [$from, $to] = DeliveryPlan::arrivalOf($record, $carrier);

                return [
                    'carrier' => $carrier,
                    'estimated_from' => $from->toDateString(),
                    'estimated_to' => $to->toDateString(),
                    'partial' => false,
                    'lines' => self::remainingLines($record)->mapWithKeys(fn (array $line): array => [$line['id'] => $line['remaining']])->all(),
                ];
            })
            ->schema(fn (Order $record): array => [
                Grid::make(2)->schema([
                    Select::make('carrier')
                        ->label(__('Kargo Firması'))
                        ->options(fn (): array => (array) config('shop.carriers'))
                        ->required(),
                    TextInput::make('tracking_number')
                        ->label(__('Takip No'))
                        ->required(fn (Get $get): bool => ! $get('create_label'))
                        ->disabled(fn (Get $get): bool => (bool) $get('create_label'))
                        ->dehydrated()
                        ->minLength(3)
                        ->maxLength(40)
                        ->regex('/^[A-Za-z0-9][A-Za-z0-9 -]*$/'),
                    DatePicker::make('estimated_from')
                        ->label(__('Tahmini Teslim (en erken)'))
                        ->native(false)
                        ->displayFormat('d.m.Y')
                        ->minDate(now()->startOfDay()),
                    DatePicker::make('estimated_to')
                        ->label(__('Tahmini Teslim (en geç)'))
                        ->native(false)
                        ->displayFormat('d.m.Y')
                        ->afterOrEqual('estimated_from'),
                ]),
                Toggle::make('create_label')
                    ->label(__('Kargo firmasında paket aç ve etiket oluştur.'))
                    ->helperText(__('Takip numarası firmadan alınır; etiketi sipariş sayfasından indirip yazdırırsınız.'))
                    ->visible(fn (Get $get): bool => filled($get('carrier')) && app(CarrierManager::class)->connected((string) $get('carrier')))
                    ->live(),
                Toggle::make('partial')
                    ->label(__('Kısmi Gönderim'))
                    ->helperText(__('Yalnız seçilen adetler bu pakete girer; kalanlar sonra gönderilir.'))
                    ->live(),
                Fieldset::make(__('Paketteki Ürünler'))
                    ->visible(fn (Get $get): bool => (bool) $get('partial'))
                    ->columns(1)
                    ->schema(self::remainingLines($record)->map(fn (array $line) => TextInput::make('lines.'.$line['id'])
                        ->label($line['label'])
                        ->helperText(__('Gönderilmeyi bekleyen: :count', ['count' => number_text($line['remaining'])]))
                        ->integer()
                        ->minValue(0)
                        ->maxValue($line['remaining'])
                        ->required())
                        ->all()),
            ])
            ->action(function (array $data, Order $record): bool {
                $lines = ($data['partial'] ?? false)
                    ? collect($data['lines'] ?? [])->map(fn ($quantity): int => (int) $quantity)->filter()->all()
                    : null;

                $parcel = null;
                $tracking = mb_strtoupper(trim((string) ($data['tracking_number'] ?? '')));

                if ($data['create_label'] ?? false) {
                    try {
                        $parcel = app(CarrierManager::class)->gateway($data['carrier'])->createParcel($record, $data['carrier'], $lines);
                    } catch (CarrierException $exception) {
                        Notification::make()->danger()->title($exception->getMessage())->send();

                        return false;
                    }

                    $tracking = $parcel->trackingNumber;
                }

                return self::run($record, __('Sipariş kargoya verildi.'), function (OrderStatusTransitions $flow, User $by) use ($record, $data, $lines, $tracking, $parcel): void {
                    $shipment = $flow->ship(
                        $record,
                        $data['carrier'],
                        $tracking,
                        $lines,
                        filled($data['estimated_from'] ?? null) ? Carbon::parse($data['estimated_from']) : null,
                        filled($data['estimated_to'] ?? null) ? Carbon::parse($data['estimated_to']) : null,
                        $by,
                    );

                    if ($parcel !== null) {
                        app(ParcelLabel::class)->store($shipment, $parcel->barcode);
                    }
                });
            });
    }

    /** The carrier's word on a parcel on its way: out for delivery, delayed, could not be delivered. */
    public static function carrierReport(): Action
    {
        return self::make('reportCarrier', fn (OrderStatusTransitions $flow, Order $order): bool => $flow->canReportCarrier($order))
            ->label(__('Kargo Bildirimi'))
            ->icon(Heroicon::OutlinedBellAlert)
            ->color('gray')
            ->modalHeading(__('Kargo Bildirimi'))
            ->modalDescription(__('Kargo firmasının bildirdiği durumu yazın; müşteriye e-posta gider.'))
            ->modalSubmitActionLabel(__('Bildir'))
            ->modalWidth(Width::TwoExtraLarge)
            ->fillForm(fn (): array => ['kind' => 'out_for_delivery', 'window_from' => '13:00', 'window_to' => '17:00'])
            ->schema([
                Select::make('kind')
                    ->label(__('Durum'))
                    ->options([
                        'out_for_delivery' => __('Dağıtıma Çıktı'),
                        'delayed' => __('Gecikme'),
                        'failed' => __('Teslim Edilemedi'),
                    ])
                    ->required()
                    ->live(),
                Grid::make(2)
                    ->visible(fn (Get $get): bool => $get('kind') === 'out_for_delivery')
                    ->schema([
                        TimePicker::make('window_from')->label(__('Dağıtım Başlangıcı'))->seconds(false)->required(),
                        TimePicker::make('window_to')->label(__('Dağıtım Bitişi'))->seconds(false)->required()->after('window_from'),
                    ]),
                Grid::make(2)
                    ->visible(fn (Get $get): bool => $get('kind') === 'delayed')
                    ->schema([
                        DatePicker::make('expected_at')->label(__('Yeni Tahmini Teslim (en erken)'))->native(false)->displayFormat('d.m.Y')->minDate(now()->startOfDay())->required(),
                        DatePicker::make('expected_until')->label(__('Yeni Tahmini Teslim (en geç)'))->native(false)->displayFormat('d.m.Y')->afterOrEqual('expected_at'),
                    ]),
                Grid::make(2)
                    ->visible(fn (Get $get): bool => $get('kind') === 'failed')
                    ->schema([
                        TextInput::make('branch')->label(__('Şube'))->maxLength(80)->required(),
                        TextInput::make('branch_address')->label(__('Şube Adresi'))->maxLength(200),
                        DatePicker::make('pickup_by')->label(__('Son Teslim Alma Günü'))->native(false)->displayFormat('d.m.Y')->minDate(now()->startOfDay()),
                    ]),
            ])
            ->action(function (array $data, Order $record): bool {
                $time = fn (?string $value): ?Carbon => filled($value) ? Carbon::today()->setTimeFromTimeString($value) : null;
                $date = fn (?string $value): ?Carbon => filled($value) ? Carbon::parse($value) : null;

                $details = match ($data['kind']) {
                    'out_for_delivery' => ['window_from' => $time($data['window_from'] ?? null), 'window_to' => $time($data['window_to'] ?? null)],
                    'delayed' => ['expected_at' => $date($data['expected_at'] ?? null), 'expected_until' => $date($data['expected_until'] ?? null)],
                    default => ['branch' => trim((string) $data['branch']), 'branch_address' => filled($data['branch_address'] ?? null) ? trim((string) $data['branch_address']) : null, 'pickup_by' => $date($data['pickup_by'] ?? null)],
                };

                return self::run($record, __('Kargo bildirimi kaydedildi.'), fn (OrderStatusTransitions $flow, User $by) => $flow->reportCarrier($record, $data['kind'], $details, $by));
            });
    }

    public static function readyForPickup(): Action
    {
        return self::make('readyForPickup', fn (OrderStatusTransitions $flow, Order $order): bool => $flow->canMarkReadyForPickup($order))
            ->label(__('Mağazada Hazır'))
            ->icon(Heroicon::OutlinedBuildingStorefront)
            ->color('primary')
            ->requiresConfirmation()
            ->modalHeading(__('Mağazada Hazır'))
            ->modalDescription(fn (Order $record): string => trim(self::requestWarning($record).' '.__(':shop için teslim kodu üretilir ve müşteriye e-posta gider.', ['shop' => $record->pickupShop()['name'] ?? __('Mağaza')])))
            ->modalSubmitActionLabel(__('Hazır Olarak İşaretle'))
            ->action(fn (Order $record): bool => self::run($record, __('Müşteriye haber verildi.'), fn (OrderStatusTransitions $flow, User $by) => $flow->readyForPickup($record, $by)));
    }

    public static function deliver(): Action
    {
        return self::make('deliver', fn (OrderStatusTransitions $flow, Order $order): bool => $flow->canDeliver($order))
            ->label(__('Teslim Edildi'))
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('success')
            ->modalHeading(__('Teslim Edildi Olarak İşaretle'))
            ->modalDescription(fn (Order $record): ?string => match (true) {
                $record->isStorePickup() => __('Müşterinin gösterdiği kod :code olmalı.', ['code' => $record->tracking_number]),
                $record->payment_method === PaymentMethod::CashOnDelivery => __('Kapıda ödeme tahsil edilmiş sayılır.'),
                default => null,
            })
            ->modalSubmitActionLabel(__('Teslim Edildi'))
            ->schema([
                DateTimePicker::make('delivered_at')
                    ->label(__('Teslim Zamanı'))
                    ->seconds(false)
                    ->default(now())
                    ->maxDate(now()->endOfDay())
                    ->required(),
            ])
            ->action(fn (array $data, Order $record): bool => self::run($record, __('Sipariş teslim edildi olarak işaretlendi.'), fn (OrderStatusTransitions $flow, User $by) => $flow->deliver(
                $record,
                Carbon::parse($data['delivered_at']),
                $by,
            )));
    }

    public static function cancel(): Action
    {
        return self::make('cancel', fn (OrderStatusTransitions $flow, Order $order): bool => $flow->canCancel($order))
            ->label(__('İptal Et'))
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->modalHeading(__('Siparişi İptal Et'))
            ->modalDescription(fn (Order $record): string => RefundText::ofCancel($record).' '.__('Sipariş kapanır, kupon kullanımı geri alınır. Bu işlem geri alınamaz.'))
            ->modalSubmitActionLabel(__('İptal Et'))
            ->fillForm(fn (Order $record): array => [
                'reason' => $record->cancellationRequest() !== null ? 'customer' : 'store',
                'note' => self::requestReason($record),
                'restock' => true,
            ])
            ->schema(fn (Order $record): array => [
                Select::make('reason')
                    ->label(__('İptal Nedeni'))
                    ->options(collect(OrderStatusTransitions::CANCEL_REASONS)->map(fn (string $label): string => __($label))->all())
                    ->required(),
                Textarea::make('note')
                    ->label(__('Açıklama'))
                    ->helperText(self::noteHelp($record))
                    ->required()
                    ->maxLength(255)
                    ->rows(3),
                Toggle::make('restock')
                    ->label(__('Ürünleri stoka geri ekle.')),
            ])
            ->action(fn (array $data, Order $record): bool => self::run($record, __('Sipariş iptal edildi.'), fn (OrderStatusTransitions $flow, User $by) => $flow->cancel(
                $record,
                $data['reason'],
                trim($data['note']),
                $by,
                (bool) ($data['restock'] ?? true),
            )));
    }

    /**
     * Some units leave the order and the rest goes on; the form opens with
     * what the customer asked for and says what goes back as the units
     * change.
     */
    public static function cancelLines(): Action
    {
        return self::make('cancel', fn (OrderStatusTransitions $flow, Order $order): bool => $flow->canCancelLines($order), 'cancelLines')
            ->label(__('Siparişten Ürün Çıkar'))
            ->icon(Heroicon::OutlinedMinusCircle)
            ->color('danger')
            ->modalHeading(__('Siparişten Ürün Çıkar'))
            ->modalDescription(__('Seçtiğiniz adetler siparişten çıkar, kalanlar yoluna devam eder. Müşteriye e-posta gider; bu işlem geri alınamaz.'))
            ->modalSubmitActionLabel(__('Ürünleri Çıkar'))
            ->modalWidth(Width::TwoExtraLarge)
            ->fillForm(fn (Order $record): array => [
                'lines' => self::openLines($record)->mapWithKeys(fn (array $line): array => [
                    $line['id'] => min($line['open'], (int) ($record->cancellationRequest()?->request['units'][$line['id']] ?? 0)),
                ])->all(),
                'note' => self::requestReason($record),
                'restock' => true,
            ])
            ->schema(fn (Order $record): array => [
                Fieldset::make(__('Çıkarılacak Adetler'))
                    ->columns(1)
                    ->schema(self::openLines($record)->map(fn (array $line): TextInput => TextInput::make('lines.'.$line['id'])
                        ->label($line['label'])
                        ->helperText(__('En çok :count adet çıkarılabilir.', ['count' => number_text($line['open'])]))
                        ->integer()
                        ->minValue(0)
                        ->maxValue($line['open'])
                        ->required()
                        ->live(onBlur: true))
                        ->all()),
                TextEntry::make('outcome')
                    ->label(__('Sonuç'))
                    ->state(fn (Get $get): string => self::outcome($record, (array) $get('lines'))),
                Textarea::make('note')
                    ->label(__('Açıklama'))
                    ->helperText(self::noteHelp($record))
                    ->required()
                    ->maxLength(255)
                    ->rows(2),
                Toggle::make('restock')
                    ->label(__('Ürünleri stoka geri ekle.')),
            ])
            ->action(fn (array $data, Order $record): bool => self::run($record, __('Ürünler siparişten çıkarıldı.'), fn (OrderStatusTransitions $flow, User $by) => $flow->cancelLines(
                $record,
                array_map('intval', $data['lines']),
                trim($data['note']),
                $by,
                (bool) ($data['restock'] ?? true),
            )));
    }

    public static function sendPaymentLink(): Action
    {
        return self::make('sendPaymentLink', fn (OrderStatusTransitions $flow, Order $order): bool => $flow->canSendPaymentLink($order))
            ->label(__('Ödeme Bağlantısı Gönder'))
            ->icon(Heroicon::OutlinedLink)
            ->modalHeading(__('Ödeme Bağlantısı Gönder'))
            ->modalDescription(fn (Order $record): string => __(':email adresine :amount tutarı için kişiye özel ödeme bağlantısı gönderilir.', [
                'email' => $record->email,
                'amount' => Display::money($record->payable_amount),
            ]))
            ->modalSubmitActionLabel(__('Gönder'))
            ->schema([
                Select::make('valid_days')
                    ->label(__('Geçerlilik'))
                    ->options([
                        1 => __('Bugün ve Yarın'),
                        2 => trans_choice(':count gün', 2),
                        3 => trans_choice(':count gün', 3),
                        7 => trans_choice(':count gün', 7),
                    ])
                    ->default(2)
                    ->required(),
            ])
            ->action(fn (array $data, Order $record): bool => self::run($record, __('Ödeme bağlantısı gönderildi.'), fn (OrderStatusTransitions $flow, User $by) => $flow->sendPaymentLink(
                $record,
                (int) $data['valid_days'],
                $by,
            )));
    }

    /** The T.C. kimlik no. the customer wrote for the invoice, for whoever issues it. */
    public static function revealIdentity(): Action
    {
        return RevealIdentity::action(OrderResource::class, __('Numara yalnız faturayı kesmek için kullanılır; her görüntüleme notlara yazılır.'))
            ->visible(fn (Order $record): bool => filled($record->national_id));
    }

    /** The integrator issues the e-Arşiv invoice itself; the number and the link come back and are recorded. */
    public static function issueInvoiceWithProvider(): Action
    {
        return self::make('issueInvoice', fn (OrderStatusTransitions $flow, Order $order): bool => $flow->canIssueInvoice($order) && app(InvoiceManager::class)->connected(), 'issueInvoiceWithProvider')
            ->label(__('Fatura Kes'))
            ->icon(Heroicon::OutlinedDocumentCheck)
            ->requiresConfirmation()
            ->modalHeading(__('e-Arşiv Faturası Kes'))
            ->modalDescription(__('Fatura entegratörde kesilir; numarası kaydedilir ve müşteriye faturanın hazır olduğu e-postası gider.'))
            ->modalSubmitActionLabel(__('Faturayı Kes'))
            ->action(function (Order $record): bool {
                try {
                    $invoice = app(InvoiceManager::class)->provider()->issue($record);
                } catch (InvoiceException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();

                    return false;
                }

                return self::run($record, __('Fatura kesildi.'), fn (OrderStatusTransitions $flow, User $by) => $flow->issueInvoice($record, $invoice->number, $invoice->url, $invoice->issuedAt, $by));
            });
    }

    public static function issueInvoice(): Action
    {
        return self::make('issueInvoice', fn (OrderStatusTransitions $flow, Order $order): bool => $flow->canIssueInvoice($order))
            ->label(__('Fatura Kesildi'))
            ->icon(Heroicon::OutlinedDocumentText)
            ->modalHeading(__('e-Arşiv Faturası'))
            ->modalDescription(__('Fatura numarası kaydedilir; müşteriye faturanın hazır olduğu e-postası gider.'))
            ->modalSubmitActionLabel(__('Kaydet ve Bildir'))
            ->schema([
                TextInput::make('invoice_number')
                    ->label(__('Fatura No'))
                    ->required()
                    ->minLength(3)
                    ->maxLength(40)
                    ->regex('/^[A-Za-z0-9-]+$/'),
                TextInput::make('invoice_url')
                    ->label(__('Fatura Bağlantısı'))
                    ->helperText(__('Entegratörün indirme adresi; boş bırakılırsa müşteri faturayı hesabından indirir.'))
                    ->url()
                    ->startsWith(['https://'])
                    ->maxLength(500),
                DateTimePicker::make('issued_at')
                    ->label(__('Fatura Tarihi'))
                    ->seconds(false)
                    ->default(now())
                    ->maxDate(now()->endOfDay())
                    ->required(),
            ])
            ->action(fn (array $data, Order $record): bool => self::run($record, __('Fatura kaydedildi.'), fn (OrderStatusTransitions $flow, User $by) => $flow->issueInvoice(
                $record,
                $data['invoice_number'],
                $data['invoice_url'] ?? null,
                Carbon::parse($data['issued_at']),
                $by,
            )));
    }

    public static function update(): Action
    {
        return self::make('updateOrder', fn (OrderStatusTransitions $flow, Order $order): bool => $flow->canUpdate($order))
            ->label(__('Güncelle'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->modalHeading(__('Siparişi Güncelle'))
            ->modalDescription(__('Yalnız değişen bilgiler kaydedilir; müşteriye değişikliği anlatan e-posta gider.'))
            ->modalSubmitActionLabel(__('Kaydet ve Bildir'))
            ->modalWidth(Width::ThreeExtraLarge)
            ->fillForm(fn (Order $record): array => [
                'email' => $record->email,
                'phone' => $record->phone,
                'shipping_address' => array_intersect_key($record->shipping_address ?? [], array_flip([
                    'first_name', 'last_name', 'phone', 'line', 'postal_code', 'delivery_note',
                ])),
                'carrier' => $record->carrier,
                'tracking_number' => $record->tracking_number,
                'estimated_delivery_from' => $record->estimated_delivery_from?->toDateString(),
                'estimated_delivery_to' => $record->estimated_delivery_to?->toDateString(),
                'delivery_note' => $record->delivery_note,
            ])
            ->schema([
                Section::make(__('İletişim'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('email')
                            ->label(__('E-posta'))
                            ->email()
                            ->required()
                            ->maxLength(255),
                        TextInput::make('phone')
                            ->label(__('Telefon'))
                            ->tel()
                            ->regex('/^\+?[0-9 ()-]{10,20}$/')
                            ->maxLength(20),
                    ]),
                Section::make(__('Teslimat Adresi'))
                    ->description(fn (Order $record): string => implode(' · ', $record->shipping_address['lines'] ?? []))
                    ->columns(2)
                    ->schema([
                        TextInput::make('shipping_address.first_name')
                            ->label(__('Ad'))
                            ->required()
                            ->maxLength(60),
                        TextInput::make('shipping_address.last_name')
                            ->label(__('Soyad'))
                            ->required()
                            ->maxLength(60),
                        TextInput::make('shipping_address.phone')
                            ->label(__('Alıcı Telefonu'))
                            ->tel()
                            ->regex('/^\+?[0-9 ()-]{10,20}$/')
                            ->maxLength(20),
                        TextInput::make('shipping_address.postal_code')
                            ->label(__('Posta Kodu'))
                            ->regex('/^\d{5}$/'),
                        Textarea::make('shipping_address.line')
                            ->label(__('Adres'))
                            ->helperText(__('Mahalle, ilçe ve il değişmez; değişecekse sipariş iptal edilip yeniden verilir.'))
                            ->required()
                            ->maxLength(255)
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
                Section::make(__('Kargo'))
                    ->columns(2)
                    ->schema([
                        Select::make('carrier')
                            ->label(__('Kargo Firması'))
                            ->options(fn (): array => (array) config('shop.carriers')),
                        TextInput::make('tracking_number')
                            ->label(__('Takip No'))
                            ->minLength(3)
                            ->maxLength(40)
                            ->regex('/^[A-Za-z0-9][A-Za-z0-9 -]*$/'),
                        DatePicker::make('estimated_delivery_from')
                            ->label(__('Tahmini Teslim (en erken)'))
                            ->native(false)
                            ->displayFormat('d.m.Y'),
                        DatePicker::make('estimated_delivery_to')
                            ->label(__('Tahmini Teslim (en geç)'))
                            ->native(false)
                            ->displayFormat('d.m.Y')
                            ->afterOrEqual('estimated_delivery_from'),
                        Textarea::make('delivery_note')
                            ->label(__('Teslimat Notu'))
                            ->maxLength(255)
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
            ])
            ->action(function (array $data, Order $record): bool {
                $data['email'] = mb_strtolower(trim($data['email']));
                $data['tracking_number'] = filled($data['tracking_number'] ?? null) ? mb_strtoupper(trim($data['tracking_number'])) : null;

                foreach (['estimated_delivery_from', 'estimated_delivery_to'] as $key) {
                    $data[$key] = filled($data[$key] ?? null) ? Carbon::parse($data[$key])->startOfDay() : null;
                }

                return self::run($record, __('Sipariş güncellendi.'), fn (OrderStatusTransitions $flow, User $by) => $flow->update($record, $data, $by));
            });
    }

    public static function refund(): Action
    {
        return self::make('refund', fn (OrderStatusTransitions $flow, Order $order): bool => $flow->canRefund($order))
            ->label(__('Para İadesi'))
            ->icon(Heroicon::OutlinedReceiptRefund)
            ->color('warning')
            ->modalHeading(__('Para İadesi'))
            ->modalDescription(fn (Order $record): string => __('Tutarın tamamını girerseniz:').' '.RefundText::sentence(RefundDestination::ofAmount($record, app(OrderStatusTransitions::class)->returnableAmount($record))))
            ->modalSubmitActionLabel(__('İade Et'))
            ->schema(fn (Order $record): array => [
                TextInput::make('amount')
                    ->label(__('Tutar (TL)'))
                    ->numeric()
                    ->inputMode('decimal')
                    ->step(0.01)
                    ->minValue(0.01)
                    ->maxValue(Display::toLira(app(OrderStatusTransitions::class)->returnableAmount($record)))
                    ->default(Display::toLira(app(OrderStatusTransitions::class)->returnableAmount($record)))
                    ->required(),
                Textarea::make('reason')
                    ->label(__('Gerekçe'))
                    ->helperText(self::noteHelp($record))
                    ->required()
                    ->maxLength(255)
                    ->rows(3),
            ])
            ->action(fn (array $data, Order $record): bool => self::run($record, __('Para iadesi yapıldı.'), fn (OrderStatusTransitions $flow, User $by) => $flow->refund(
                $record,
                (int) Display::toKurus($data['amount']),
                trim($data['reason']),
                $by,
            )));
    }

    /**
     * An action that shows only when the role has the ability and the order
     * can make the move; the same checks guard the server call.
     *
     * @param  Closure(OrderStatusTransitions, Order): bool  $possible
     */
    private static function make(string $ability, Closure $possible, ?string $name = null): Action
    {
        return Action::make($name ?? $ability)
            ->authorize(fn (): bool => OrderResource::allows($ability))
            ->visible(fn (Order $record): bool => $possible(app(OrderStatusTransitions::class), $record));
    }

    /**
     * Runs the move, tells the result and refreshes the page's record; a
     * refused move is told with its reason.
     *
     * @param  Closure(OrderStatusTransitions, User): mixed  $move
     */
    private static function run(Order $record, string $success, Closure $move): bool
    {
        /** @var User $user */
        $user = auth()->user();

        try {
            $move(app(OrderStatusTransitions::class), $user);
        } catch (DomainException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            return false;
        }

        $record->refresh();
        Livewire::current()?->dispatch('admin-notes-updated');
        Notification::make()->success()->title($success)->send();

        return true;
    }

    /** What taking these units out gives back, for the form; a whole order is cancelled with “İptal Et”. */
    private static function outcome(Order $order, array $lines): string
    {
        $open = self::openLines($order)->pluck('open', 'id');
        $units = array_filter(array_map('intval', $lines), fn (int $count): bool => $count > 0);

        return match (true) {
            $units === [] => __('Çıkarılacak adetleri yazın.'),
            collect($units)->contains(fn (int $count, int $id): bool => $count > ($open[$id] ?? 0)) => __('Seçilen adet, siparişten çıkarılabilecek adedi aşıyor.'),
            default => RefundText::ofCancel($order, $units),
        };
    }

    /** What the team should know before a parcel leaves an order the customer wants cancelled. */
    private static function requestWarning(Order $order): ?string
    {
        $request = $order->cancellationRequest();

        return $request !== null
            ? __('Müşteri iptal istedi (:request). Kargoya verirseniz talep kapanır, para iadesi yapılmaz.', ['request' => $request->note])
            : null;
    }

    /** The customer chose a later day for the delivery and the parcel would leave too soon. */
    private static function earlyWarning(Order $order): ?string
    {
        $dispatch = $order->waitsForChosenDay() ? DeliveryPlan::dispatchOf($order) : null;

        return $dispatch?->isFuture()
            ? __('Müşteri teslim günü olarak :date seçti; kargo günü :dispatch. Şimdi gönderirseniz paket erken ulaşabilir.', [
                'date' => date_text(CarbonImmutable::parse($order->getAttribute('delivery_date')), 'day'),
                'dispatch' => date_text($dispatch, 'day'),
            ])
            : null;
    }

    /** The customer's own reason in their language, to open the answer with; null without a request. */
    private static function requestReason(Order $order): ?string
    {
        $request = $order->cancellationRequest();

        if ($request === null) {
            return null;
        }

        $reason = OrderCancellation::REASONS[$request->request['reason'] ?? ''] ?? OrderStatusTransitions::CANCEL_REASONS['customer'];

        return __($reason, [], $order->locale ?: Locales::DEFAULT);
    }

    /** The team's words reach the customer as they are, so they are written in the customer's language. */
    private static function noteHelp(Order $order): string
    {
        $text = __('Müşteriye giden e-postada yer alır.');
        $locale = $order->locale ?: Locales::DEFAULT;

        return $locale === Locales::DEFAULT
            ? $text
            : $text.' '.__('Müşterinin dili :language; açıklamayı bu dilde yazın.', ['language' => Fields::localeLabel($locale)]);
    }

    /**
     * The lines something can still be taken out of.
     *
     * @return Collection<int, array{id: int, label: string, open: int}>
     */
    private static function openLines(Order $order): Collection
    {
        $open = app(OrderStatusTransitions::class)->cancellableQuantities($order);

        return $order->items
            ->filter(fn (OrderItem $item): bool => isset($open[(int) $item->getKey()]))
            ->map(fn (OrderItem $item): array => ['id' => (int) $item->getKey(), 'label' => self::lineLabel($item), 'open' => $open[(int) $item->getKey()]])
            ->values();
    }

    private static function lineLabel(OrderItem $item): string
    {
        return $item->name.($item->variant_name ? ' · '.$item->variant_name : '');
    }

    /**
     * The lines still to ship, for the partial shipment form.
     *
     * @return Collection<int, array{id: int, label: string, remaining: int}>
     */
    private static function remainingLines(Order $order): Collection
    {
        $remaining = app(OrderStatusTransitions::class)->unshippedQuantities($order);

        return $order->items
            ->filter(fn (OrderItem $item): bool => ($remaining[$item->getKey()] ?? 0) > 0)
            ->map(fn (OrderItem $item): array => [
                'id' => $item->getKey(),
                'label' => self::lineLabel($item),
                'remaining' => $remaining[$item->getKey()],
            ])
            ->values();
    }
}
