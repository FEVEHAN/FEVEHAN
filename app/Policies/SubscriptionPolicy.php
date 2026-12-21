<?php

namespace App\Policies;

use App\Models\Subscription;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * A subscription (ABN-…) is seen and changed only by its customer;
 * anyone else gets 404. Storefront ability names, so the panel's resource
 * abilities stay its own.
 */
class SubscriptionPolicy
{
    public function show(User $user, Subscription $subscription): Response
    {
        return $this->owns($user, $subscription);
    }

    public function manage(User $user, Subscription $subscription): Response
    {
        return $this->owns($user, $subscription);
    }

    private function owns(User $user, Subscription $subscription): Response
    {
        return (int) $subscription->user_id === (int) $user->getKey()
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
