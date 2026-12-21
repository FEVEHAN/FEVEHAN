<?php

namespace App\Listeners;

use App\Domain\Assistant\Events\CustomerWaiting;
use App\Events\ContactSubmitted;
use App\Events\CorporateQuoteSubmitted;
use App\Events\FormSubmitted;
use App\Events\KvkkRequestSubmitted;
use App\Events\OrderCancellationRequested;
use App\Events\OrderPaid;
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
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Events\Dispatcher;

/**
 * The panel's bell: what needs the team's hand arrives as a database
 * notification for every panel member who may open that list (the order
 * list for a paid order, the return list for a return, and so on).
 * Nothing here sends mail; the e-mails stay with the Notifier.
 */
class NotifyPanel
{
    public function subscribe(Dispatcher $events): void
    {
        $events->listen(OrderPaid::class, fn (OrderPaid $event) => $this->tell(
            OrderResource::class,
            $event->order,
            __('Yeni sipariş'),
            __(':number, :total.', ['number' => $event->order->number, 'total' => Display::money($event->order->grand_total)]),
            Heroicon::OutlinedShoppingBag,
            'success',
        ));

        $events->listen(OrderCancellationRequested::class, fn (OrderCancellationRequested $event) => $this->tell(
            OrderResource::class,
            $event->order,
            __('İptal talebi'),
            __(':number numaralı sipariş için iptal istendi.', ['number' => $event->order->number]),
            Heroicon::OutlinedXCircle,
            'warning',
        ));

        $events->listen(ReturnRequested::class, fn (ReturnRequested $event) => $this->tell(
            ReturnRequestResource::class,
            $event->returnRequest,
            __('Yeni iade talebi'),
            __(':number numaralı iade talebi bekliyor.', ['number' => $event->returnRequest->number]),
            Heroicon::OutlinedArrowUturnLeft,
            'warning',
        ));

        $events->listen(KvkkRequestSubmitted::class, fn (KvkkRequestSubmitted $event) => $this->tell(
            KvkkRequestResource::class,
            $event->kvkkRequest,
            __('Yeni KVKK talebi'),
            __(':number numaralı talep için yasal süre işliyor.', ['number' => $event->kvkkRequest->number]),
            Heroicon::OutlinedShieldCheck,
            'danger',
        ));

        $events->listen(ContactSubmitted::class, fn (ContactSubmitted $event) => $event->live ? null : $this->tell(
            ContactRequestResource::class,
            $event->contactRequest,
            __('Yeni iletişim mesajı'),
            __(':number numaralı mesaj yanıt bekliyor.', ['number' => $event->contactRequest->number]),
            Heroicon::OutlinedEnvelope,
            'info',
        ));

        $events->listen(CustomerWaiting::class, fn (CustomerWaiting $event) => $this->tell(
            LiveChatResource::class,
            $event->conversation,
            __('Canlı destekte bekleyen müşteri'),
            __(':name temsilci bekliyor.', ['name' => $event->conversation->user?->full_name ?? __('Müşteri')]),
            Heroicon::OutlinedChatBubbleLeftRight,
            'danger',
        ));

        $events->listen(FormSubmitted::class, fn (FormSubmitted $event) => $this->tell(
            FormSubmissionResource::class,
            $event->submission,
            __('Yeni form başvurusu'),
            __('Bir form dolduruldu ve incelemeyi bekliyor.'),
            Heroicon::OutlinedClipboardDocumentList,
            'info',
        ));

        $events->listen(CorporateQuoteSubmitted::class, fn (CorporateQuoteSubmitted $event) => $this->tell(
            CorporateQuoteResource::class,
            $event->quote,
            __('Yeni kurumsal teklif isteği'),
            __(':number numaralı istek yanıt bekliyor.', ['number' => $event->quote->number]),
            Heroicon::OutlinedBuildingOffice2,
            'info',
        ));

        $events->listen(ReviewSubmitted::class, fn (ReviewSubmitted $event) => $this->tell(
            ReviewResource::class,
            $event->review,
            __('Yeni değerlendirme'),
            __('Bir değerlendirme onayını bekliyor.'),
            Heroicon::OutlinedStar,
            'info',
        ));

        $events->listen(StockDepleted::class, fn (StockDepleted $event) => $this->tell(
            null,
            $event->variant,
            __('Stok bitti'),
            __(':sku kodlu ürünün stoğu tükendi.', ['sku' => $event->variant->sku]),
            Heroicon::OutlinedExclamationTriangle,
            'danger',
        ));
    }

    /**
     * @param  class-string<resource>|null  $resource  the resource whose list decides who is told (null: stock, the catalog editors)
     */
    private function tell(?string $resource, Model $record, string $title, string $body, Heroicon $icon, string $color): void
    {
        $recipients = User::query()->where('is_admin', true)->get()->filter(fn (User $user): bool => $resource === null
            ? in_array($user->role, CatalogRoles::EDITORS, true)
            : $resource::allowsFor($user, 'viewAny'));

        if ($recipients->isEmpty()) {
            return;
        }

        $url = $resource !== null && $resource::hasPage('view')
            ? $resource::getUrl('view', ['record' => $record], panel: 'admin')
            : ($resource !== null ? $resource::getUrl('index', panel: 'admin') : Stock::getUrl(panel: 'admin'));

        Notification::make()
            ->title($title)
            ->body($body)
            ->icon($icon)
            ->iconColor($color)
            ->actions([Action::make('open')->label(__('Aç'))->url($url)->markAsRead()])
            ->sendToDatabase($recipients, isEventDispatched: true);
    }
}
