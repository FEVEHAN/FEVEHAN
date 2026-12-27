<?php

namespace App\Listeners;

use App\Domain\Assistant\Events\CustomerWaiting;
use App\Enums\PaymentMethod;
use App\Events\ContactSubmitted;
use App\Events\CorporateQuoteSubmitted;
use App\Events\FormSubmitted;
use App\Events\KvkkRequestSubmitted;
use App\Events\OrderCancellationRequested;
use App\Events\OrderPaid;
use App\Events\OrderPlaced;
use App\Events\OrderUpdated;
use App\Events\PaymentRefundWaiting;
use App\Events\ReturnRequested;
use App\Events\ReviewSubmitted;
use App\Events\StockDepleted;
use App\Filament\Pages\Stock;
use App\Filament\Resources\ContactRequests\ContactRequestResource;
use App\Filament\Resources\CorporateQuotes\CorporateQuoteResource;
use App\Filament\Resources\FormSubmissions\FormSubmissionResource;
use App\Filament\Resources\KvkkRequests\KvkkRequestResource;
use App\Filament\Resources\LiveChats\LiveChatResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\ReturnRequests\ReturnRequestResource;
use App\Filament\Resources\Reviews\ReviewResource;
use App\Filament\Resources\Shared\Display;
use App\Filament\Support\CatalogRoles;
use App\Models\Order;
use App\Models\User;
use App\Support\Localization\Locales;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Events\Dispatcher;

/**
 * The panel's bell: what needs the team's hand arrives as a database
 * notification for every panel member who may open that list (the order
 * list for a new order, the return list for a return, and so on); a
 * refund that waits is told only to those who may refund. A transfer order
 * rings twice: when it is placed and when its money is in.
 * Nothing here sends mail; the e-mails stay with the Notifier.
 *
 * Each member reads it in the panel's language they chose (users.locale),
 * not in the language of the page the customer happened to be on.
 */
