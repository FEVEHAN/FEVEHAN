<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * The shop as the design system shows it. Model events stay on: saving
 * writes the slugs table, the search text and the record numbers.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            AddressDataSeeder::class,
            SettingsSeeder::class,
            CatalogSeeder::class,
            ContentSeeder::class,
            BlogDetailsSeeder::class,
            CustomerSeeder::class,
        ]);
    }
}
