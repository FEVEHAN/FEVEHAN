<?php

namespace App\Domain\Notifications\Automations;

use App\Domain\Notifications\AutomationSettings;
use App\Domain\Notifications\MessagePreferences;
use App\Domain\Notifications\Notifier;
use App\Mail\FavouritesUpdate;
use App\Models\StockAlert;
use App\Models\Wishlist;
use App\Models\WishlistItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * Favori Bildirimi (40-automations.md): a member's favourites are watched.
 * One that is cheaper than when it was saved, or can be bought again after
 * it was sold out, goes into one e-mail a day at most (the daily scan),
 * each for its own switch (Favorilerim › Size Haber Verelim, İletişim
 * Tercihlerim). A price is told once; again only when it falls below the
 * price told. Commercial (consent, limits: Notifier): what a limit held
 * back goes the next day.
 *
 * State on the favourite: unavailable_at (sold out or not on sale yet,
 * since when) and alerted_price (the price the customer was told).
 */
class FavouriteAlerts
{
    public function __construct(
        private AutomationSettings $settings,
        private Notifier $notifier,
    ) {}

    /** The scan: returns how many members were written to. */
    public function run(): int
    {
        if (! $this->settings->enabled('favourites')) {
            return 0;
        }

        $sent = 0;

        Wishlist::query()
            ->with(['user', 'items.product.variants', 'items.variant'])
            ->whereHas('items')
            ->whereHas('user', fn (Builder $query) => $query->whereNull('deletion_requested_at'))
            ->chunkById(100, function (EloquentCollection $wishlists) use (&$sent): void {
                foreach ($wishlists as $wishlist) {
                    $sent += (int) $this->tell($wishlist);
                }
            });

        return $sent;
    }

    private function tell(Wishlist $wishlist): bool
    {
        $user = $wishlist->user;
        $wants = MessagePreferences::ofMember($user);
        $reachable = $this->notifier->hasMarketingConsent($user->email, $user);
        $restocked = new EloquentCollection;
        $cheaper = new EloquentCollection;

        foreach ($wishlist->items as $item) {
            if (! $item->isBuyable()) {
                $item->forceFill(['unavailable_at' => $item->unavailable_at ?? now()])->save();

                continue;
            }

            /* Back at the price it was saved at: the next fall is news again. */
            if ($item->price_drop === 0 && $item->alerted_price !== null) {
                $item->forceFill(['alerted_price' => null])->save();
            }

            $isBack = $item->unavailable_at !== null;

            if ($isBack && $reachable && $wants['back_in_stock'] && ! $this->toldByStockAlert($item, $user->email)) {
                $restocked->push($item);

                continue;
            }

            if ($isBack) {
                $item->forceFill(['unavailable_at' => null])->save();
            }

            if ($reachable && $wants['price_drop'] && $item->price_drop > 0 && ($item->alerted_price === null || $item->currentPrice() < $item->alerted_price)) {
                $cheaper->push($item);
            }
        }

        if ($restocked->isEmpty() && $cheaper->isEmpty()) {
            return false;
        }

        $log = $this->notifier->send(
            'favourites-update',
            $user->email,
            new FavouritesUpdate($user, $cheaper, $restocked),
            $user,
            'favourites-update:'.$user->id.':'.now()->toDateString(),
        );

        if (! Notifier::queued($log)) {
            return false;
        }

        foreach ($restocked->concat($cheaper) as $item) {
            $item->forceFill([
                'unavailable_at' => null,
                'alerted_price' => $item->price_drop > 0 ? $item->currentPrice() : null,
            ])->save();
        }

        return true;
    }

    /** “Gelince Haber Ver” already told them about this restock. */
    private function toldByStockAlert(WishlistItem $item, string $email): bool
    {
        return StockAlert::query()
            ->where('product_id', $item->product_id)
            ->where('email', $email)
            ->where('notified_at', '>=', $item->unavailable_at)
            ->exists();
    }
}
