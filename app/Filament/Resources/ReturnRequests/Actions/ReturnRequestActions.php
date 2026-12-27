<?php

namespace App\Filament\Resources\ReturnRequests\Actions;

use App\Domain\Orders\OrderStatusTransitions;
use App\Domain\Orders\RefundDestination;
use App\Filament\Resources\Orders\Support\RefundText;
use App\Filament\Resources\ReturnRequests\ReturnRequestResource;
use App\Filament\Resources\ReturnRequests\Support\ReturnPhotos;
use App\Filament\Resources\Shared\Display;
use App\Models\ReturnRequest;
use App\Models\User;
use Closure;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The return page's moves (docs/40-blueprints/return-requests.md › Durum
 * geçişleri): shown only when possible and allowed; the work is done by
 * OrderStatusTransitions.
 */
final class ReturnRequestActions
{
    /** @return array<int, Action> */
    public static function primary(): array
    {
        return [self::approve(), self::markArrived(), self::refund(), self::shipExchange()];
    }

    /** @return array<int, Action> */
    public static function secondary(): array
    {
        return [self::renewCode(), self::downloadPhoto(), self::reject(), self::cancel()];
    }

    public static function approve(): Action
    {
        return self::make('approve', fn (OrderStatusTransitions $flow, ReturnRequest $return): bool => $flow->canApproveReturn($return))
            ->label(__('Onayla'))
            ->icon(Heroicon::OutlinedCheck)
            ->color('success')
            ->modalHeading(__('İadeyi Onayla'))
            ->modalDescription(__('Müşteriye iade kodu e-postayla gider; kod yeniden tam süre geçerli olur.'))
            ->modalSubmitActionLabel(__('Onayla'))
            ->fillForm(fn (ReturnRequest $record): array => [
                'carrier' => $record->carrier ?? array_key_first((array) config('shop.carriers')),
            ])
            ->schema(fn (ReturnRequest $record): array => [
                Select::make('carrier')
                    ->label(__('Kargo Firması'))
                    ->options(fn (): array => (array) config('shop.carriers'))
                    ->required(),
                TextInput::make('code')
                    ->label(__('Yeni İade Kodu'))
                    ->helperText($record->return_code !== null
                        ? __('Boş bırakılırsa mevcut kod (:code) kalır.', ['code' => $record->return_code])
                        : __('Boş bırakılırsa kod otomatik verilir.'))
                    ->maxLength(40)
                    ->regex('/^[A-Za-z0-9][A-Za-z0-9 -]*$/'),
            ])
            ->action(fn (array $data, ReturnRequest $record): bool => self::run($record, __('İade onaylandı.'), fn (OrderStatusTransitions $flow, User $by) => $flow->approveReturn(
                $record,
                $data['carrier'],
                filled($data['code'] ?? null) ? $data['code'] : null,
                $by,
            )));
    }

    public static function markArrived(): Action
    {
        return self::make('markArrived', fn (OrderStatusTransitions $flow, ReturnRequest $return): bool => $flow->canMarkReturnArrived($return))
            ->label(__('Bize Ulaştı'))
            ->icon(Heroicon::OutlinedInboxArrowDown)
            ->color('primary')
            ->requiresConfirmation()
            ->modalHeading(__('İade Paketi Ulaştı'))
            ->modalDescription(__('Kontrol en geç 2 iş gününde biter; müşteriye paketin ulaştığı e-postası gider.'))
            ->modalSubmitActionLabel(__('Ulaştı Olarak İşaretle'))
            ->action(fn (ReturnRequest $record): bool => self::run($record, __('İade paketi ulaştı olarak işaretlendi.'), fn (OrderStatusTransitions $flow, User $by) => $flow->markReturnArrived($record, $by)));
    }

