<?php

namespace Tests\Feature\Pages\Auth;

use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\ContentSeeder;
use Database\Seeders\CustomerSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Sign-in, register, password and e-mail link pages with the sample shop
 * (Elif Demir's account, password "password"), on the sample day
 * (18 December 2026), without the Vite manifest, Turkish by default.
 */
abstract class AuthTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $elif;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-18 10:00:00');
        $this->withoutVite();
        app()->setLocale('tr');

        $this->seed([SettingsSeeder::class, CatalogSeeder::class, ContentSeeder::class]);
        $this->seedAddressData();
        $this->seed(CustomerSeeder::class);

        $this->elif = User::query()->where('email', 'elif.demir@fevehan.com')->firstOrFail();
    }

    /** The provinces, districts and neighbourhoods the sample addresses use. */
    protected function seedAddressData(): void
    {
        DB::table('cities')->insertOrIgnore([
            ['id' => 6, 'name' => 'Ankara'],
            ['id' => 34, 'name' => 'İstanbul'],
        ]);
        DB::table('districts')->insertOrIgnore([
            ['id' => 1421, 'city_id' => 34, 'name' => 'Kadıköy'],
            ['id' => 1663, 'city_id' => 34, 'name' => 'Şişli'],
            ['id' => 1130, 'city_id' => 6, 'name' => 'Çankaya'],
        ]);
        DB::table('places')->insertOrIgnore([
            ['id' => 40512, 'district_id' => 1421, 'name' => 'Caferağa', 'postal_code' => '34710'],
            ['id' => 40514, 'district_id' => 1421, 'name' => 'Fenerbahçe', 'postal_code' => '34726'],
            ['id' => 40691, 'district_id' => 1663, 'name' => 'Esentepe', 'postal_code' => '34394'],
            ['id' => 10001, 'district_id' => 1130, 'name' => 'Kızılay', 'postal_code' => '06420'],
        ]);
    }

    /** Storefront addresses end with a slash; the test client would trim it and meet the 301. */
    protected function prepareUrlForRequest($uri): string
    {
        $url = parent::prepareUrlForRequest($uri);

        return str_ends_with((string) $uri, '/') ? $url.'/' : $url;
    }

    /** The page's <title> as the layout writes it. */
    protected function assertTitle(TestResponse $response, string $title): TestResponse
    {
        return $response->assertSee('<title>'.e($title).' · '.config('shop.brand').'</title>', false);
    }

    /** A Turkish line in English (lang/en.json and the new lines). */
    protected function english(string $turkish, array $replace = []): string
    {
        return __($turkish, $replace, 'en');
    }

    /** An account an order opened: no password yet, address not verified. */
    protected function orderAccount(): User
    {
        $user = User::factory()->create(['email' => 'misafir@fevehan.com', 'email_verified_at' => null]);
        $user->forceFill(['password' => null])->saveQuietly();

        return $user->refresh();
    }
}
