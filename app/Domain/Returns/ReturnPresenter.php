<?php

namespace App\Domain\Returns;

use App\Enums\ReturnResolution;
use App\Enums\ReturnStatus;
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

    /** Days the refund takes at most after the check (Mesafeli Sözleşmeler Yönetmeliği: 14). */
    public const REFUND_DAYS = 14;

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

    /** The latest day the money is back. */
    public function refundBy(): CarbonImmutable
    {
        return $this->inspectBy()->addDays(self::REFUND_DAYS);
    }

    /** The card the money goes back to (“Visa •••• 4242”); null for the gift card balance or another method. */
    public function refundCard(): ?string
    {
        return $this->return->refund_to === 'store_credit' ? null : (new OrderPresenter($this->return->order))->cardName();
    }

    /** The note under the refund: where the money goes and how long the bank takes. */
    public function refundNote(): string
    {
        $card = $this->refundCard();

        return match (true) {
            $this->return->refund_to === 'store_credit' => __('Hediye kartı bakiyenize; kontrol biter bitmez hesabınızda.'),
            $card !== null => __(':card:suffix. Ekstreye yansıması bankanıza göre 2–10 iş günü sürebilir.', ['card' => $card, 'suffix' => tr_suffix($card, 'dative')]),
            default => __('Ödediğiniz yönteme. Hesabınıza yansıması bankanıza göre 2–10 iş günü sürebilir.'),
        };
    }

    /** A reason as the line says it: “Kokuyu beğenmedim”. */
    public static function reasonText(?string $reason): ?string
    {
        if ($reason === null || ! isset(ReturnRequest::REASONS[$reason])) {
            return null;
        }

        $label = __(ReturnRequest::REASONS[$reason]);

        return mb_substr($label, 0, 1).(app()->getLocale() === 'tr' ? tr_lower(mb_substr($label, 1)) : mb_strtolower(mb_substr($label, 1)));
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
            default => $return->resolution === ReturnResolution::Exchange
                ? __('Kontrolden sonra değişim ürününüz gönderilir')
                : __('Para iadesi en geç :date', ['date' => date_text($this->refundBy(), 'day')]),
        };
    }

    /** “Visa •••• 4242’ye 28 Kasım’da iade edildi”. */
    public function refundedText(): string
    {
        $card = $this->refundCard();
        $day = date_text($this->return->refunded_at ?? $this->return->updated_at, 'day');

        return match (true) {
            $this->return->refund_to === 'store_credit' => __('Hediye kartı bakiyenize :date:suffix eklendi', ['date' => $day, 'suffix' => tr_suffix($day)]),
            $card !== null => __(':card:cardSuffix :date:suffix iade edildi', ['card' => $card, 'cardSuffix' => tr_suffix($card, 'dative'), 'date' => $day, 'suffix' => tr_suffix($day)]),
            default => __(':date:suffix iade edildi', ['date' => $day, 'suffix' => tr_suffix($day)]),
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
            ReturnStatus::Requested => [
                'icon' => 'qr',
                'tone' => null,
                'title' => $return->status->label(),
                'text' => $return->return_method === 'pickup'
                    ? __('Kurye 1–2 iş günü içinde teslimat adresinizden alır; saat aralığını SMS ile bildiririz.')
                    : tagged(__('Kodu <0>:date</0>:suffix kadar :carrier şubesinde okutun; etiket ve koli bandı gerekmez.', [
                        'date' => (string) $code,
                        'suffix' => tr_suffix((string) $code, 'dative'),
                        'carrier' => $this->carrierName(),
                    ]), ['<strong>']),
            ],
            ReturnStatus::InTransit => [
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
                'icon' => 'check',
                'tone' => 'success',
                'title' => $return->status->label(),
                'text' => $this->refundedText().'. '.__('Ekstreye yansıması bankanıza göre 2–10 iş günü sürebilir.'),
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

        if ($stage >= 1) {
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
            $items[] = ['title' => $return->status === ReturnStatus::Exchanged ? __('Değişim Kargoya Verildi') : __('Para İadesi Yapıldı'), 'meta' => $at($return->refunded_at), 'state' => 'complete'];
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

    /** The drop-off code is still to be used (not sent yet, not expired). */
    public function codeUsable(): bool
    {
        $expires = $this->return->return_code_expires_at;

        return $this->return->status === ReturnStatus::Requested
            && filled($this->return->return_code)
            && ($expires === null || CarbonImmutable::parse($expires)->endOfDay()->isFuture());
    }
}
