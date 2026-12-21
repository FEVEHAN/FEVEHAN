<?php

namespace Database\Factories;

use App\Models\GiftCard;
use App\Models\GiftCardTransaction;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GiftCardTransaction>
 */
class GiftCardTransactionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'gift_card_id' => GiftCard::factory(),
            'amount' => 50000,
            'balance_after' => 50000,
            'note' => ['tr' => 'Kart yüklendi', 'en' => 'Card loaded'],
        ];
    }
}
