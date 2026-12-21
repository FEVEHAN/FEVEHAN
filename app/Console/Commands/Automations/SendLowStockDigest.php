<?php

namespace App\Console\Commands\Automations;

use App\Domain\Notifications\AutomationSettings;
use App\Domain\Notifications\Notifier;
use App\Domain\Notifications\TeamRecipients;
use App\Enums\Availability;
use App\Enums\ProductStatus;
use App\Mail\LowStockAlert;
use App\Models\ProductVariant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Düşük Stok Uyarısı (40-automations.md), daily at 09:00: one digest to
 * the team of every counted size of a product on sale at or under its
 * critical level (its own low_stock_threshold, else the setting's
 * threshold), sold-out ones included; nothing when there is none.
 */
#[Signature('automations:low-stock')]
#[Description('E-mail the team the daily digest of sizes under their critical stock level')]
class SendLowStockDigest extends Command
{
    public function handle(AutomationSettings $settings, Notifier $notifier, TeamRecipients $team): int
    {
        if (! $settings->enabled('low_stock')) {
            $this->components->info('The low-stock digest is switched off.');

            return self::SUCCESS;
        }

        $threshold = $settings->integer('low_stock', 'threshold', (int) config('shop.low_stock_threshold', 5));

        $variants = ProductVariant::query()
            ->with('product')
            ->whereNotNull('stock')
            ->whereRaw('stock <= coalesce(low_stock_threshold, ?)', [$threshold])
            ->whereHas('product', fn (Builder $query) => $query
                ->where('status', ProductStatus::Active)
                ->where('availability', '!=', Availability::Discontinued))
            ->orderBy('stock')
            ->orderBy('id')
            ->get();

        if ($variants->isEmpty()) {
            $this->components->info('Low stock: nothing under the critical level.');

            return self::SUCCESS;
        }

        $sent = 0;

        foreach ($team->lowStock() as $email) {
            $log = $notifier->send('low-stock-alert', $email, new LowStockAlert($variants, [$email]), null, 'low-stock-alert:'.now()->format('Y-m-d').':'.$email);
            $sent += (int) Notifier::queued($log);
        }

        $this->components->info("Low stock: {$variants->count()} sizes, {$sent} e-mails queued.");

        return self::SUCCESS;
    }
}
