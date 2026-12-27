<?php

namespace App\Domain\Returns;

use App\Domain\Orders\OrderStatusTransitions;
use App\Domain\Orders\RefundDestination;
use App\Enums\PaymentRefundStatus;
use App\Enums\ReturnResolution;
use App\Enums\ReturnStatus;
use App\Models\PaymentRefund;
use App\Models\ReturnRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\HtmlString;

/**
 * What the return pages say about one return (pages_account.returns,
 * return_detail): the four steps, the line under them, the movements,
 * where the money goes and by when. Eager load order.payments.
 */
class ReturnPresenter
{
    /** Working days the workshop takes to check a return once it arrives. */
    public const INSPECT_DAYS = 2;

    /** Days the refund takes at most, counted from the customer's notice (distance sales contract § 6). */
    public const REFUND_DAYS = 14;

    private ?RefundDestination $destination = null;

    public function __construct(public readonly ReturnRequest $return) {}

    /** The four steps of x-order-track: Talep Alındı, Kargoda, Kontrol Ediliyor, Para İadesi (or Değişim). @return list<string> */
    public static function steps(?ReturnRequest $return = null): array
    {
        return [__('Talep Alındı'), __('Kargoda'), __('Kontrol Ediliyor'), $return?->resolution === ReturnResolution::Exchange ? __('Değişim') : __('Para İadesi')];
    }

    public function stage(): ?int
    {
        return in_array($this->return->status, [ReturnStatus::Rejected, ReturnStatus::Cancelled], true) ? null : $this->return->status->stage();
    }

    /** The last day of the check: inspect_by, or two days after it arrives (or is expected to). */
    public function inspectBy(): CarbonImmutable
    {
        if ($this->return->inspect_by !== null) {
            return CarbonImmutable::parse($this->return->inspect_by);
        }

        $arrival = $this->return->received_at !== null
            ? CarbonImmutable::parse($this->return->received_at)
            : CarbonImmutable::parse($this->return->created_at)->addDays((int) config('shop.return_code_days'));

        return $arrival->addDays(self::INSPECT_DAYS);
    }

