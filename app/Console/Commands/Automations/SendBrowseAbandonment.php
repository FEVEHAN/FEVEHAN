<?php

namespace App\Console\Commands\Automations;

use App\Domain\Notifications\Automations\AbandonedCarts;
use App\Domain\Notifications\AutomationSettings;
use App\Domain\Notifications\Notifier;
use App\Enums\NotificationStatus;
use App\Enums\OrderStatus;
use App\Mail\BrowseAbandonment;
use App\Models\CartItem;
use App\Models\NotificationLog;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductView;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Baktığınız Ürün (40-automations.md), hourly: a signed-in member looked
 * at one product `views` times within window_days, the last time
 * delay_hours ago (up to a day more for a missed run), did not put it in
 * the cart and did not buy it. One e-mail per member in cooldown_days
 * (the most-viewed product); none while an abandoned-cart sequence runs.
 * Commercial: e-mail consent (Notifier). The rule's second consent, the
 * personalisation (marketing cookie) choice, is kept in the browser
 * (localStorage "cookie-consent"); only views recorded under it may
 * count here (App\Domain\Product\RecentlyViewed).
 */
#[Signature('automations:browse-abandonment')]
#[Description('E-mail members about a product they looked at three times this week without buying it (consent only)')]
class SendBrowseAbandonment extends Command
{
    public function handle(AutomationSettings $settings, Notifier $notifier, AbandonedCarts $carts): int
    {
        if (! $settings->enabled('browse')) {
            $this->components->info('Browse-abandonment e-mails are switched off.');

            return self::SUCCESS;
        }

        $windowStart = now()->subDays($settings->integer('browse', 'window_days', 7));
        $lastViewDue = now()->subHours($settings->integer('browse', 'delay_hours', 24));
        $cooldown = $settings->integer('browse', 'cooldown_days', 7);
        $sent = 0;

        $candidates = ProductView::query()
            ->whereNotNull('user_id')
            ->where('viewed_at', '>=', $windowStart)
            ->select(['user_id', 'product_id'])
            ->selectRaw('count(*) as views, max(viewed_at) as last_viewed_at')
            ->groupBy('user_id', 'product_id')
            ->havingRaw('count(*) >= ?', [max(1, $settings->integer('browse', 'views', 3))])
            ->havingRaw('max(viewed_at) <= ?', [$lastViewDue->toDateTimeString()])
            ->havingRaw('max(viewed_at) >= ?', [$lastViewDue->copy()->subDay()->toDateTimeString()])
            ->toBase()
            ->get()
            ->sortByDesc('views')
            ->groupBy('user_id');

        foreach ($candidates as $userId => $rows) {
            $user = User::query()->find($userId);

            if ($user === null || $this->recentlySent($user, $cooldown) || $carts->pendingFor($user)) {
                continue;
            }

            foreach ($rows as $row) {
                $product = Product::query()->with(['variants', 'images', 'category'])->visible()->find($row->product_id);

                if ($product === null || ! $product->is_purchasable || $this->inCart($user, $product) || $this->bought($user, $product, $windowStart)) {
                    continue;
                }

                $log = $notifier->send(
                    'browse-abandonment',
                    $user->email,
                    new BrowseAbandonment($user, $product),
                    $user,
                    'browse-abandonment:'.$user->id.':'.$product->id.':'.now()->format('o-W'),
                );
                $sent += (int) Notifier::queued($log);

                break;
            }
        }

        $this->components->info("Browse abandonment: {$sent} e-mails queued.");

        return self::SUCCESS;
    }

    private function recentlySent(User $user, int $days): bool
    {
        return NotificationLog::query()
            ->where('template', 'browse-abandonment')
            ->where('user_id', $user->id)
            ->whereIn('status', [NotificationStatus::Queued, NotificationStatus::Sent])
            ->where('created_at', '>=', now()->subDays($days))
            ->exists();
    }

    private function inCart(User $user, Product $product): bool
    {
        return CartItem::query()
            ->whereHas('cart', fn (Builder $query) => $query->where('user_id', $user->id))
            ->whereHas('variant', fn (Builder $query) => $query->where('product_id', $product->id))
            ->exists();
    }

    private function bought(User $user, Product $product, mixed $since): bool
    {
        return OrderItem::query()
            ->where('product_id', $product->id)
            ->where('quantity', '>', 0)
            ->whereHas('order', fn (Builder $query) => $query
                ->where('user_id', $user->id)
                ->where('placed_at', '>=', $since)
                ->where('status', '!=', OrderStatus::Cancelled))
            ->exists();
    }
}