class NotifyPanel
{
    public function subscribe(Dispatcher $events): void
    {
        $events->listen(OrderPlaced::class, fn (OrderPlaced $event) => $this->tell(
            OrderResource::class,
            $event->order,
            fn (): string => __('Yeni Sipariş'),
            fn (): string => $event->order->payment_method === PaymentMethod::BankTransfer
                ? __(':number, :total. Havalesi bekleniyor.', self::orderWords($event->order))
                : __(':number, :total.', self::orderWords($event->order)),
            Heroicon::OutlinedShoppingBag,
            'success',
        ));

        $events->listen(OrderPaid::class, fn (OrderPaid $event) => $this->tell(
            OrderResource::class,
            $event->order,
            fn (): string => __('Ödeme Alındı'),
            fn (): string => __(':number, :total. Sipariş hazırlanabilir.', self::orderWords($event->order)),
            Heroicon::OutlinedBanknotes,
            'success',
        ));

        $events->listen(OrderUpdated::class, fn (OrderUpdated $event) => isset($event->changes['added']) ? $this->tell(
            OrderResource::class,
            $event->order,
            fn (): string => __('Siparişe Ürün Eklendi'),
            fn (): string => __(':number: :product aynı kutuya girecek.', [
                'number' => $event->order->number,
                'product' => $event->changes['added']['to'][0]['name'][app()->getLocale()] ?? $event->changes['added']['to'][0]['name'][Locales::DEFAULT],
            ]),
            Heroicon::OutlinedPlusCircle,
            'warning',
        ) : null);

        $events->listen(OrderCancellationRequested::class, fn (OrderCancellationRequested $event) => $this->tell(
            OrderResource::class,
            $event->order,
            fn (): string => __('Yeni İptal Talebi'),
            fn (): string => __(':number numaralı sipariş için iptal istendi.', ['number' => $event->order->number]),
            Heroicon::OutlinedXCircle,
            'warning',
        ));

        $events->listen(PaymentRefundWaiting::class, function (PaymentRefundWaiting $event): void {
            $order = $event->refund->payment->order;

            if ($order === null) {
                return;
            }

            $words = fn (): array => ['number' => $order->number, 'amount' => Display::money($event->refund->amount)];

            $event->refund->isAutomatic()
                ? $this->tell(
                    OrderResource::class,
                    $order,
                    fn (): string => __('Para İadesi Gönderilemedi'),
                    fn (): string => __(':number: :amount karta iade edilemedi. Siparişin sayfasından yeniden deneyin.', $words()),
                    Heroicon::OutlinedReceiptRefund,
                    'danger',
                    'refund',
                )
                : $this->tell(
                    OrderResource::class,
                    $order,
                    fn (): string => __('Havale İadesi Bekliyor'),
                    fn (): string => __(':number: :amount tutarı müşterinin hesabına gönderin.', $words()),
                    Heroicon::OutlinedReceiptRefund,
                    'warning',
                    'refund',
                );
        });

        $events->listen(ReturnRequested::class, fn (ReturnRequested $event) => $this->tell(
            ReturnRequestResource::class,
            $event->returnRequest,
            fn (): string => __('Yeni İade Talebi'),
            fn (): string => __(':number numaralı iade talebi bekliyor.', ['number' => $event->returnRequest->number]),
            Heroicon::OutlinedArrowUturnLeft,
            'warning',
        ));

        $events->listen(KvkkRequestSubmitted::class, fn (KvkkRequestSubmitted $event) => $this->tell(
            KvkkRequestResource::class,
            $event->kvkkRequest,
            fn (): string => __('Yeni KVKK Talebi'),
            fn (): string => __(':number numaralı talep için yasal süre işliyor.', ['number' => $event->kvkkRequest->number]),
            Heroicon::OutlinedShieldCheck,
            'danger',
        ));

        $events->listen(ContactSubmitted::class, fn (ContactSubmitted $event) => $event->live ? null : $this->tell(
            ContactRequestResource::class,
            $event->contactRequest,
            fn (): string => __('Yeni İletişim Mesajı'),
            fn (): string => __(':number numaralı mesaj yanıt bekliyor.', ['number' => $event->contactRequest->number]),
            Heroicon::OutlinedEnvelope,
            'info',
        ));

        $events->listen(CustomerWaiting::class, fn (CustomerWaiting $event) => $this->tell(
            LiveChatResource::class,
            $event->conversation,
            fn (): string => __('Canlı Destekte Bekleyen Müşteri'),
            fn (): string => __(':name temsilci bekliyor.', ['name' => $event->conversation->user?->full_name ?? __('Müşteri')]),
            Heroicon::OutlinedChatBubbleLeftRight,
            'danger',
        ));

        $events->listen(FormSubmitted::class, fn (FormSubmitted $event) => $this->tell(
            FormSubmissionResource::class,
            $event->submission,
            fn (): string => __('Yeni Form Başvurusu'),
            fn (): string => __('Bir form dolduruldu ve incelemeyi bekliyor.'),
            Heroicon::OutlinedClipboardDocumentList,
            'info',
        ));

        $events->listen(CorporateQuoteSubmitted::class, fn (CorporateQuoteSubmitted $event) => $this->tell(
            CorporateQuoteResource::class,
            $event->quote,
            fn (): string => __('Yeni Kurumsal Teklif İsteği'),
            fn (): string => __(':number numaralı istek yanıt bekliyor.', ['number' => $event->quote->number]),
            Heroicon::OutlinedBuildingOffice2,
            'info',
        ));

        $events->listen(ReviewSubmitted::class, fn (ReviewSubmitted $event) => $this->tell(
            ReviewResource::class,
            $event->review,
            fn (): string => __('Yeni Değerlendirme'),
            fn (): string => __('Bir değerlendirme onayını bekliyor.'),
            Heroicon::OutlinedStar,
            'info',
        ));

        $events->listen(StockDepleted::class, fn (StockDepleted $event) => $this->tell(
            null,
            $event->variant,
            fn (): string => __('Stok Bitti'),
            fn (): string => __(':sku kodlu ürünün stoğu tükendi.', ['sku' => $event->variant->sku]),
            Heroicon::OutlinedExclamationTriangle,
            'danger',
        ));
    }

    /** @return array{number: string, total: string} */
    private static function orderWords(Order $order): array
    {
        return ['number' => $order->number, 'total' => Display::money($order->grand_total)];
    }

    /**
     * @param  class-string<resource>|null  $resource  the resource whose list decides who is told (null: stock, the catalog editors)
     * @param  Closure(): string  $title
     * @param  Closure(): string  $body
     * @param  string  $ability  what a member must be allowed to do there to be told
     */
    private function tell(?string $resource, Model $record, Closure $title, Closure $body, Heroicon $icon, string $color, string $ability = 'viewAny'): void
    {
        $recipients = User::query()->where('is_admin', true)->get()->filter(fn (User $user): bool => $resource === null
            ? in_array($user->role, CatalogRoles::EDITORS, true)
            : $resource::allowsFor($user, $ability));

        if ($recipients->isEmpty()) {
            return;
        }

        $url = $resource !== null && $resource::hasPage('view')
            ? $resource::getUrl('view', ['record' => $record], panel: 'admin')
            : ($resource !== null ? $resource::getUrl('index', panel: 'admin') : Stock::getUrl(panel: 'admin'));

        $languages = $recipients->groupBy(fn (User $user): string => Locales::hasPanel((string) $user->locale) ? (string) $user->locale : Locales::DEFAULT);

        foreach ($languages as $locale => $members) {
            Locales::in((string) $locale, fn () => Notification::make()
                ->title($title())
                ->body($body())
                ->icon($icon)
                ->iconColor($color)
                ->actions([Action::make('open')->label(__('Aç'))->url($url)->markAsRead()])
                ->sendToDatabase($members, isEventDispatched: true));
        }
    }
}
