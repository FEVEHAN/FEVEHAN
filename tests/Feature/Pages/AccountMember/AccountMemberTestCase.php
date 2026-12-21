<?php

namespace Tests\Feature\Pages\AccountMember;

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
 * The account's membership pages (addresses, cards, stock alerts, coupons,
 * points, invites, scent profile, reminders) with the sample shop and
 * Elif Demir signed in, on the sample day (18 December 2026), without the
 * Vite manifest, Turkish by default.
 */
abstract class AccountMemberTestCase extends TestCase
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

    /**
     * The provinces, districts and neighbourhoods the sample addresses and
     * the forms use; they stand in for the whole address seeder.
     */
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

    /** Another customer, with nothing of Elif's. */
    protected function stranger(): User
    {
        return User::factory()->create();
    }
}