    /** The latest day the money is back: 14 days after the return was started. */
    public function refundBy(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->return->created_at)->addDays(self::REFUND_DAYS);
    }

    /** What the return pays back, and where it goes. */
    public function destination(): RefundDestination
    {
        return $this->destination ??= RefundDestination::ofReturn($this->return, app(OrderStatusTransitions::class)->suggestedRefund($this->return));
    }

    /** Refunded, and all of its money has left for the card or the bank account. */
    public function isPaidOut(): bool
    {
        return $this->return->status === ReturnStatus::Refunded
            && $this->return->paymentRefunds->every(fn (PaymentRefund $refund): bool => $refund->status === PaymentRefundStatus::Done);
    }

    /** The state as the customer reads it: approved but not handed over yet, refunded but the transfer still to be made. */
    public function statusLabel(): string
    {
        return match (true) {
            $this->isAwaitingParcel() => __('Onaylandı'),
            $this->return->status === ReturnStatus::Refunded && ! $this->isPaidOut() => __('Para İadesi Gönderiliyor'),
            default => $this->return->status->label(),
        };
    }

    /**
     * The notes under the refund: where each part goes and how long it takes.
     *
     * @return list<string>
     */
    public function refundNotes(): array
    {
        $to = $this->destination();
        $refunded = $this->return->status === ReturnStatus::Refunded;
        $card = $to->card();
        $by = date_text($this->refundBy(), 'day');

        return array_values(array_filter([
            match (true) {
                $to->storeCredit > 0 && $refunded => __('Bakiyeyi ödeme adımında hediye kartı koduyla kullanabilirsiniz.'),
                $to->storeCredit > 0 => __('Hediye kartı bakiyenize; kontrol biter bitmez hesabınızda.'),
                $to->money === 0 => null,
                $card !== null => __(':card:suffix. Ekstreye yansıması bankanıza göre 2–10 iş günü sürebilir.', ['card' => $card, 'suffix' => tr_suffix($card, 'dative')]),
                $to->toCard() => __('Ödeme yaptığınız karta. Ekstreye yansıması bankanıza göre 2–10 iş günü sürebilir.'),
                $this->isPaidOut() => null,
                $to->account() !== null => __('Yazdığınız banka hesabına (:account), en geç :date.', ['account' => $to->account(), 'date' => $by]),
                default => __('Ödeme yaptığınız hesaba, en geç :date.', ['date' => $by]),
            },
            match (true) {
                $to->giftCard === 0 => null,
                $refunded => __(':amount hediye kartınıza geri yüklendi.', ['amount' => money($to->giftCard)]),
                default => __('Hediye kartıyla ödediğiniz :amount o karta geri yüklenir.', ['amount' => money($to->giftCard)]),
            },
        ]));
    }

    /** A reason as the line says it: “Kokuyu beğenmedim”. */
    public static function reasonText(?string $reason): ?string
    {
        if ($reason === null || ! isset(ReturnRequest::REASONS[$reason])) {
            return null;
        }

        $label = __(ReturnRequest::REASONS[$reason]);

        return mb_substr($label, 0, 1).in_sentence(mb_substr($label, 1));
    }

    /** The line under the steps on the list's card. */
    public function statusLine(): string
    {
        $return = $this->return;

        return match ($return->status) {
            ReturnStatus::Refunded => $this->refundedText(),
            ReturnStatus::Exchanged => $this->exchangedText(),
            ReturnStatus::Rejected => __('Talebiniz kabul edilmedi; ayrıntılar e-postanızda.'),
            ReturnStatus::Cancelled => __('Talep geri çekildi.'),
            default => match (true) {
                $return->resolution === ReturnResolution::Exchange => __('Kontrolden sonra değişim ürününüz gönderilir'),
                /* A parcel sent late: the last day is over, the money follows the check. */
                $this->refundBy()->endOfDay()->isPast() => __('Para iadesi kontrol biter bitmez'),
                default => __('Para iadesi en geç :date', ['date' => date_text($this->refundBy(), 'day')]),
            },
        };
    }

    /** “Visa •••• 4242’ye 28 Kasım’da iade edildi”. */
    public function refundedText(): string
    {
        $to = $this->destination();
        $card = $to->card();
        $day = date_text($this->return->paymentRefunds->max('completed_at') ?? $this->return->refunded_at ?? $this->return->updated_at, 'day');
        $words = ['card' => $card, 'cardSuffix' => tr_suffix((string) $card, 'dative'), 'date' => $day, 'suffix' => tr_suffix($day)];

        return match (true) {
            $to->total() === 0 => __('Siparişin tutarı daha önce iade edilmişti'),
            $to->storeCredit > 0 => __('Hediye kartı bakiyenize :date:suffix eklendi', $words),
            $to->money === 0 && $to->giftCard > 0 => __('Hediye kartınıza :date:suffix geri yüklendi', $words),
            $card !== null && $this->isPaidOut() => __(':card:cardSuffix :date:suffix iade edildi', $words),
            $card !== null => __(':card:cardSuffix iade ediliyor', $words),
            $to->toCard() && $this->isPaidOut() => __('Kartınıza :date:suffix iade edildi', $words),
            $to->toCard() => __('Kartınıza iade ediliyor'),
            $this->isPaidOut() => __('Banka hesabınıza :date:suffix gönderildi', $words),
            default => __('Banka hesabınıza gönderiliyor', $words),
        };
    }

    /** When it arrived and by when the check ends (not promised once that day is over), then the money or the exchange. */
    private function inspectionText(): HtmlString
    {
        $arrived = date_text($this->return->received_at ?? $this->return->updated_at, 'day');
        $end = date_text($this->inspectBy(), 'day');
        $exchange = $this->return->resolution === ReturnResolution::Exchange;
        $words = ['arrived' => $arrived.tr_suffix($arrived), 'date' => $end, 'suffix' => tr_suffix($end)];

        return tagged(match (true) {
            $this->inspectBy()->endOfDay()->isPast() && $exchange => __('Ürününüz :arrived bize ulaştı, kontrolü sürüyor. Bitince değişim ürününüz kargoya verilir.', $words),
            $this->inspectBy()->endOfDay()->isPast() => __('Ürününüz :arrived bize ulaştı, kontrolü sürüyor. Bitince paranız iade edilir.', $words),
            $exchange => __('Ürününüz :arrived bize ulaştı. Kontrol en geç <0>:date</0>:suffix biter; ardından değişim ürününüz kargoya verilir.', $words),
            default => __('Ürününüz :arrived bize ulaştı. Kontrol en geç <0>:date</0>:suffix biter; ardından paranız iade edilir.', $words),
        }, ['<strong>']);
    }

    /** “Değişim ürününüz 28 Kasım’da kargoya verildi”. */
    public function exchangedText(): string
    {
        $day = date_text($this->return->refunded_at ?? $this->return->updated_at, 'day');

        return __('Değişim ürününüz :date:suffix kargoya verildi', ['date' => $day, 'suffix' => tr_suffix($day)]);
    }

    /**
     * The order-status panel: icon, tone, title, text.
     *
     * @return array{icon: string, tone: string|null, title: string, text: HtmlString|string}
     */
    public function panel(): array
    {
        $return = $this->return;
        $code = $return->return_code_expires_at !== null ? date_text($return->return_code_expires_at, 'day') : null;

        return match ($return->status) {
            ReturnStatus::Requested, ReturnStatus::InTransit => $return->status === ReturnStatus::Requested || $this->isAwaitingParcel() ? [
                'icon' => $return->return_method === 'pickup' ? 'truck' : 'qr',
                'tone' => null,
                'title' => $this->statusLabel(),
                'text' => $return->return_method === 'pickup'
                    ? __('Kurye 1–2 iş günü içinde teslimat adresinizden alır; saat aralığını kargo firması SMS ile bildirir.')
                    : tagged(__('Kodu <0>:date</0>:suffix kadar :carrier şubesinde okutun; etiket ve koli bandı gerekmez.', [
                        'date' => (string) $code,
                        'suffix' => tr_suffix((string) $code, 'dative'),
                        'carrier' => $this->carrierName(),
                    ]), ['<strong>']),
            ] : [
                'icon' => 'truck',
                'tone' => null,
                'title' => $return->status->label(),
                'text' => __('Paketiniz yolda. Bize ulaşınca en geç :days iş günü içinde kontrol ederiz.', ['days' => self::INSPECT_DAYS]),
            ],
            ReturnStatus::Inspecting => [
                'icon' => 'search',
                'tone' => null,
                'title' => $return->status->label(),
                'text' => $this->inspectionText(),
            ],
            ReturnStatus::Exchanged => [
                'icon' => 'truck',
                'tone' => 'success',
                'title' => $return->status->label(),
                'text' => $this->exchangedText().'.',
            ],
            ReturnStatus::Refunded => [
                'icon' => $this->isPaidOut() ? 'check' : 'clock',
                'tone' => $this->isPaidOut() ? 'success' : null,
                'title' => $this->statusLabel(),
                'text' => $this->refundedText().'.'.($this->destination()->money > 0 && $this->destination()->toCard() ? ' '.__('Ekstreye yansıması bankanıza göre 2–10 iş günü sürebilir.') : ''),
            ],
            ReturnStatus::Rejected => [
                'icon' => 'close',
                'tone' => 'danger',
                'title' => $return->status->label(),
                'text' => filled($return->reject_reason) ? (string) $return->reject_reason : __('Talebiniz kabul edilmedi; ayrıntılar e-postanızda.'),
            ],
            ReturnStatus::Cancelled => [
                'icon' => 'close',
                'tone' => null,
                'title' => $return->status->label(),
                'text' => __('Talep geri çekildi.'),
            ],
        };
    }

    /**
     * The movements (x-timeline), oldest first; the step under way is current.
     *
     * @return list<array{title: string, meta: string, state: string|null}>
     */
    public function timeline(): array
    {
        $return = $this->return;
        $stage = $this->stage() ?? 0;
        $at = fn ($date): string => date_text($date, 'day').', '.time_text($date);
        $items = [[
            'title' => __('Talep Alındı'),
            'meta' => $at($return->created_at),
            'state' => 'complete',
        ]];

        if ($this->isAwaitingParcel()) {
            $items[] = ['title' => __('Onaylandı'), 'meta' => $this->carrierName(), 'state' => 'complete'];
        }

        if ($stage >= 1 && ! $this->isAwaitingParcel()) {
            $items[] = ['title' => __('Kargoya Verildi'), 'meta' => $this->carrierName(), 'state' => 'complete'];
        } elseif ($this->stage() !== null) {
            $items[] = ['title' => __('Kargoya Verilecek'), 'meta' => $return->return_code_expires_at ? __('En geç :date', ['date' => date_text($return->return_code_expires_at, 'day')]) : $this->carrierName(), 'state' => 'current'];
        }

        if ($return->received_at !== null) {
            $items[] = ['title' => __('Bize Ulaştı'), 'meta' => $at($return->received_at).' · '.__('Atölye'), 'state' => 'complete'];
        }

        if ($stage === 2) {
            $items[] = ['title' => __('Kontrol Ediliyor'), 'meta' => __('En geç :date', ['date' => date_text($this->inspectBy(), 'day')]), 'state' => 'current'];
        }

        if ($return->refunded_at !== null) {
            $items[] = match (true) {
                $return->status === ReturnStatus::Exchanged => ['title' => __('Değişim Kargoya Verildi'), 'meta' => $at($return->refunded_at), 'state' => 'complete'],
                $this->isPaidOut() => ['title' => __('Para İadesi Yapıldı'), 'meta' => $at($return->paymentRefunds->max('completed_at') ?? $return->refunded_at), 'state' => 'complete'],
                default => ['title' => __('Para İadesi Gönderiliyor'), 'meta' => __('En geç :date', ['date' => date_text($this->refundBy(), 'day')]), 'state' => 'current'],
            };
        }

        if ($return->status === ReturnStatus::Rejected) {
            $items[] = ['title' => __('Kabul Edilmedi'), 'meta' => $at($return->updated_at), 'state' => 'problem'];
        }

        return $items;
    }

    public function carrierName(): string
    {
        return (string) (config('shop.carriers.'.($this->return->carrier ?? ReturnRequestService::DEFAULT_CARRIER)) ?? __('Kargo'));
    }

    /**
     * The drop-off code is still to be used: the parcel has not arrived and
     * the code's days are not over. The carrier does not tell us when it is
     * dropped off.
     */
    public function codeUsable(): bool
    {
        $expires = $this->return->return_code_expires_at;

        return in_array($this->return->status, [ReturnStatus::Requested, ReturnStatus::InTransit], true)
            && filled($this->return->return_code)
            && ($expires === null || CarbonImmutable::parse($expires)->endOfDay()->isFuture());
    }

    /** The team approved it; the customer hands the parcel over while the code is valid. */
    private function isAwaitingParcel(): bool
    {
        return $this->return->status === ReturnStatus::InTransit && $this->codeUsable();
    }
}