    public static function refund(): Action
    {
        return self::make('refund', fn (OrderStatusTransitions $flow, ReturnRequest $return): bool => $flow->canRefundReturn($return))
            ->label(__('Para İadesi Yap'))
            ->icon(Heroicon::OutlinedReceiptRefund)
            ->color('success')
            ->modalHeading(__('Para İadesi Yap'))
            ->modalDescription(fn (ReturnRequest $record): string => RefundText::sentence(RefundDestination::ofReturn($record, app(OrderStatusTransitions::class)->suggestedRefund($record))))
            ->modalSubmitActionLabel(__('İade Et'))
            ->fillForm(fn (ReturnRequest $record): array => [
                'amount' => Display::toLira(app(OrderStatusTransitions::class)->suggestedRefund($record)),
                'restock' => true,
            ])
            ->schema(fn (ReturnRequest $record): array => [
                TextInput::make('amount')
                    ->label(__('Tutar (TL)'))
                    ->helperText(__('Siparişte iade edilebilir tutar: :amount.', ['amount' => Display::money(app(OrderStatusTransitions::class)->returnableAmount($record->order))]))
                    ->numeric()
                    ->inputMode('decimal')
                    ->step(0.01)
                    ->minValue(app(OrderStatusTransitions::class)->returnableAmount($record->order) > 0 ? 0.01 : 0)
                    ->maxValue(Display::toLira(app(OrderStatusTransitions::class)->returnableAmount($record->order)))
                    ->required(),
                Toggle::make('restock')
                    ->label(__('Ürünleri stoka geri ekle.'))
                    ->helperText(__('Kontrolde satılabilir bulunan ürünler için açık bırakın.')),
            ])
            ->action(fn (array $data, ReturnRequest $record): bool => self::run($record, __('Para iadesi yapıldı.'), fn (OrderStatusTransitions $flow, User $by) => $flow->refundReturn(
                $record,
                (int) Display::toKurus($data['amount']),
                $by,
                (bool) ($data['restock'] ?? false),
            )));
    }

    /** A new drop-off code once the days of the old one are over; the e-mail with the code goes again. */
    public static function renewCode(): Action
    {
        return self::make('renewCode', fn (OrderStatusTransitions $flow, ReturnRequest $return): bool => $flow->canRenewReturnCode($return))
            ->label(__('Yeni İade Kodu Ver'))
            ->icon(Heroicon::OutlinedQrCode)
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading(__('Yeni İade Kodu Ver'))
            ->modalDescription(fn (): string => trans_choice('{1} Kodun süresi doldu. Yeni kod müşteriye e-postayla gider ve :count gün geçerli olur.|[0,*] Kodun süresi doldu. Yeni kod müşteriye e-postayla gider ve :count gün geçerli olur.', (int) config('shop.return_code_days')))
            ->modalSubmitActionLabel(__('Yeni Kod Ver'))
            ->action(fn (ReturnRequest $record): bool => self::run($record, __('Yeni iade kodu verildi.'), fn (OrderStatusTransitions $flow, User $by) => $flow->renewReturnCode($record, $by)));
    }

    public static function shipExchange(): Action
    {
        return self::make('shipExchange', fn (OrderStatusTransitions $flow, ReturnRequest $return): bool => $flow->canShipExchange($return))
            ->label(__('Değişimi Gönder'))
            ->icon(Heroicon::OutlinedTruck)
            ->color('primary')
            ->modalHeading(__('Değişim Ürününü Gönder'))
            ->modalSubmitActionLabel(__('Kargoya Ver'))
            ->fillForm(fn (ReturnRequest $record): array => [
                'carrier' => array_key_exists((string) $record->order?->carrier, (array) config('shop.carriers')) ? $record->order?->carrier : array_key_first((array) config('shop.carriers')),
                'restock' => true,
            ])
            ->schema([
                Select::make('carrier')
                    ->label(__('Kargo Firması'))
                    ->options(fn (): array => (array) config('shop.carriers'))
                    ->required(),
                TextInput::make('tracking_number')
                    ->label(__('Takip No'))
                    ->required()
                    ->minLength(3)
                    ->maxLength(40)
                    ->regex('/^[A-Za-z0-9][A-Za-z0-9 -]*$/'),
                Toggle::make('restock')
                    ->label(__('Gelen ürünleri stoka geri ekle.')),
            ])
            ->action(fn (array $data, ReturnRequest $record): bool => self::run($record, __('Değişim ürünü kargoya verildi.'), fn (OrderStatusTransitions $flow, User $by) => $flow->shipExchange(
                $record,
                $data['carrier'],
                mb_strtoupper(trim($data['tracking_number'])),
                $by,
                (bool) ($data['restock'] ?? false),
            )));
    }

