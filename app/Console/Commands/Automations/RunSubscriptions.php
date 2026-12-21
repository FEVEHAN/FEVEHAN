<?php

namespace App\Console\Commands\Automations;

use App\Domain\Notifications\AutomationSettings;
use App\Domain\Subscriptions\SubscriptionRun;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Abonelik (40-automations.md), daily at 08:00: the deliveries due tomorrow
 * are ordered and the saved card charged; pauses that ended start again; a
 * charge refused for three days pauses the subscription.
 */
#[Signature('subscriptions:run')]
#[Description('Bill the subscription deliveries due, resume ended pauses and pause the unpaid')]
class RunSubscriptions extends Command
{
    public function handle(AutomationSettings $settings, SubscriptionRun $run): int
    {
        if (! $settings->enabled('subscription', 'billing')) {
            $this->components->info('Subscription billing is switched off.');

            return self::SUCCESS;
        }

        $result = $run->handle();

        $this->components->info(sprintf(
            'Subscriptions: %d billed, %d refused, %d waiting for stock, %d resumed, %d paused for an unpaid delivery.',
            $result['paid'], $result['failed'], $result['waiting'], $result['resumed'], $result['paused'],
        ));

        return self::SUCCESS;
    }
}
