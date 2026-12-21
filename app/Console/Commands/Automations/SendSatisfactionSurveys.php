<?php

namespace App\Console\Commands\Automations;

use App\Domain\Notifications\AutomationSettings;
use App\Domain\Notifications\Notifier;
use App\Enums\NotificationStatus;
use App\Enums\OrderStatus;
use App\Mail\SatisfactionSurvey;
use App\Models\NotificationLog;
use App\Models\Order;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Memnuniyet Sorusu (40-automations.md), daily: one NPS question delay
 * days after a delivery, to customers with marketing consent, at most once
 * in cooldown_days for one address. An order with a return is not asked.
 */
#[Signature('automations:satisfaction-survey')]
#[Description('Send the NPS question (21 days after delivery, once a year per customer)')]
class SendSatisfactionSurveys extends Command
{
    public function handle(AutomationSettings $settings, Notifier $notifier): int
    {
        if (! $settings->enabled('satisfaction')) {
            $this->components->info('The satisfaction question is switched off.');

            return self::SUCCESS;
        }

        $day = now()->subDays($settings->integer('satisfaction', 'delay', 21));
        $cooldown = $settings->integer('satisfaction', 'cooldown_days', 365);
        $sent = 0;

        Order::query()
            ->with('user')
            ->where('status', OrderStatus::Delivered)
            ->whereBetween('delivered_at', [$day->copy()->startOfDay(), $day->copy()->endOfDay()])
            ->whereDoesntHave('returns')
            ->chunkById(100, function ($orders) use ($notifier, $cooldown, &$sent): void {
                foreach ($orders as $order) {
                    $email = mb_strtolower((string) $order->email);

                    $asked = NotificationLog::query()
                        ->where('template', 'satisfaction-survey')
                        ->where('email', $email)
                        ->whereIn('status', [NotificationStatus::Queued, NotificationStatus::Sent])
                        ->where('created_at', '>=', now()->subDays($cooldown))
                        ->exists();

                    if ($asked) {
                        continue;
                    }

                    $log = $notifier->send('satisfaction-survey', $email, new SatisfactionSurvey($order), $order->user, 'satisfaction-survey:'.$order->number);
                    $sent += (int) Notifier::queued($log);
                }
            });

        $this->components->info("Satisfaction questions: {$sent} queued.");

        return self::SUCCESS;
    }
}
