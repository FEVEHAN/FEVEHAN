<?php

namespace App\Domain\Checkout;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * What was typed in the cart or the checkout form when another form of the
 * page is sent (the code box, the sign-in dialog): that form carries it
 * along (data-keeps, js/fields.js) and the page comes back with it, read
 * through old() like a refused form. Only the fields named here are kept:
 * never card details, a password or an agreement.
 */
class TypedFields
{
    public const INPUT = 'typed_fields';

    private const SESSION_KEY = 'checkout.typed';

    private const MAX_LENGTH = 8000;

    private const KEPT = [
        'email', 'marketing_consent', 'shipping_address_id', 'shipping', 'save_address', 'phone', 'phone_country',
        'billing_type', 'billing', 'billing_same_as_shipping', 'shipping_method', 'pickup_point', 'pickup_store',
        'is_gift', 'gift_wrap', 'gift_message', 'gift_receipt', 'gift_receipt_email', 'delivery_day', 'delivery_date',
        'payment_method', 'saved_card_id', 'save_card', 'installments', 'use_points', 'samples',
    ];

    /** @return array<string, mixed> */
    public function read(Request $request): array
    {
        $sent = $request->input(self::INPUT);

        if (! is_string($sent) || strlen($sent) > self::MAX_LENGTH) {
            return [];
        }

        parse_str($sent, $fields);

        return Arr::only($fields, self::KEPT);
    }

    /** Signing in may take more than one step (a wrong password, the second step): kept until the checkout opens again. */
    public function hold(Request $request): void
    {
        $fields = $this->read($request);

        if ($fields !== []) {
            $request->session()->put(self::SESSION_KEY, $fields);
        }
    }

    /** The checkout opens again: its fields are filled once, as after a refused form. */
    public function restore(Request $request): void
    {
        $fields = $request->session()->pull(self::SESSION_KEY);

        if (is_array($fields) && ! $request->session()->hasOldInput()) {
            $request->session()->now('_old_input', $fields);
        }
    }
}
