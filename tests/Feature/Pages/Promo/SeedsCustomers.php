<?php

namespace Tests\Feature\Pages\Promo;

use Database\Seeders\CustomerSeeder;
use Illuminate\Support\Facades\DB;

/**
 * The sample customers (Elif with her invitation code, the gift card
 * HK7Q-2M9X-4PLD, the gift receipt HF-2026-000012, the welcome code). Their
 * addresses need only their own province, district and neighbourhood, so
 * those three rows stand in for the whole address seeder.
 */
trait SeedsCustomers
{
    protected function seedCustomers(): void
    {
        DB::table('cities')->insertOrIgnore([['id' => 34, 'name' => 'İstanbul']]);
        DB::table('districts')->insertOrIgnore([
            ['id' => 1421, 'city_id' => 34, 'name' => 'Kadıköy'],
            ['id' => 1663, 'city_id' => 34, 'name' => 'Beşiktaş'],
        ]);
        DB::table('places')->insertOrIgnore([
            ['id' => 40512, 'district_id' => 1421, 'name' => 'Caferağa', 'postal_code' => '34710'],
            ['id' => 40691, 'district_id' => 1663, 'name' => 'Sinanpaşa', 'postal_code' => '34353'],
        ]);

        $this->seed(CustomerSeeder::class);
    }
}
