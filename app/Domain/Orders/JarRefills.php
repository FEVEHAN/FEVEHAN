<?php

namespace App\Domain\Orders;

use App\Enums\FormType;
use App\Enums\ProductType;
use App\Enums\RequestStatus;
use App\Events\FormSubmitted;
use App\Models\FormSubmission;
use App\Models\Order;
use App\Models\OrderItem;

/**
 * Candle jar re-pouring (“Mum Kabı Yenileme”, decision 0151): the customer
 * buys the service (product type jar_refill) and sends the empty jar back;
 * the workshop cleans it, pours it again and sends it on. Once the order is
 * paid each such line becomes one request in Form Başvuruları (the team
 * arranges the pickup and moves it along); the order stays the record of
 * the money. Safe to call again: a line has one request.
 */
final class JarRefills
{
    /** @return int how many requests were opened now */
    public function open(Order $order): int
    {
        $opened = 0;

        $order->loadMissing(['items.product', 'user']);

        foreach ($order->items as $item) {
            if ($item->product?->type !== ProductType::JarRefill || $this->exists($item)) {
                continue;
            }

            $submission = FormSubmission::query()->create([
                'type' => FormType::JarRefill,
                'user_id' => $order->user_id,
                'name' => $order->customer_name,
                'email' => $order->email,
                'phone' => $order->phone,
                'data' => array_filter([
                    'order_number' => $order->number,
                    'order_item_id' => $item->getKey(),
                    'product' => (string) $item->product->name,
                    'jars' => (int) $item->quantity,
                    'address' => $order->shipping_address,
                ]),
                'locale' => $order->locale ?? app()->getLocale(),
            ]);

            FormSubmitted::dispatch($submission);
            $opened++;
        }

        return $opened;
    }

    /**
     * The service was cancelled before the jar was handled: its request
     * closes, or asks for the jars that are left (units: how many were
     * taken out of the line).
     */
    public function cancel(OrderItem $item, int $units): void
    {
        $request = FormSubmission::query()
            ->where('type', FormType::JarRefill)
            ->where('data->order_item_id', $item->getKey())
            ->where('status', '!=', RequestStatus::Closed)
            ->first();

        if ($request === null) {
            return;
        }

        $data = (array) $request->data;
        $left = max(0, (int) ($data['jars'] ?? 0) - $units);

        $request->forceFill($left > 0 ? ['data' => ['jars' => $left] + $data] : ['status' => RequestStatus::Closed])->save();
    }

    private function exists(OrderItem $item): bool
    {
        return FormSubmission::query()
            ->where('type', FormType::JarRefill)
            ->where('data->order_item_id', $item->getKey())
            ->exists();
    }
}
