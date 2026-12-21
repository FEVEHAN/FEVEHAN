<?php

namespace Database\Seeders;

use App\Models\Occasion;
use App\Models\Setting;
use Database\Seeders\Concerns\ReadsSeedData;
use Illuminate\Database\Seeder;

/**
 * Panel settings and important days (data.py › SEASON, MEGA,
 * POPULAR_SEARCHES, GIFT_MESSAGES, GIFT_QUICK, OCCASIONS).
 *
 * season: {name: {tr, en}, day, last_order, cutoff, label_last};
 * announcement: true for the default line, a text (or {tr, en}) replaces it;
 * mega: {layout, counts, promo, products: {category slug: [product slugs]}};
 * popular_searches: Turkish search words (translation keys);
 * gift_messages: {occasions: [{key, name, messages}], quick: [keys]}.
 */
class SettingsSeeder extends Seeder
{
    use ReadsSeedData;

    public function run(): void
    {
        $data = $this->seedData('settings');

        foreach ($data['settings'] as $key => $value) {
            Setting::put($key, $value);
        }

        foreach ($data['occasions'] as $occasion) {
            Occasion::query()->updateOrCreate(['key' => $occasion['key']], [
                'name' => $occasion['name'],
                'description' => $occasion['description'],
                'next_date' => $occasion['next_date'],
                'icon' => $occasion['icon'],
                'default_on' => $occasion['default_on'],
                'sort' => $occasion['sort'],
            ]);
        }
    }
}