    public static function reject(): Action
    {
        return self::make('reject', fn (OrderStatusTransitions $flow, ReturnRequest $return): bool => $flow->canRejectReturn($return))
            ->label(__('Reddet'))
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->modalHeading(__('İadeyi Reddet'))
            ->modalDescription(__('Gerekçe müşteriye giden e-postada yer alır; ürün müşteriye geri gönderilir.'))
            ->modalSubmitActionLabel(__('Reddet'))
            ->schema([
                Textarea::make('reason')
                    ->label(__('Gerekçe'))
                    ->required()
                    ->maxLength(255)
                    ->rows(3),
            ])
            ->action(fn (array $data, ReturnRequest $record): bool => self::run($record, __('İade reddedildi.'), fn (OrderStatusTransitions $flow, User $by) => $flow->rejectReturn(
                $record,
                trim($data['reason']),
                $by,
            )));
    }

    public static function cancel(): Action
    {
        return self::make('cancel', fn (OrderStatusTransitions $flow, ReturnRequest $return): bool => $flow->canCancelReturn($return))
            ->label(__('İptal Et'))
            ->icon(Heroicon::OutlinedArchiveBox)
            ->color('gray')
            ->modalHeading(__('İadeyi İptal Et'))
            ->modalDescription(__('Müşteri iadeden vazgeçtiğinde kullanılır; e-posta gitmez.'))
            ->modalSubmitActionLabel(__('İptal Et'))
            ->schema([
                Textarea::make('note')
                    ->label(__('Açıklama'))
                    ->required()
                    ->maxLength(255)
                    ->rows(2),
            ])
            ->action(fn (array $data, ReturnRequest $record): bool => self::run($record, __('İade iptal edildi.'), fn (OrderStatusTransitions $flow, User $by) => $flow->cancelReturn(
                $record,
                trim($data['note']),
                $by,
            )));
    }

    /** One of the return's own photos; the choice is a file name from its folder, never a path. */
    public static function downloadPhoto(): Action
    {
        return Action::make('downloadPhoto')
            ->label(__('Fotoğrafı İndir'))
            ->icon(Heroicon::OutlinedPhoto)
            ->authorize(fn (): bool => ReturnRequestResource::allows('downloadPhoto'))
            ->visible(fn (ReturnRequest $record): bool => ReturnPhotos::for($record) !== [])
            ->modalHeading(__('Fotoğrafı İndir'))
            ->modalSubmitActionLabel(__('İndir'))
            ->schema(fn (ReturnRequest $record): array => [
                Select::make('photo')
                    ->label(__('Fotoğraf'))
                    ->options(array_combine(array_keys(ReturnPhotos::for($record)), array_keys(ReturnPhotos::for($record))))
                    ->default(array_key_first(ReturnPhotos::for($record)))
                    ->required(),
            ])
            ->action(function (array $data, ReturnRequest $record): ?StreamedResponse {
                $path = ReturnPhotos::for($record)[$data['photo']] ?? null;

                if ($path === null) {
                    Notification::make()->danger()->title(__('Fotoğraf bulunamadı.'))->send();

                    return null;
                }

                return Storage::disk(ReturnPhotos::DISK)->download($path, strtolower((string) $record->number).'-'.basename($path));
            });
    }

    /** @param  Closure(OrderStatusTransitions, ReturnRequest): bool  $possible */
    private static function make(string $ability, Closure $possible): Action
    {
        return Action::make($ability)
            ->authorize(fn (): bool => ReturnRequestResource::allows($ability))
            ->visible(fn (ReturnRequest $record): bool => $possible(app(OrderStatusTransitions::class), $record));
    }

    /** @param  Closure(OrderStatusTransitions, User): mixed  $move */
    private static function run(ReturnRequest $record, string $success, Closure $move): bool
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
}
