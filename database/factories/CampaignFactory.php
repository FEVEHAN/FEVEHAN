<?php

namespace Database\Factories;

use App\Models\Campaign;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Campaign>
 */
class CampaignFactory extends Factory
{
    /** A current offer. @return array<string, mixed> */
    public function definition(): array
    {
        $suffix = fake()->unique()->lexify('??????');

        return [
            'name' => ['tr' => 'Kış Kokularında %15', 'en' => '15% Off Winter Scents'],
            'slug' => ['tr' => 'kis-kokularinda-15-'.$suffix, 'en' => '15-off-winter-scents-'.$suffix],
            'lead' => [
                'tr' => 'Mum ve difüzörlerde, 1.000,00 TL ve üzeri sepetlerde geçerli.',
                'en' => 'On candles and diffusers, for baskets of TRY 1,000.00 and over.',
            ],
            'period_label' => ['tr' => '31 Aralık’a kadar', 'en' => 'Until 31 December'],
            'cta_label' => ['tr' => 'Kış Kokuları', 'en' => 'Winter Scents'],
            'cta_url' => ['tr' => '/mum/', 'en' => '/en/candles/'],
            'starts_at' => now()->subWeek(),
            'ends_at' => now()->addWeeks(2),
            'coupon_code' => null,
            'shape' => 'jar',
            'tone' => 'wax',
            'is_featured' => false,
            'is_active' => true,
            'sort' => 0,
        ];
    }

    public function ended(): static
    {
        return $this->state(fn (array $attributes) => [
            'starts_at' => now()->subMonths(2),
            'ends_at' => now()->subMonth(),
        ]);
    }

    public function featured(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_featured' => true,
        ]);
    }
}
