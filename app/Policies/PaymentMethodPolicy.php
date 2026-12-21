<?php

namespace App\Policies;

use App\Models\PaymentMethod;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * A saved card belongs to one customer. Someone else's card answers 404,
 * never 403: the page does not say that the card exists.
 */
class PaymentMethodPolicy
{
    public function update(User $user, PaymentMethod $card): Response
    {
        return $this->owns($user, $card);
    }

    public function delete(User $user, PaymentMethod $card): Response
    {
        return $this->owns($user, $card);
    }

    private function owns(User $user, PaymentMethod $card): Response
    {
        return (int) $card->user_id === (int) $user->getKey()
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
