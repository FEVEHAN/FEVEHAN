<?php

namespace Tests\Feature\Pages\AccountSecurity;

use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\ContentSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The account's identity and security pages (pages_account.profile,
 * communication; pages_member.security, delete_account): the shop seeded,
 * without the Vite manifest, Turkish by default, English from lang/en.json.
 */
abstract class AccountSecurityTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app()->setLocale('tr');
        $this->seed([SettingsSeeder::class, CatalogSeeder::class, ContentSeeder::class]);
    }

    protected function customer(array $attributes = []): User
    {
        return User::factory()->create($attributes + [
            'first_name' => 'Elif',
            'last_name' => 'Demir',
            'email' => 'elif.demir@fevehan.com',
            'phone' => '+905320000000',
            'phone_country' => 'TR',
        ])->fresh();
    }

    /** Storefront addresses end with a slash; the test client would trim it and meet the 301. */
    protected function prepareUrlForRequest($uri): string
    {
        $url = parent::prepareUrlForRequest($uri);

        return str_ends_with((string) $uri, '/') ? $url.'/' : $url;
    }

    protected function assertTitle(TestResponse $response, string $title): TestResponse
    {
        return $response->assertSee('<title>'.e($title).' · '.config('shop.brand').'</title>', false);
    }
}
