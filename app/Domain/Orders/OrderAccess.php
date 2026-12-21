<?php

namespace App\Domain\Orders;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/**
 * Who may see an order's confirmation and payment pages: the browser
 * session that placed it (the order ids it keeps), the signed-in owner,
 * or a signed link (the bank's way back, which carries no session; the
 * payment link sent by the team). Anyone else gets 404, as if the order
 * did not exist.
 */
class OrderAccess
{
    public const SESSION_KEY = 'checkout.orders';

    /** How many recent orders a session remembers. */
    private const KEEP = 10;

    /** Minutes a signed way back from the bank stays valid. */
    public const SIGNED_MINUTES = 30;

    public static function remember(Request $request, Order $order): void
    {
        $ids = array_values(array_unique(array_merge(self::ids($request), [(int) $order->getKey()])));
        $request->session()->put(self::SESSION_KEY, array_slice($ids, -self::KEEP));
    }

    public static function allows(Request $request, Order $order): bool
    {
        if (in_array((int) $order->getKey(), self::ids($request), true)) {
            return true;
        }

        $user = $request->user();

        if ($user !== null && $order->user_id !== null && (int) $order->user_id === (int) $user->getAuthIdentifier()) {
            return true;
        }

        return $request->hasValidSignature();
    }

    /** The session's latest order still waiting for its card payment, if any. */
    public static function latest(Request $request): ?int
    {
        $ids = self::ids($request);

        return $ids === [] ? null : end($ids);
    }

    /** A short-lived signed address to a page of the order (the bank's way back). */
    public static function signedRoute(string $name, Order $order, array $query = []): string
    {
        return URL::temporarySignedRoute($name, now()->addMinutes(self::SIGNED_MINUTES), ['order' => $order] + $query);
    }

    /** @return list<int> */
    private static function ids(Request $request): array
    {
        if (! $request->hasSession()) {
            return [];
        }

        $ids = $request->session()->get(self::SESSION_KEY, []);

        return is_array($ids) ? array_values(array_map('intval', $ids)) : [];
    }
}
