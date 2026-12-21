<?php

namespace Egulias\EmailValidator\Validation {
    /*
     * The e-mail rule asks the DNS for the domain's MX record
     * (email:rfc,dns); the test machine has no resolver to ask. In the
     * validator's namespace this answers in its place: every domain but a
     * reserved one (.test, .invalid…, refused before any lookup) and
     * "olmayan-alan-adi.com.tr" has a mail server.
     */
    if (! function_exists(__NAMESPACE__.'\\dns_get_record')) {
        /**
         * @return list<array<string, mixed>>
         */
        function dns_get_record(string $hostname, int $type = DNS_ANY): array
        {
            if (str_contains($hostname, 'olmayan-alan-adi') || $type === DNS_AAAA) {
                return [];
            }

            return [['host' => $hostname, 'class' => 'IN', 'ttl' => 300, 'type' => 'MX', 'pri' => 10, 'target' => 'mx.'.$hostname]];
        }
    }
}

namespace Tests\Feature\Pages\Product {
    use App\Models\Product;
    use App\Models\User;
    use App\Support\Localization\Locales;
    use Database\Seeders\CatalogSeeder;
    use Database\Seeders\ContentSeeder;
    use Database\Seeders\CustomerSeeder;
    use Database\Seeders\SettingsSeeder;
    use Illuminate\Foundation\Testing\RefreshDatabase;
    use Illuminate\Support\Facades\DB;
    use Illuminate\Testing\TestResponse;
    use Tests\TestCase;

    /**
     * The product area (product page states, quick view, votes, questions,
     * stock alerts, favourites): the shop as the design system shows it,
     * the catalogue and the sample customers seeded, without the Vite
     * manifest, Turkish by default.
     */
    abstract class ProductPageTestCase extends TestCase
    {
        use RefreshDatabase;

        /** Seed the sample customers too (Elif's favourites and alerts). */
        protected bool $seedCustomers = true;

        protected function setUp(): void
        {
            parent::setUp();

            $this->withoutVite();
            app()->setLocale('tr');

            $this->seed([SettingsSeeder::class, CatalogSeeder::class, ContentSeeder::class]);

            if ($this->seedCustomers) {
                $this->seedAddressData();
                $this->seed(CustomerSeeder::class);
            }
        }

        /** The province, district and neighbourhood the sample addresses use, in place of the whole address seeder. */
        protected function seedAddressData(): void
        {
            DB::table('cities')->insertOrIgnore([['id' => 34, 'name' => 'İstanbul']]);
            DB::table('districts')->insertOrIgnore([
                ['id' => 1421, 'city_id' => 34, 'name' => 'Kadıköy'],
                ['id' => 1663, 'city_id' => 34, 'name' => 'Şişli'],
            ]);
            DB::table('places')->insertOrIgnore([
                ['id' => 40512, 'district_id' => 1421, 'name' => 'Caferağa', 'postal_code' => '34710'],
                ['id' => 40514, 'district_id' => 1421, 'name' => 'Fenerbahçe', 'postal_code' => '34726'],
                ['id' => 40691, 'district_id' => 1663, 'name' => 'Esentepe', 'postal_code' => '34394'],
            ]);
        }

        /** Storefront addresses end with a slash; the test client would trim it and meet the 301. */
        protected function prepareUrlForRequest($uri): string
        {
            $url = parent::prepareUrlForRequest($uri);

            return str_ends_with((string) strtok((string) $uri, '?#'), '/') && ! str_ends_with($url, '/') && ! str_contains($url, '?') ? $url.'/' : $url;
        }

        /** The next requests carry the session the response started, as a browser's cookie would. */
        protected function keepSession(TestResponse $response): static
        {
            $name = (string) config('session.cookie');

            return $this->withCookie($name, (string) $response->getCookie($name)?->getValue());
        }

        /** The page's <title> as the layout writes it. */
        protected function assertTitle(TestResponse $response, string $title): TestResponse
        {
            return $response->assertSee('<title>'.e($title).' · '.config('shop.brand').'</title>', false);
        }

        /** A seeded product by its Turkish slug. */
        protected function product(string $slug): Product
        {
            return Product::query()->where('slug->tr', $slug)->firstOrFail();
        }

        /** The product's address in a language. */
        protected function productUrl(string $slug, string $locale = 'tr', array $query = []): string
        {
            $product = $this->product($slug);
            $url = Locales::in($locale, fn (): string => route('product', $product));

            return $query === [] ? $url : $url.'?'.http_build_query($query);
        }

        /** Elif Demir, the sample member with favourites and stock alerts. */
        protected function elif(): User
        {
            return User::query()->where('email', 'elif.demir@fevehan.com')->firstOrFail();
        }

        /**
         * The JSON-LD blocks of a page, decoded.
         *
         * @return list<array<string, mixed>>
         */
        protected function jsonLd(TestResponse $response): array
        {
            preg_match_all('#<script type="application/ld\+json">\s*(.*?)\s*</script>#s', (string) $response->getContent(), $matches);

            return array_map(fn (string $json): array => json_decode(str_replace('<\/', '</', $json), true, flags: JSON_THROW_ON_ERROR), $matches[1]);
        }
    }
}
