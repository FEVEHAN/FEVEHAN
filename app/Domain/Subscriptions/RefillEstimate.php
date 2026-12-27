<?php

namespace App\Domain\Subscriptions;

use App\Enums\ProductType;
use App\Models\OrderItem;
use App\Models\Product;

/**
 * One product's estimate (RefillEstimator): how many days it lasts, how
 * many have gone since delivery, what is left; the sentence the pages
 * write under it.
 */
final readonly class RefillEstimate
{
    public function __construct(
        public OrderItem $item,
        public int $lifetime,
        public int $used,
    ) {}

    public function product(): Product
    {
        return $this->item->product;
    }

    public function daysLeft(): int
    {
        return max(0, $this->lifetime - $this->used);
    }

    /** The ring's label and the line under the name: “Tahminen 8 gün kaldı”. */
    public function leftText(): string
    {
        return $this->daysLeft() > 0
            ? trans_choice('Tahminen :count gün kaldı', $this->daysLeft(), ['count' => $this->daysLeft()])
            : __('Tahminen bitti');
    }

    /** “20 çubuk, günde bir çubukla yaklaşık 20 gün; 12 gün önce teslim edildi.” */
    public function note(): string
    {
        $size = (string) $this->item->variant_name;
        $product = $this->product();

        if ($product->type === ProductType::Incense) {
            return trans_choice(':size, günde bir çubukla yaklaşık :days gün; :ago gün önce teslim edildi.', $this->used, ['size' => $size, 'days' => $this->lifetime, 'ago' => $this->used]);
        }

        $burn = (string) $product->burn_time;

        return $product->type === ProductType::Refill
            ? trans_choice(':size dolum yaklaşık :burn kokar; :ago gün önce teslim edildi.', $this->used, ['size' => $size, 'burn' => $burn, 'ago' => $this->used])
            : trans_choice(':size difüzör yaklaşık :burn kokar; :ago gün önce teslim edildi.', $this->used, ['size' => $size, 'burn' => $burn, 'ago' => $this->used]);
    }
}
