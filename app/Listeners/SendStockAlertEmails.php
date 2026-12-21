<?php

namespace App\Listeners;

use App\Domain\Notifications\Automations\BackInStockAlerts;
use App\Domain\Notifications\AutomationSettings;
use App\Domain\Notifications\Notifier;
use App\Domain\Notifications\TeamRecipients;
use App\Events\StockAlertRegistered;
use App\Events\StockDepleted;
use App\Events\StockReplenished;
use App\Mail\LowStockAlert;
use App\Mail\StockAlertRegistered as StockAlertRegisteredMail;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/**
 * Tekrar Stokta and Düşük Stok Uyarısı (40-automations.md): the alert's
 * confirmation, the first wave when a size is back, and (when switched
 * on) the team's instant notice when a size sells out.
 */
#[DeleteWhenMissingModels]
class SendStockAlertEmails implements ShouldQueueAfterCommit
{
    public function __construct(
        private Notifier $notifier,
        private BackInStockAlerts $backInStock,
        private AutomationSettings $settings,
        private TeamRecipients $team,
    ) {}

    public function handleStockAlertRegistered(StockAlertRegistered $event): void
    {
        $alert = $event->stockAlert;

        $this->notifier->send('stock-alert-registered', $alert->email, new StockAlertRegisteredMail($alert), $alert->user, 'stock-alert-registered:'.$alert->id);
    }

    public function handleStockReplenished(StockReplenished $event): void
    {
        $this->backInStock->replenished($event->variant);
    }

    public function handleStockDepleted(StockDepleted $event): void
    {
        if (! $this->settings->enabled('low_stock') || ! $this->settings->enabled('low_stock', 'instant')) {
            return;
        }

        $variant = $event->variant->loadMissing('product');

        foreach ($this->team->lowStock() as $email) {
            $this->notifier->send(
                'low-stock-alert',
                $email,
                new LowStockAlert(collect([$variant]), [$email]),
                null,
                'low-stock-alert:sold-out:'.$variant->id.':'.now()->format('Ymd').':'.$email,
            );
        }
    }
}
