<?php

namespace App\Domain\Subscriptions;

/** What one try to bill a subscription's delivery came to. */
enum RenewalOutcome: string
{
    /** The order was made and the card charged. */
    case Paid = 'paid';

    /** The card could not be charged (refused, expired, none); the delivery waits and is tried again. */
    case Failed = 'failed';

    /** Nothing was charged: the product is out of stock; tried again the next day. */
    case OutOfStock = 'out-of-stock';
}
