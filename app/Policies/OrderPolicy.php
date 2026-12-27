<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * What a customer may do with an order in the account area: only their
 * own; anyone else's order answers 404, as if it did not exist (no hint
 * that the number is real).
 *
 * The abilities are named for the storefront (show, cancel, …) so the
 * panel's resource abilities (viewAny, view, update, reorder …) stay the
 * panel's own.
 */
class OrderPolicy
{
    public function show(User $user, Order $order): Response
    {
        return $this->owns($user, $order);
    }

    public function downloadInvoice(User $user, Order $order): Response
    {
        return $this->owns($user, $order);
    }

    public function cancel(User $user, Order $order): Response
    {
        return $this->owns($user, $order);
    }

    public function requestReturn(User $user, Order $order): Response
    {
        return $this->owns($user, $order);
    }

    public function buyAgain(User $user, Order $order): Response
    {
        return $this->owns($user, $order);
    }

    /** The recipient and the send day of a gift card the order bought, until it is sent. */
    public function changeGiftCard(User $user, Order $order): Response
    {
        return $this->owns($user, $order);
    }

    public function writeReview(User $user, Order $order): Response
    {
        return $this->owns($user, $order);
    }

    private function owns(User $user, Order $order): Response
    {
        return $order->user_id !== null && (int) $order->user_id === (int) $user->getKey()
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
