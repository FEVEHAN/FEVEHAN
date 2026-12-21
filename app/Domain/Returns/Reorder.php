<?php

namespace App\Domain\Returns;

use App\Domain\Cart\CartException;
use App\Domain\Cart\CartService;
use App\Enums\ProductType;
use App\Models\Order;
use App\Models\OrderItem;

/**
 * “Tekrar Satın Al”: an order's lines back in the cart (CartService), the
 * same size and quantity at today's price, gift wrap kept. A line that
 * cannot go in (sold out, no longer on sale, a gift card with its own
 * recipient, a personal label to write again) is named in the answer so
 * the page can say so.
 */
class Reorder
{
    public function __construct(private readonly CartService $cart) {}

    /**
     * @return array{added: list<string>, unavailable: list<string>}
     */
    public function __invoke(Order $order): array
    {
        $order->loadMissing(['items.product', 'items.variant']);
        $added = [];
        $unavailable = [];

        foreach ($order->items as $item) {
            $name = (string) $item->name;

            if (! $this->canReorder($item)) {
                $unavailable[] = $name;

                continue;
            }

            try {
                $options = ! empty($item->options['gift_wrap']) ? ['gift_wrap' => true] : [];
                $this->cart->add((int) $item->product_variant_id, (int) $item->quantity, $options);
                $added[] = $name;
            } catch (CartException) {
                $unavailable[] = $name;
            }
        }

        return ['added' => $added, 'unavailable' => array_values(array_unique($unavailable))];
    }

    private function canReorder(OrderItem $item): bool
    {
        $options = is_array($item->options) ? $item->options : [];

        return $item->product !== null
            && $item->variant !== null
            && $item->product->type !== ProductType::GiftCard
            && empty($options['personalization']);
    }
}
