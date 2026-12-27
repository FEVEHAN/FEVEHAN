<?php

namespace App\Domain\Payments;

use App\Enums\PaymentRefundStatus;
use App\Events\PaymentRefundWaiting;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\ReturnRequest;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends the money of a refund (docs/30-operations/30-payments-shipping.md
 * › Para iadesi). The order's own books are written first, in one
 * transaction; the money moves after it commits, so a provider that is
 * down never undoes a cancellation, and nothing is sent for a change that
 * did not happen:
 *
 * - a card payment: its provider is asked at once. A refusal, or no
 *   answer, leaves the refund open; the team is told and tries again, or
 *   refunds it in the provider's own panel and marks it as sent. It is
 *   never repeated by itself: a request that timed out may have gone
 *   through.
 * - a transfer or cash at the door: the team makes the transfer and marks
 *   it as sent.
 */
class PaymentRefunds
{
    public function __construct(private PaymentManager $payments) {}

    /** Writes the refund of a payment; the money leaves once the change around it is saved. */
    public function open(Payment $payment, int $amount, ?ReturnRequest $return = null): PaymentRefund
    {
        $refund = PaymentRefund::query()->create(['payment_id' => $payment->getKey(), 'return_id' => $return?->getKey(), 'amount' => $amount]);
        $refund->setRelation('payment', $payment);

        DB::afterCommit(function () use ($refund): void {
            $refund->isAutomatic() ? $this->send($refund) : PaymentRefundWaiting::dispatch($refund);
        });

        return $refund;
    }

    /**
     * Asks the provider for a refund that is still open. When it sent only
     * a part, that part is kept as its own finished refund and the rest
     * stays open. by: the team member who asked again.
     */
    public function send(PaymentRefund $refund, ?User $by = null): PaymentRefund
    {
        $refund = DB::transaction(function () use ($refund): PaymentRefund {
            $refund = PaymentRefund::query()->whereKey($refund->getKey())->lockForUpdate()->firstOrFail();

            if ($refund->status !== PaymentRefundStatus::Done) {
                $refund->forceFill(['status' => PaymentRefundStatus::Pending, 'attempts' => $refund->attempts + 1, 'error' => null])->save();
            }

            return $refund;
        });

        if ($refund->status === PaymentRefundStatus::Done) {
            return $refund;
        }

        try {
            $result = $this->payments->gateway($refund->payment->provider)->refund($refund->payment, $refund->amount);
        } catch (Throwable $exception) {
            report($exception);
            $result = new RefundResult(false, 0, error: RefundResult::NO_ANSWER);
        }

        if ($result->successful) {
            $refund->forceFill([
                'status' => PaymentRefundStatus::Done,
                'reference' => $result->reference !== null ? Str::limit($result->reference, 100, '') : null,
                'parts' => $result->parts === [] ? null : $result->parts,
                'completed_at' => now(),
            ])->save();
            $this->note($refund, __('Para iadesi karta gönderildi: :amount.', ['amount' => money($refund->amount)]), $by);

            return $refund;
        }

        DB::transaction(function () use ($refund, $result): void {
            if ($result->refunded > 0) {
                PaymentRefund::query()->create([
                    'payment_id' => $refund->payment_id,
                    'return_id' => $refund->return_id,
                    'amount' => $result->refunded,
                    'status' => PaymentRefundStatus::Done,
                    'reference' => $result->reference !== null ? Str::limit($result->reference, 100, '') : null,
                    'parts' => $result->parts === [] ? null : $result->parts,
                    'attempts' => 1,
                    'completed_at' => now(),
                ]);
            }

            $refund->forceFill([
                'amount' => $refund->amount - $result->refunded,
                'status' => PaymentRefundStatus::Failed,
                'error' => Str::limit((string) $result->error, 250, '') ?: null,
            ])->save();
        });
        $this->note($refund, __('Para iadesi yeniden denendi, gönderilemedi: :amount.', ['amount' => money($refund->amount)]), $by);

        PaymentRefundWaiting::dispatch($refund);

        return $refund;
    }

    /** The team sent it: a bank transfer, or a card refund made in the provider's own panel. */
    public function markSent(PaymentRefund $refund, ?string $reference, User $by): PaymentRefund
    {
        return DB::transaction(function () use ($refund, $reference, $by): PaymentRefund {
            $refund = PaymentRefund::query()->whereKey($refund->getKey())->lockForUpdate()->firstOrFail();

            if ($refund->status === PaymentRefundStatus::Done) {
                throw new DomainException(__('Bu para iadesi zaten gönderilmiş.'));
            }

            $refund->forceFill([
                'status' => PaymentRefundStatus::Done,
                'reference' => filled($reference) ? Str::limit(trim((string) $reference), 100, '') : $refund->reference,
                'user_id' => $by->getKey(),
                'completed_at' => now(),
            ])->save();
            $this->note($refund, filled($reference)
                ? __('Para iadesi gönderildi olarak işaretlendi: :amount, referans :reference.', ['amount' => money($refund->amount), 'reference' => $refund->reference])
                : __('Para iadesi gönderildi olarak işaretlendi: :amount.', ['amount' => money($refund->amount)]), $by);

            return $refund;
        });
    }

    /** A line in the order's notes for the team, when one of them made the move. */
    private function note(PaymentRefund $refund, string $body, ?User $by): void
    {
        if ($by !== null) {
            $refund->payment->order?->adminNotes()->create(['user_id' => $by->getKey(), 'body' => $body]);
        }
    }
}
