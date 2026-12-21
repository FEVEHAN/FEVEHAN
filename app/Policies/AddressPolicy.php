<?php

namespace App\Policies;

use App\Models\Address;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * An address belongs to one customer. Someone else's address answers 404,
 * never 403: the page does not say that the address exists.
 */
class AddressPolicy
{
    public function view(User $user, Address $address): Response
    {
        return $this->owns($user, $address);
    }

    public function update(User $user, Address $address): Response
    {
        return $this->owns($user, $address);
    }

    public function delete(User $user, Address $address): Response
    {
        return $this->owns($user, $address);
    }

    private function owns(User $user, Address $address): Response
    {
        return (int) $address->user_id === (int) $user->getKey()
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
