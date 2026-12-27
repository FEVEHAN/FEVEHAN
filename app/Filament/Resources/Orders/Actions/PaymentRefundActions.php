<?php

namespace App\Filament\Resources\Orders\Actions;

use App\Domain\Payments\PaymentRefunds;
use App\Enums\PaymentRefundStatus;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Shared\Display;
use App\Models\PaymentRefund;
use App\Models\User;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

/**
 * The team's moves on a refund that has not left yet
 * (docs/40-blueprints/orders.md › Para iadeleri): ask the provider again,
 * or say that the money was sent by hand.
 */
final class PaymentRefundActions
{
    public static function retry(): Action
    {
        return self::make('retryRefund')
            ->label(__('Yeniden Dene'))
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('warning')
            ->visible(fn (PaymentRefund $record): bool => $record->isAutomatic() && $record->status !== PaymentRefundStatus::Done)
            ->requiresConfirmation()
            ->modalHeading(__('Para İadesini Yeniden Dene'))
            ->modalDescription(fn (PaymentRefund $record): string => __('Ödeme kuruluşundan :amount tutarın karta iadesi yeniden istenir. Önce kuruluşun panelinde iadenin yapılmadığını kontrol edin; yapıldıysa gönderildi olarak işaretleyin.', [
                'amount' => Display::money($record->amount),
            ]))
            ->modalSubmitActionLabel(__('Yeniden Dene'))
            ->action(function (PaymentRefund $record, ViewRecord $livewire): void {
                /** @var User $user */
                $user = auth()->user();
                $refund = app(PaymentRefunds::class)->send($record, $user);

                $refund->status === PaymentRefundStatus::Done
                    ? self::tell($livewire, __('Para iadesi karta gönderildi.'))
                    : self::tell($livewire, __('Para İadesi Yine Gönderilemedi'), $refund->errorText(), failed: true);
            });
    }

    public static function markSent(): Action
    {
        return self::make('markRefundSent')
            ->label(__('Gönderildi'))
            ->icon(Heroicon::OutlinedCheck)
            ->color('success')
            ->visible(fn (PaymentRefund $record): bool => $record->status !== PaymentRefundStatus::Done)
            ->modalHeading(__('Gönderildi Olarak İşaretle'))
            ->modalDescription(fn (PaymentRefund $record): string => $record->isAutomatic()
                ? __(':amount tutarı ödeme kuruluşunun panelinden iade ettiyseniz işaretleyin; buradan para gönderilmez.', ['amount' => Display::money($record->amount)])
                : __(':amount tutarın havalesini yaptıysanız işaretleyin; buradan para gönderilmez.', ['amount' => Display::money($record->amount)]))
            ->modalSubmitActionLabel(__('Gönderildi Olarak İşaretle'))
            ->schema([
                TextInput::make('reference')
                    ->label(__('Dekont ya da Referans No'))
                    ->maxLength(100),
            ])
            ->action(function (array $data, PaymentRefund $record, ViewRecord $livewire): void {
                /** @var User $user */
                $user = auth()->user();

                try {
                    app(PaymentRefunds::class)->markSent($record, $data['reference'] ?? null, $user);
                } catch (DomainException $exception) {
                    self::tell($livewire, $exception->getMessage(), failed: true);

                    return;
                }

                self::tell($livewire, __('Para iadesi gönderildi olarak işaretlendi.'));
            });
    }

    /** Money moves only by the hand of who may refund. */
    private static function make(string $name): Action
    {
        return Action::make($name)
            ->link()
            ->authorize(fn (): bool => OrderResource::allows('refund'));
    }

    /** The result, with the page's record read again: a part that went through is a row of its own. */
    private static function tell(ViewRecord $livewire, string $title, ?string $body = null, bool $failed = false): void
    {
        $livewire->getRecord()->refresh();
        $livewire->dispatch('admin-notes-updated');

        Notification::make()
            ->status($failed ? 'danger' : 'success')
            ->title($title)
            ->body($body)
            ->send();
    }
}
