<?php

namespace App\Domain\Notifications\Automations;

use App\Domain\Notifications\AutomationSettings;
use App\Domain\Notifications\Notifier;
use App\Enums\OrderStatus;
use App\Mail\AbandonedCart;
use App\Mail\AbandonedCartReminder;
use App\Models\Cart;
use App\Models\Order;
use App\Models\User;
use App\Support\Localization\Locales;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Terk Edilmiş Sepet (40-automations.md): the checkout learnt the
 * e-mail of a full cart (CheckoutStarted) → first reminder after
 * first_delay minutes, the last one second_delay minutes after the first;
 * a placed order or an emptied cart ends the sequence. Commercial
 * (consent, sending hours, limits: Notifier). One sequence per cart in
 * restart_days: "Bu son hatırlatmadır; bu sepet için başka e-posta
 * göndermeyeceğiz."
 *
 * State on the cart: checkout_started_at (the sequence's clock) and
 * reminded_at (the first reminder).
 */
class AbandonedCarts
{
    public function __construct(
        private AutomationSettings $settings,
        private Notifier $notifier,
    ) {}

    /**
     * CheckoutStarted: start the clock, or restart it while no reminder has
     * gone yet. $locale is the checkout page's language: the cart keeps it,
     * so the reminders reach the customer in the language they shopped in.
     */
    public function start(Cart $cart, ?string $locale = null): void
    {
        if ($locale !== null && Locales::isActive($locale) && $cart->locale !== $locale) {
            $cart->forceFill(['locale' => $locale])->save();
        }

        $startedAt = self::startedAt($cart);
        $remindedAt = $cart->reminded_at;
        $restartAfter = now()->subDays($this->settings->integer('abandoned_cart', 'restart_days', 7));

        if ($startedAt === null || $remindedAt === null || $remindedAt->lessThan($startedAt)) {
            $cart->forceFill(['checkout_started_at' => now(), 'reminded_at' => null])->save();

            return;
        }

        if ($startedAt->lessThan($restartAfter)) {
            $cart->forceFill(['checkout_started_at' => now(), 'reminded_at' => null])->save();
        }
    }

    /** OrderPlaced: the customer's carts leave the sequence. */
    public function stopFor(Order $order): int
    {
        $email = mb_strtolower((string) $order->email);

        return Cart::query()
            ->whereNotNull('checkout_started_at')
            ->where(fn (Builder $query) => $query
                ->when($email !== '', fn (Builder $query) => $query->whereRaw('lower(email) = ?', [$email]))
                ->when($order->user_id !== null, fn (Builder $query) => $query->orWhere('user_id', $order->user_id)))
            ->update(['checkout_started_at' => null, 'reminded_at' => null]);
    }

    /** A sequence still runs for the member (browse-abandonment waits for it). */
    public function pendingFor(User $user): bool
    {
        return Cart::query()
            ->where('user_id', $user->id)
            ->whereNotNull('checkout_started_at')
            ->where('checkout_started_at', '>=', now()->subDays($this->settings->integer('abandoned_cart', 'restart_days', 7)))
            ->whereHas('items')
            ->exists();
    }

    /**
     * The scan (every 10 minutes): due first reminders, then due last ones.
     *
     * @return array{first: int, second: int}
     */
    public function run(): array
    {
        $sent = ['first' => 0, 'second' => 0];

        if (! $this->settings->enabled('abandoned_cart')) {
            return $sent;
        }

        $restartDays = $this->settings->integer('abandoned_cart', 'restart_days', 7);

        Cart::query()
            ->with(['items.variant.product', 'user'])
            ->whereNotNull('checkout_started_at')
            ->where('checkout_started_at', '<=', now()->subMinutes($this->settings->integer('abandoned_cart', 'first_delay', 60)))
            ->where('checkout_started_at', '>=', now()->subDays($restartDays))
            ->where(fn (Builder $query) => $query->whereNull('reminded_at')->orWhereColumn('reminded_at', '<', 'checkout_started_at'))
            ->whereHas('items')
            ->chunkById(100, function ($carts) use (&$sent): void {
                foreach ($carts as $cart) {
                    $sent['first'] += (int) $this->remind($cart, first: true);
                }
            });

        if (! $this->settings->enabled('abandoned_cart', 'second')) {
            return $sent;
        }

        $secondDue = now()->subMinutes($this->settings->integer('abandoned_cart', 'second_delay', 1440));

        Cart::query()
            ->with(['items.variant.product', 'user'])
            ->whereNotNull('checkout_started_at')
            ->whereNotNull('reminded_at')
            ->whereColumn('reminded_at', '>=', 'checkout_started_at')
            ->where('reminded_at', '<=', $secondDue)
            ->where('reminded_at', '>=', $secondDue->copy()->subDays(2))
            ->whereHas('items')
            ->chunkById(100, function ($carts) use (&$sent): void {
                foreach ($carts as $cart) {
                    $sent['second'] += (int) $this->remind($cart, first: false);
                }
            });

        return $sent;
    }

    private function remind(Cart $cart, bool $first): bool
    {
        $startedAt = self::startedAt($cart);
        $email = $cart->email ?: $cart->user?->email;

        if ($startedAt === null || blank($email)) {
            return false;
        }

        if ($this->orderedSince($cart, (string) $email, $startedAt)) {
            $cart->forceFill(['checkout_started_at' => null, 'reminded_at' => null])->save();

            return false;
        }

        $template = $first ? 'abandoned-cart' : 'abandoned-cart-reminder';
        $mail = $first ? new AbandonedCart($cart) : new AbandonedCartReminder($cart);

        $log = $this->notifier->send($template, (string) $email, $mail, $cart->user, $template.':'.$cart->id.':'.$startedAt->getTimestamp());

        if ($first) {
            $cart->forceFill(['reminded_at' => now()])->save();
        }

        return Notifier::queued($log);
    }

    private function orderedSince(Cart $cart, string $email, CarbonInterface $since): bool
    {
        return Order::query()
            ->where('placed_at', '>=', $since)
            ->where('status', '!=', OrderStatus::Cancelled)
            ->where(fn (Builder $query) => $query
                ->whereRaw('lower(email) = ?', [mb_strtolower($email)])
                ->when($cart->user_id !== null, fn (Builder $query) => $query->orWhere('user_id', $cart->user_id)))
            ->exists();
    }

    /** checkout_started_at as a date (the column has no cast on the model). */
    public static function startedAt(Cart $cart): ?CarbonInterface
    {
        $value = $cart->getAttribute('checkout_started_at');

        return $value === null ? null : Carbon::parse($value);
    }
}
