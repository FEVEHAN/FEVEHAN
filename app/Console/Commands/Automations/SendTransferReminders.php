<?php

namespace App\Console\Commands\Automations;

use App\Domain\Notifications\AutomationSettings;
use App\Domain\Notifications\Notifier;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Mail\TransferReminder;
use App\Models\Order;
use App\Support\Localization\Locales;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Havale Hatırlatma (40-automations.md), daily at 10:00: a transfer order
 * still waiting for its payment hears days_before its last payment day,
 * by e-mail and SMS. Not when the payment came. A run missed on the day
 * before still reminds on the last day.
 */
#[Signature('automations:transfer-reminders')]
#[Description('Remind transfer orders still awaiting payment the day before their deadline (e-mail and SMS)')]
class SendTransferReminders extends Command
{
    public function handle(AutomationSettings $settings, Notifier $notifier): int
    {
        if (! $settings->enabled('transfer_reminder')) {
            $this->components->info('Transfer reminders are switched off.');

            return self::SUCCESS;
        }

        $until = now()->addDays($settings->integer('transfer_reminder', 'days_before', 1))->endOfDay();
        $sms = $settings->enabled('transfer_reminder', 'sms');
        $sent = 0;

        Order::query()
            ->with('user')
            ->where('payment_method', PaymentMethod::BankTransfer)
            ->where('status', OrderStatus::PendingPayment)
            ->whereNull('paid_at')
            ->where('transfer_due_at', '>', now())
            ->where('transfer_due_at', '<=', $until)
            ->chunkById(100, function ($orders) use ($notifier, $sms, &$sent): void {
                foreach ($orders as $order) {
                    $log = $notifier->send('transfer-reminder', (string) $order->email, new TransferReminder($order), $order->user, 'transfer-reminder:'.$order->number);
                    $sent += (int) Notifier::queued($log);

                    if ($sms) {
                        $notifier->sms('transfer-reminder', $order->phone, $this->smsText($order), $order->user, 'transfer-reminder-sms:'.$order->number);
                    }
                }
            });

        $this->components->info("Transfer reminders: {$sent} queued.");

        return self::SUCCESS;
    }

    private function smsText(Order $order): string
    {
        return Locales::in($order->locale ?? (string) config('app.locale'), fn (): string => Str::ascii(__(':brand: :number numaralı siparişinizin havale ödemesi için son gün :date. Tutar: :amount. Hesap bilgileri e-postanızda.', [
            'brand' => config('shop.brand'),
            'number' => $order->number,
            'date' => date_text($order->transfer_due_at, 'long'),
            'amount' => money($order->payable_amount),
        ])));
    }
}
