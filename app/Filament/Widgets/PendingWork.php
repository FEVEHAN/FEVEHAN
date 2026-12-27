<?php

namespace App\Filament\Widgets;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRefundStatus;
use App\Enums\RequestStatus;
use App\Enums\ReturnStatus;
use App\Enums\ReviewStatus;
use App\Filament\Resources\ContactRequests\ContactRequestResource;
use App\Filament\Resources\CorporateQuotes\CorporateQuoteResource;
use App\Filament\Resources\KvkkRequests\KvkkRequestResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\ProductQuestions\ProductQuestionResource;
use App\Filament\Resources\ReturnRequests\ReturnRequestResource;
use App\Models\ContactRequest;
use App\Models\CorporateQuote;
use App\Models\KvkkRequest;
use App\Models\Order;
use App\Models\PaymentRefund;
use App\Models\ProductQuestion;
use App\Models\ReturnRequest;
use App\Models\Review;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * What waits for the team, each card a link to its list already filtered
 * (docs/40-blueprints/reports.md › Gösterge paneli).
 */
class PendingWork extends StatsOverviewWidget
{
    protected static ?int $sort = 2;

    protected ?string $pollingInterval = '120s';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->is_admin && OrderResource::allows('viewAny');
    }

    protected function getHeading(): ?string
    {
        return __('Bekleyen İşler');
    }

    protected function getStats(): array
    {
        $stats = [];

        $processing = Order::query()->where('status', OrderStatus::Processing->value)->count();
        $stats[] = Stat::make(__('Hazırlanacak Sipariş'), number_text($processing))
            ->description(__('Kargoya verilmeyi bekliyor'))
            ->color($processing > 0 ? 'warning' : 'gray')
            ->url(OrderResource::getUrl('index', ['filters' => ['status' => ['values' => [OrderStatus::Processing->value]]]]));

        $transfers = Order::query()
            ->where('status', OrderStatus::PendingPayment->value)
            ->where('payment_method', PaymentMethod::BankTransfer->value);
        $overdue = (clone $transfers)->where('transfer_due_at', '<', now())->count();
        $stats[] = Stat::make(__('Bekleyen Havale'), number_text($transfers->count()))
            ->description($overdue > 0 ? __(':count tanesinin süresi geçti', ['count' => number_text($overdue)]) : __('Süresi geçen yok'))
            ->color($overdue > 0 ? 'danger' : 'gray')
            ->url(OrderResource::getUrl('index', ['filters' => [
                'status' => ['values' => [OrderStatus::PendingPayment->value]],
                'payment_method' => ['value' => PaymentMethod::BankTransfer->value],
            ]]));

        $cancellations = Order::query()->awaitingCancellation()->count();
        $stats[] = Stat::make(__('İptal Talebi'), number_text($cancellations))
            ->description(__('Sonucu aynı gün bekliyor'))
            ->color($cancellations > 0 ? 'danger' : 'gray')
            ->url(OrderResource::getUrl('index', ['filters' => ['cancellation_requested' => ['isActive' => true]]]));

        $refunds = PaymentRefund::query()->open();
        $refused = (clone $refunds)->where('status', PaymentRefundStatus::Failed->value)->count();
        $refunds = $refunds->count();
        $stats[] = Stat::make(__('Bekleyen Para İadesi'), number_text($refunds))
            ->description($refused > 0 ? __(':count tanesi karta gönderilemedi', ['count' => number_text($refused)]) : __('Havalesi yapılacak'))
            ->color(match (true) {
                $refused > 0 => 'danger',
                $refunds > 0 => 'warning',
                default => 'gray',
            })
            ->url(OrderResource::getUrl('index', ['filters' => ['refund_waiting' => ['isActive' => true]]]));

        if (ReturnRequestResource::allows('viewAny')) {
            $open = [ReturnStatus::Requested->value, ReturnStatus::InTransit->value, ReturnStatus::Inspecting->value];
            $returns = ReturnRequest::query()->whereIn('status', $open)->count();
            $stats[] = Stat::make(__('Açık İade'), number_text($returns))
                ->description(__('Onay, kargo ya da kontrol bekliyor'))
                ->color($returns > 0 ? 'warning' : 'gray')
                ->url(ReturnRequestResource::getUrl('index', ['filters' => ['status' => ['values' => $open]]]));
        }

        $reviewResource = Filament::getModelResource(Review::class);
        $reviews = Review::query()->where('status', ReviewStatus::Pending->value)->count();
        $stats[] = Stat::make(__('Onay Bekleyen Değerlendirme'), number_text($reviews))
            ->description(__('Yayın için kontrol bekliyor'))
            ->color($reviews > 0 ? 'warning' : 'gray')
            ->url($reviewResource !== null && $reviewResource::canViewAny() ? $reviewResource::getUrl('index') : null);

        if (class_exists(ContactRequestResource::class) && ContactRequestResource::canViewAny()) {
            $messages = ContactRequest::query()->where('status', RequestStatus::Received->value)->count();
            $stats[] = Stat::make(__('Yanıt Bekleyen Mesaj'), number_text($messages))
                ->description(__('İletişim formundan gelen'))
                ->color($messages > 0 ? 'warning' : 'gray')
                ->url(ContactRequestResource::getUrl('index'));
        }

        if (KvkkRequestResource::canViewAny()) {
            $kvkk = KvkkRequest::query()->whereIn('status', KvkkRequestResource::OPEN);
            $kvkkOverdue = (clone $kvkk)->where('due_at', '<', now())->count();
            $stats[] = Stat::make(__('Açık KVKK Başvurusu'), number_text($kvkk->count()))
                ->description($kvkkOverdue > 0 ? __(':count tanesinin yasal süresi geçti', ['count' => number_text($kvkkOverdue)]) : __('Yasal süresi geçen yok'))
                ->color($kvkkOverdue > 0 ? 'danger' : 'gray')
                ->url(KvkkRequestResource::getUrl('index'));
        }

        if (CorporateQuoteResource::canViewAny()) {
            $quotes = CorporateQuote::query()->where('status', RequestStatus::Received->value)->count();
            $stats[] = Stat::make(__('Yanıt Bekleyen Teklif'), number_text($quotes))
                ->description(__('Kurumsal teklif formundan gelen'))
                ->color($quotes > 0 ? 'warning' : 'gray')
                ->url(CorporateQuoteResource::getUrl('index'));
        }

        if (ProductQuestionResource::canViewAny()) {
            $questions = ProductQuestion::query()->where('status', ReviewStatus::Pending->value)->count();
            $stats[] = Stat::make(__('Onay Bekleyen Soru'), number_text($questions))
                ->description(__('Ürün sayfasından gelen'))
                ->color($questions > 0 ? 'warning' : 'gray')
                ->url(ProductQuestionResource::getUrl('index'));
        }

        return $stats;
    }
}
