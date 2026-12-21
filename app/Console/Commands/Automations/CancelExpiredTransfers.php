<?php

namespace App\Console\Commands\Automations;

use App\Domain\Notifications\AutomationSettings;
use App\Domain\Orders\OrderStatusTransitions;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\Order;
use DomainException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Havale Ödeme Kontrol (40-automations.md), every 15 minutes: a transfer
 * order whose last payment moment (transfer_due_at, 23:59 of the last
 * day) passed unpaid is cancelled through OrderStatusTransitions::cancel
 * (stock back, coupon and gift card reverted; OrderCancelled with reason
 * transfer_expired → e-mail transfer-cancelled, points follow the event).
 */
#[Signature('automations:expire-transfers')]
#[Description('Cancel transfer orders whose payment deadline passed unpaid and put their stock back')]
class CancelExpiredTransfers extends Command
{
    public function handle(AutomationSettings $settings, OrderStatusTransitions $transitions): int
    {
        if (! $settings->enabled('transfer_check', 'auto_cancel')) {
            $this->components->info('Automatic cancellation of unpaid transfers is switched off.');

            return self::SUCCESS;
        }

        $cancelled = 0;
        $note = OrderStatusTransitions::CANCEL_REASONS['transfer_expired'];

        Order::query()
            ->where('payment_method', PaymentMethod::BankTransfer)
            ->where('status', OrderStatus::PendingPayment)
            ->whereNull('paid_at')
            ->whereNotNull('transfer_due_at')
            ->where('transfer_due_at', '<', now())
            ->chunkById(50, function ($orders) use ($transitions, $note, &$cancelled): void {
                foreach ($orders as $order) {
                    try {
                        $transitions->cancel($order, 'transfer_expired', $note);
                        $cancelled++;
                    } catch (DomainException $exception) {
                        $this->components->warn("{$order->number}: {$exception->getMessage()}");
                    }
                }
            });

        $this->components->info("Expired transfers: {$cancelled} orders cancelled.");

        return self::SUCCESS;
    }
}
