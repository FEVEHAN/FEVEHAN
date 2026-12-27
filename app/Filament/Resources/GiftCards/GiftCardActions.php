<?php

namespace App\Filament\Resources\GiftCards;

use App\Domain\Orders\OrderStatusTransitions;
use App\Events\GiftCardResent;
use App\Filament\Resources\Orders\Support\RefundText;
use App\Filament\Resources\Shared\Display;
use App\Models\GiftCard;
use App\Models\User;
use App\Support\Localization\Locales;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The gift card actions shared by the table and the view page
 * (docs/40-blueprints/gift-cards.md › Eylemler). Every change leaves a
 * note with its author.
 */
final class GiftCardActions
{
    /**
     * “Yeniden Gönder”: the gift card e-mail again, to the same or a
     * corrected address. “Şimdi Gönder” on a card that has not gone out
     * yet: it does not wait for its day.
     */
    public static function resend(): Action
    {
        return Action::make('resend')
            ->label(fn (GiftCard $record): string => $record->isAwaitingDelivery() ? __('Şimdi Gönder') : __('Yeniden Gönder'))
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->modalHeading(fn (GiftCard $record): string => $record->isAwaitingDelivery() ? __('Hediye Kartını Şimdi Gönder') : __('Hediye Kartını Yeniden Gönder'))
            ->modalDescription(fn (GiftCard $record): string => match (true) {
                ! $record->isAwaitingDelivery() => __('Kart e-postası alıcıya şimdi yeniden gönderilir. Adres yanlışsa düzeltin.'),
                $record->deliver_at?->isFuture() === true => __('Kart :date günü gönderilecek. Şimdi gönderirseniz alıcıya hemen gider, o gün yeniden gönderilmez.', ['date' => Display::date($record->deliver_at)]),
                default => __('Kart henüz gönderilmedi. Şimdi gönderirseniz alıcıya hemen gider.'),
            })
            ->modalSubmitActionLabel(__('Gönder'))
            ->fillForm(fn (GiftCard $record): array => ['recipient_email' => $record->recipient_email])
            ->schema([
                TextInput::make('recipient_email')
                    ->label(__('Alıcı E-postası'))
                    ->email()
                    ->required()
                    ->maxLength(255),
            ])
            ->visible(fn (GiftCard $record): bool => $record->is_active && ! $record->is_expired && GiftCardResource::allows('resend'))
            ->authorize(fn (): bool => GiftCardResource::allows('resend'))
            ->action(function (array $data, GiftCard $record): void {
                $email = Str::lower(trim((string) $data['recipient_email']));

                $first = DB::transaction(function () use ($record, $email): bool {
                    $first = GiftCard::query()->whereKey($record->getKey())->lockForUpdate()->value('delivered_at') === null;
                    $previous = $record->recipient_email;
                    $corrected = $previous !== null && $previous !== $email;

                    $record->forceFill(['recipient_email' => $email, 'delivered_at' => now()])->save();

                    $record->adminNotes()->create([
                        'user_id' => auth()->id(),
                        'body' => match (true) {
                            $first && $corrected => __('Kart gönderildi; alıcı e-postası :old yerine :new oldu.', ['old' => $previous, 'new' => $email]),
                            $first => __('Kart :email adresine gönderildi.', ['email' => $email]),
                            $corrected => __('Kart yeniden gönderildi; alıcı e-postası :old yerine :new oldu.', ['old' => $previous, 'new' => $email]),
                            default => __('Kart :email adresine yeniden gönderildi.', ['email' => $email]),
                        },
                    ]);

                    return $first;
                });

                GiftCardResent::dispatch($record, $first);

                Notification::make()
                    ->success()
                    ->title(__('Hediye kartı :email adresine gönderildi.', ['email' => $email]))
                    ->send();
            });
    }

    /**
     * “Kodu Yenile”: a lost or stolen code (gift card terms § 7). The card
     * keeps its balance, its last day, its movements and its account; only
     * the code and the recipient's link are made anew, so the old ones open
     * nothing. The card is switched on again, a movement and a note are
     * written and the new code goes to the recipient by e-mail. Not for a
     * card that has not gone out: nobody has its code yet.
     */
    public static function reissue(): Action
    {
        return Action::make('reissue')
            ->label(__('Kodu Yenile'))
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('warning')
            ->modalHeading(__('Hediye Kartının Kodunu Yenile'))
            ->modalDescription(__('Eski kod ve e-postadaki bağlantı kapanır, kalan bakiye yeni koda geçer. Yeni kod alıcıya e-postayla gönderilir. Bu işlem geri alınamaz.'))
            ->modalSubmitActionLabel(__('Kodu Yenile'))
            ->fillForm(fn (GiftCard $record): array => ['recipient_email' => $record->recipient_email])
            ->schema([
                TextInput::make('recipient_email')
                    ->label(__('Alıcı E-postası'))
                    ->email()
                    ->required()
                    ->maxLength(255),
                Textarea::make('reason')
                    ->label(__('Gerekçe'))
                    ->required()
                    ->maxLength(500)
                    ->rows(3),
            ])
            ->visible(fn (GiftCard $record): bool => $record->closed_at === null && $record->delivered_at !== null && $record->balance > 0 && ! $record->is_expired && GiftCardResource::allows('reissue'))
            ->authorize(fn (): bool => GiftCardResource::allows('reissue'))
            ->action(function (array $data, GiftCard $record): void {
                $email = Str::lower(trim((string) $data['recipient_email']));

                $reissued = DB::transaction(function () use ($data, $record, $email): bool {
                    $card = GiftCard::query()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();

                    if ($card->closed_at !== null || $card->balance <= 0 || $card->is_expired) {
                        return false;
                    }

                    $oldCode = $card->code;

                    $card->forceFill([
                        'code' => GiftCard::newCode(),
                        'token' => Str::random(40),
                        'recipient_email' => $email,
                        'is_active' => true,
                        'delivered_at' => now(),
                    ])->save();

                    $card->transactions()->create([
                        'amount' => 0,
                        'balance_after' => $card->balance,
                        'note' => Locales::each(fn (string $locale): string => __('Kod yenilendi', [], $locale)),
                    ]);

                    $card->adminNotes()->create([
                        'user_id' => auth()->id(),
                        'body' => __('Kod yenilendi; eski kod :code kapatıldı, yeni kod :email adresine gönderildi: :reason', ['code' => $oldCode, 'email' => $email, 'reason' => $data['reason']]),
                    ]);

                    return true;
                });

                if (! $reissued) {
                    Notification::make()
                        ->danger()
                        ->title(__('Bu kartın kodu yenilenemez: bedeli iade edilmiş, bakiyesi bitmiş ya da süresi dolmuş.'))
                        ->send();

                    return;
                }

                $record->refresh();

                GiftCardResent::dispatch($record);

                Notification::make()
                    ->success()
                    ->title(__('Kod yenilendi; yeni kod :email adresine gönderildi.', ['email' => $email]))
                    ->send();
            });
    }

