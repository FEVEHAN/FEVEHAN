<?php

namespace App\Policies;

use App\Models\ReturnRequest;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * A return (IAD-…) is seen only by the customer who asked for it; anyone
 * else gets 404. Storefront ability names, so the panel's resource
 * abilities stay its own.
 */
class ReturnRequestPolicy
{
    public function show(User $user, ReturnRequest $return): Response
    {
        return $return->user_id !== null && (int) $return->user_id === (int) $user->getKey()
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
