<?php

namespace App\Console\Commands;

use App\Enums\Availability;
use App\Models\Product;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * An announced or pre-order product goes on sale by itself at 09:00 on its
 * available_at date (40-automations.md). Runs every 15 minutes, so a missed
 * run catches up; the people waiting are told by automations:back-in-stock.
 */
#[Signature('products:release')]
#[Description('Put the announced and pre-order products whose date has come on sale')]
class ReleaseProducts extends Command
{
    /** The hour of the day a product goes on sale (Europe/Istanbul). */
    public const HOUR = 9;

    public function handle(): int
    {
        $through = now()->hour >= self::HOUR ? today() : today()->subDay();
        $released = 0;

        Product::query()
            ->whereIn('availability', [Availability::Upcoming, Availability::Preorder])
            ->whereDate('available_at', '<=', $through)
            ->get()
            ->each(function (Product $product) use (&$released): void {
                $product->update(['availability' => Availability::Available]);
                $released++;
            });

        $this->components->info("Released: {$released} products on sale.");

        return self::SUCCESS;
    }
}
