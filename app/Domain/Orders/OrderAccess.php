<?php

namespace App\Domain\Orders;

use App\Models\Order;
use App\Support\Localization\Locales;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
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

    /**
     * A link the shop signed whose time is over (a tab opened again the next
     * day, an old payment link): the order is looked up by its number and
     * e-mail then, instead of a 404. An altered address is not one.
     */
    public static function hasExpiredLink(Request $request): bool
    {
        return URL::hasCorrectSignature($request) && ! URL::signatureHasNotExpired($request);
    }

    /** Where such a visitor goes on: the order tracking page with the number filled in. */
    public static function lookUp(Order $order): RedirectResponse
    {
        return redirect()->route('order-tracking', ['order_number' => $order->number])
            ->with('link_expired', true);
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

    /**
     * The language menu of a page opened with a signed link (an order's
     * pages, the gift card, the gift receipt, the ticket, the review and
     * survey forms, the e-mail preferences): a signature belongs to one
     * address, so the same link is signed again for every language, with
     * the expiry it came with. Without this the other language answers 403.
     *
     * @param  array<string, mixed>  $parameters  what the signature covers (route parameters, the token)
     * @param  list<string>  $unsigned  query keys added to the link after it was signed (kept as they are)
     */
    public static function keepSignedAcrossLanguages(Request $request, string $route, array $parameters = [], array $unsigned = []): void
    {
        if (! $request->hasValidSignatureWhileIgnoring($unsigned)) {
            return;
        }

        $expires = $request->query('expires');
        $extra = Arr::query(Arr::only($request->query(), $unsigned));
        $urls = [];

        foreach (Locales::all() as $locale) {
            $urls[$locale] = Locales::in($locale, function () use ($route, $parameters, $expires, $extra): string {
                $url = is_numeric($expires)
                    ? URL::temporarySignedRoute($route, Carbon::createFromTimestamp((int) $expires), $parameters)
                    : URL::signedRoute($route, $parameters);

                return $extra === '' ? $url : $url.'&'.$extra;
            });
        }

        Locales::setSwitchUrls($urls);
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
