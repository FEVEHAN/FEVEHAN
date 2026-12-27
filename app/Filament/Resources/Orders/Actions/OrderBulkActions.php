<?php

namespace App\Filament\Resources\Orders\Actions;

use App\Domain\Orders\BulkOrderRunner;
use App\Domain\Orders\OrderStatusTransitions;
use App\Domain\Shipping\CarrierManager;
use App\Filament\Resources\Orders\OrderResource;
use App\Http\Controllers\Admin\PrintDocumentController;
use App\Jobs\RunBulkOrders;
use App\Models\Order;
use App\Models\User;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Component;

/**
 * The order list's bulk actions (admin.html › Toplu İşlemler). A move that
 * cannot be undone says its count in the heading ("3 siparişi iptal et") and
 * lists the orders; a long one goes to the queue and the panel tells the
 * result when it ends ("245 sipariş güncellendi, 3 sipariş atlandı").
 */
final class OrderBulkActions
{
    /** @return array<int, BulkAction> */
    public static function all(): array
    {
        return [self::ship(), self::printPackingList(), self::cancel()];
    }

    public static function ship(): BulkAction
    {
        return BulkAction::make('bulkShip')
            ->label(__('Kargoya Verildi Olarak İşaretle'))
            ->icon(Heroicon::OutlinedTruck)
            ->authorize(fn (): bool => OrderResource::allows('ship'))
            ->modalHeading(fn (Collection $records): string => trans_choice(':count siparişi kargoya ver', $records->count()))
            ->modalDescription(fn (Collection $records): string => self::listing($records, __('Her sipariş kendi sayfasındaki gibi kargoya verilir; müşteriye e-posta gider. Gönderilemeyenler atlanır ve nedeni yazılır.')))
            ->modalSubmitActionLabel(__('Kargoya Ver'))
            ->modalWidth(Width::TwoExtraLarge)
            ->fillForm(fn (): array => ['carrier' => array_key_first((array) config('shop.carriers'))])
            ->schema([
                Select::make('carrier')
                    ->label(__('Kargo Firması'))
                    ->options(fn (): array => (array) config('shop.carriers'))
                    ->required()
                    ->live(),
                Toggle::make('create_label')
                    ->label(__('Kargo firmasında paketleri aç ve etiketleri oluştur.'))
                    ->helperText(__('Takip numaraları firmadan alınır; etiketleri sipariş sayfalarından yazdırırsınız.'))
                    ->visible(fn ($get): bool => filled($get('carrier')) && app(CarrierManager::class)->connected((string) $get('carrier'))),
                Textarea::make('tracking')
                    ->label(__('Takip Numaraları'))
                    ->helperText(__('Her satıra bir sipariş: sipariş numarası, boşluk, takip numarası. Örnek: ORD-2026-000318 YK123456789'))
                    ->rows(6),
            ])
            ->action(function (Collection $records, array $data, Component $livewire): void {
                self::dispatch('ship', $records, $data);
            })
            ->deselectRecordsAfterCompletion();
    }

    public static function printPackingList(): BulkAction
    {
        return BulkAction::make('printPackingList')
            ->label(__('Paket Listesi Yazdır'))
            ->icon(Heroicon::OutlinedPrinter)
            ->authorize(fn (): bool => OrderResource::allows('ship'))
            ->action(function (Collection $records, Component $livewire): void {
                $url = route('print.packing-list', ['orders' => $records->take(PrintDocumentController::LIMIT)->pluck('id')->implode(',')]);

                $livewire->js('window.open('.json_encode($url).', "_blank")');
            })
            ->deselectRecordsAfterCompletion();
    }

    public static function cancel(): BulkAction
    {
        return BulkAction::make('bulkCancel')
            ->label(__('İptal Et'))
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->authorize(fn (): bool => OrderResource::allows('cancel'))
            ->modalHeading(fn (Collection $records): string => trans_choice(':count siparişi iptal et', $records->count()))
            ->modalDescription(fn (Collection $records): string => self::listing($records, __('Karttan alınan tutar karta iade edilir; havaleleri sipariş sayfalarındaki “Para İadeleri” bölümünden siz yaparsınız. Bu işlem geri alınamaz.')))
            ->modalSubmitActionLabel(fn (Collection $records): string => trans_choice(':count siparişi iptal et', $records->count()))
            ->modalWidth(Width::TwoExtraLarge)
            ->schema([
                Select::make('reason')
                    ->label(__('İptal Nedeni'))
                    ->options(collect(OrderStatusTransitions::CANCEL_REASONS)->map(fn (string $label): string => __($label))->all())
                    ->default('store')
                    ->required(),
                Textarea::make('note')
                    ->label(__('Açıklama'))
                    ->helperText(__('Müşterilere giden e-postada yer alır.'))
                    ->required()
                    ->maxLength(255)
                    ->rows(3),
                Toggle::make('restock')
                    ->label(__('Ürünleri stoka geri ekle.'))
                    ->default(true),
            ])
            ->action(function (Collection $records, array $data): void {
                self::dispatch('cancel', $records, [...$data, 'note' => trim((string) $data['note'])]);
            })
            ->deselectRecordsAfterCompletion();
    }

    /**
     * Runs now when it is short, in the queue when it is long; either way the
     * panel tells the result.
     *
     * @param  'ship'|'cancel'  $operation
     * @param  Collection<int, Order>  $records
     * @param  array<string, mixed>  $data
     */
    private static function dispatch(string $operation, Collection $records, array $data): void
    {
        /** @var User $user */
        $user = auth()->user();
        $ids = $records->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();

        if (count($ids) > BulkOrderRunner::QUEUE_ABOVE) {
            RunBulkOrders::dispatch($operation, $ids, $data, $user->getKey());

            Notification::make()
                ->info()
                ->title(__(':count Sipariş Sıraya Alındı', ['count' => count($ids)]))
                ->body(__('İşlem bitince panel bildirimi gelir.'))
                ->send();

            return;
        }

        $runner = app(BulkOrderRunner::class);
        $result = $operation === 'ship'
            ? $runner->ship($ids, $data, $user)
            : $runner->cancel($ids, (string) $data['reason'], (string) $data['note'], (bool) ($data['restock'] ?? true), $user);

        RunBulkOrders::notification($result)->send();
    }

    /** The count and the orders, for a confirmation that cannot be undone: numbers, never names. */
    private static function listing(Collection $records, string $text): string
    {
        $numbers = $records->take(10)->pluck('number')->implode(', ');
        $more = $records->count() > 10 ? ' '.__('… ve :count sipariş daha.', ['count' => $records->count() - 10]) : '';

        return $text.' '.__('Siparişler: :numbers', ['numbers' => $numbers]).$more;
    }
}
