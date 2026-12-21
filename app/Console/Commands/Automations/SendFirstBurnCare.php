<?php

namespace App\Console\Commands\Automations;

use App\Domain\Notifications\AutomationSettings;
use App\Domain\Notifications\Notifier;
use App\Enums\NotificationStatus;
use App\Enums\OrderStatus;
use App\Mail\FirstBurnCare;
use App\Models\NotificationLog;
use App\Models\Order;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * İlk Yakış Önerisi (40-automations.md), daily at 10:00: orders delivered
 * `delay` days ago ("dün size ulaştı") with a product of the chosen
 * groups (candles by default); a customer hears it at most once in
 * cooldown_days. Not commercial (the product bought).
 */
#[Signature('automations:first-burn-care')]
#[Description('Send the first-burn tip the day after a candle order was delivered (once in 90 days per customer)')]
class SendFirstBurnCare extends Command
{
    public function handle(AutomationSettings $settings, Notifier $notifier): int
    {
        if (! $settings->enabled('first_burn')) {
            $this->components->info('First-burn tips are switched off.');

            return self::SUCCESS;
        }

        $day = now()->subDays($settings->integer('first_burn', 'delay', 1));
        $types = $settings->list('first_burn', 'product_types');
        $cooldown = $settings->integer('first_burn', 'cooldown_days', 90);
        $sent = 0;

        Order::query()
            ->with(['user', 'items.product'])
            ->whereIn('status', [OrderStatus::Delivered, OrderStatus::PartiallyReturned])
            ->whereBetween('delivered_at', [$day->copy()->startOfDay(), $day->copy()->endOfDay()])
            ->whereHas('items.product', fn (Builder $query) => $query->whereIn('type', $types))
            ->chunkById(100, function ($orders) use ($notifier, $cooldown, &$sent): void {
                foreach ($orders as $order) {
                    $email = mb_strtolower((string) $order->email);

                    $recent = NotificationLog::query()
                        ->where('template', 'first-burn-care')
                        ->where(fn (Builder $query) => $query->where('email', $email)
                            ->when($order->user_id !== null, fn (Builder $query) => $query->orWhere('user_id', $order->user_id)))
                        ->whereIn('status', [NotificationStatus::Queued, NotificationStatus::Sent])
                        ->where('created_at', '>=', now()->subDays($cooldown))
                        ->exists();

                    if ($recent) {
                        continue;
                    }

                    $log = $notifier->send('first-burn-care', $email, new FirstBurnCare($order), $order->user, 'first-burn-care:'.$order->number);
                    $sent += (int) Notifier::queued($log);
                }
            });

        $this->components->info("First-burn tips: {$sent} queued.");

        return self::SUCCESS;
    }
}