    /**
     * “Bedelini İade Et”: the customer gives back a card nobody has spent
     * from (gift card terms § 8). The card closes and its price goes back
     * the way the order was paid.
     */
    public static function refund(): Action
    {
        return Action::make('refund')
            ->label(__('Bedelini İade Et'))
            ->icon(Heroicon::OutlinedReceiptRefund)
            ->color('danger')
            ->authorize(fn (): bool => GiftCardResource::allows('refund'))
            ->visible(fn (GiftCard $record): bool => app(OrderStatusTransitions::class)->canRefundGiftCard($record))
            ->modalHeading(__('Hediye Kartının Bedelini İade Et'))
            ->modalDescription(fn (GiftCard $record): string => RefundText::ofCancel($record->orderItem->order, [(int) $record->order_item_id => 1])
                .' '.__('Kart kapanır, kodu ve bağlantısı artık çalışmaz. Bu işlem geri alınamaz.'))
            ->modalSubmitActionLabel(__('İade Et'))
            ->schema([
                Textarea::make('reason')
                    ->label(__('Gerekçe'))
                    ->helperText(__('Müşteriye giden e-postada yer alır.'))
                    ->required()
                    ->maxLength(255)
                    ->rows(3),
            ])
            ->action(function (array $data, GiftCard $record): void {
                /** @var User $user */
                $user = auth()->user();

                try {
                    app(OrderStatusTransitions::class)->refundGiftCard($record, trim($data['reason']), $user);
                } catch (DomainException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();

                    return;
                }

                $record->refresh();
                $record->adminNotes()->create([
                    'user_id' => $user->getKey(),
                    'body' => __('Kartın bedeli iade edildi, kart kapatıldı: :reason', ['reason' => trim($data['reason'])]),
                ]);

                Notification::make()->success()->title(__('Hediye kartının bedeli iade edildi.'))->send();
            });
    }

    /** “Devre Dışı Bırak” / “Etkinleştir”, with the reason as a note; a closed card stays closed, one that is not paid for opens with the payment alone. */
    public static function toggle(): Action
    {
        return Action::make('toggle')
            ->label(fn (GiftCard $record): string => $record->is_active ? __('Devre Dışı Bırak') : __('Etkinleştir'))
            ->icon(fn (GiftCard $record): Heroicon => $record->is_active ? Heroicon::OutlinedNoSymbol : Heroicon::OutlinedCheckCircle)
            ->color(fn (GiftCard $record): string => $record->is_active ? 'danger' : 'success')
            ->requiresConfirmation()
            ->modalHeading(fn (GiftCard $record): string => $record->is_active ? __('Kartı Devre Dışı Bırak') : __('Kartı Etkinleştir'))
            ->modalDescription(fn (GiftCard $record): string => $record->is_active
                ? __('Kart ödemede kabul edilmez; bakiyesi korunur.')
                : __('Kart, süresi dolmadıysa yeniden kullanılabilir.'))
            ->schema([
                Textarea::make('reason')
                    ->label(__('Gerekçe'))
                    ->required()
                    ->maxLength(500)
                    ->rows(3),
            ])
            ->visible(fn (GiftCard $record): bool => $record->closed_at === null && ! $record->isAwaitingPayment() && GiftCardResource::allows('toggle'))
            ->authorize(fn (): bool => GiftCardResource::allows('toggle'))
            ->action(function (array $data, GiftCard $record): void {
                DB::transaction(function () use ($data, $record): void {
                    $record->forceFill(['is_active' => ! $record->is_active])->save();

                    $record->adminNotes()->create([
                        'user_id' => auth()->id(),
                        'body' => ($record->is_active ? __('Kart etkinleştirildi: :reason', ['reason' => $data['reason']]) : __('Kart devre dışı bırakıldı: :reason', ['reason' => $data['reason']])),
                    ]);
                });

                Notification::make()
                    ->success()
                    ->title($record->is_active ? __('Kart etkinleştirildi.') : __('Kart devre dışı bırakıldı.'))
                    ->send();
            });
    }
}
