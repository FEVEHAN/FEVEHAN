<?php

namespace App\Domain\Orders;

use App\Domain\Shipping\CarrierException;
use App\Domain\Shipping\CarrierManager;
use App\Domain\Shipping\ParcelLabel;
use App\Models\Order;
use App\Models\User;
use DomainException;

/**
 * Bulk moves on orders (admin.html › Toplu İşlemler): every order goes
 * through the same OrderStatusTransitions as on its own page, one by one;
 * an order that cannot move is skipped with the reason and the others go on.
 * The answer is how many were done and why the rest were skipped.
 */
class BulkOrderRunner
{
    /** More than this many orders go to the queue. */
    public const QUEUE_ABOVE = 25;

    public function __construct(private OrderStatusTransitions $flow, private CarrierManager $carriers) {}

    /**
     * Marks the orders as shipped. Either the carrier makes the parcel (a
     * connected carrier: the tracking number comes from it) or the team
     * typed "ORD-… tracking" per line. An order the customer wants
     * cancelled is left for the team to answer on its own page.
     *
     * @param  list<int>  $ids
     * @param  array{carrier: string, create_label?: bool, tracking?: string}  $data
     * @return array{done: int, skipped: array<string, string>}
     */
    public function ship(array $ids, array $data, ?User $by): array
    {
        $typed = $this->typedTracking((string) ($data['tracking'] ?? ''));

        return $this->each($ids, function (Order $order) use ($data, $typed, $by): void {
            if ($order->cancellationRequest() !== null) {
                throw new DomainException(__('Müşteri iptal istedi; siparişin sayfasından karar verin.'));
            }

            $parcel = null;
            $tracking = $typed[mb_strtoupper($order->number)] ?? null;

            if (($data['create_label'] ?? false) && $tracking === null) {
                try {
                    $parcel = $this->carriers->gateway($data['carrier'])->createParcel($order, $data['carrier'], null);
                } catch (CarrierException $exception) {
                    throw new DomainException($exception->getMessage());
                }

                $tracking = $parcel->trackingNumber;
            }

            if ($tracking === null) {
                throw new DomainException(__('Takip numarası yok.'));
            }

            $shipment = $this->flow->ship($order, $data['carrier'], $tracking, null, null, null, $by);

            if ($parcel !== null) {
                app(ParcelLabel::class)->store($shipment, $parcel->barcode);
            }
        });
    }

    /**
     * @param  list<int>  $ids
     * @return array{done: int, skipped: array<string, string>}
     */
    public function cancel(array $ids, string $reason, string $note, bool $restock, ?User $by): array
    {
        return $this->each($ids, fn (Order $order) => $this->flow->cancel($order, $reason, $note, $by, $restock));
    }

    /**
     * @param  list<int>  $ids
     * @param  callable(Order): mixed  $move
     * @return array{done: int, skipped: array<string, string>}
     */
    private function each(array $ids, callable $move): array
    {
        $done = 0;
        $skipped = [];

        foreach (Order::query()->with('items')->whereKey($ids)->orderBy('placed_at')->get() as $order) {
            try {
                $move($order);
                $done++;
            } catch (DomainException $exception) {
                $skipped[$order->number] = $exception->getMessage();
            }
        }

        return ['done' => $done, 'skipped' => $skipped];
    }

    /** "ORD-2026-000318 YK123456" lines → [number => tracking]. @return array<string, string> */
    private function typedTracking(string $text): array
    {
        $map = [];

        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            $parts = preg_split('/[\s;,]+/', trim($line), 2) ?: [];

            if (count($parts) === 2 && $parts[1] !== '') {
                $map[mb_strtoupper($parts[0])] = mb_strtoupper(trim($parts[1]));
            }
        }

        return $map;
    }
}
