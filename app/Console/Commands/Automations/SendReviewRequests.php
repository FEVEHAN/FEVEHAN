<?php

namespace App\Console\Commands\Automations;

use App\Domain\Notifications\AutomationSettings;
use App\Domain\Notifications\Notifier;
use App\Enums\NotificationStatus;
use App\Enums\OrderStatus;
use App\Enums\ProductType;
use App\Mail\DeliveredReview;
use App\Mail\ReviewReminder;
use App\Models\NotificationLog;
use App\Models\Order;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Ürün Yorumları (40-automations.md), hourly: delivered-review
 * request_delay days after delivery, review-reminder reminder_delay days
 * after the request, once, only while the order has no review. An order
 * of gift cards alone has nothing to review. A missed run catches up
 * within window_days.
 */
#[Signature('automations:review-requests')]
#[Description('Send the review requests (3 days after delivery) and the one reminder (7 days after the request)')]
class SendReviewRequests extends Command
{
    public function handle(AutomationSettings $settings, Notifier $notifier): int
    {
        if (! $settings->enabled('reviews')) {
            $this->components->info('Review requests are switched off.');

            return self::SUCCESS;
        }

        $window = max(1, $settings->integer('reviews', 'window_days', 7));
        $requestDue = now()->subDays($settings->integer('reviews', 'request_delay', 3));
        $requests = 0;

        Order::query()
            ->with(['user', 'items.product'])
            ->where('status', OrderStatus::Delivered)
            ->whereBetween('delivered_at', [$requestDue->copy()->subDays($window), $requestDue])
            ->whereDoesntHave('reviews')
            ->whereHas('items.product', fn (Builder $query) => $query->whereNotIn('type', [ProductType::GiftCard, ProductType::EventTicket]))
            ->chunkById(100, function ($orders) use ($notifier, &$requests): void {
                foreach ($orders as $order) {
                    $log = $notifier->send('delivered-review', (string) $order->email, new DeliveredReview($order), $order->user, 'delivered-review:'.$order->number);
                    $requests += (int) Notifier::queued($log);
                }
            });

        $reminders = 0;

        if ($settings->enabled('reviews', 'reminder')) {
            $reminderDue = now()->subDays($settings->integer('reviews', 'reminder_delay', 7));

            NotificationLog::query()
                ->where('template', 'delivered-review')
                ->whereIn('status', [NotificationStatus::Queued, NotificationStatus::Sent])
                ->whereBetween('created_at', [$reminderDue->copy()->subDays($window), $reminderDue])
                ->chunkById(100, function ($logs) use ($notifier, &$reminders): void {
                    $orders = Order::query()
                        ->with(['user', 'items.product'])
                        ->withExists('reviews')
                        ->whereIn('number', $logs->map(fn (NotificationLog $log): string => Str::after($log->event_key, 'delivered-review:')))
                        ->get();

                    foreach ($orders as $order) {
                        if ($order->reviews_exists || $order->status !== OrderStatus::Delivered) {
                            continue;
                        }

                        $log = $notifier->send('review-reminder', (string) $order->email, new ReviewReminder($order), $order->user, 'review-reminder:'.$order->number);
                        $reminders += (int) Notifier::queued($log);
                    }
                });
        }

        $this->components->info("Reviews: {$requests} requests, {$reminders} reminders queued.");

        return self::SUCCESS;
    }
}
