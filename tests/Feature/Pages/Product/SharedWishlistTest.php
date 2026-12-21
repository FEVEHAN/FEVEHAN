<?php

namespace Tests\Feature\Pages\Product;

use App\Models\User;
use App\Models\Wishlist;
use PHPUnit\Framework\Attributes\DataProvider;

class SharedWishlistTest extends ProductPageTestCase
{
    /** @return array<string, array{0: string}> */
    public static function locales(): array
    {
        return ['tr' => ['tr'], 'en' => ['en']];
    }

    private function sharedUrl(string $locale, string $token): string
    {
        return $locale === 'tr' ? route('shared-wishlist', ['t' => $token]) : route('en.shared-wishlist', ['t' => $token]);
    }

    #[DataProvider('locales')]
    public function test_the_shared_list_shows_the_products_and_hides_the_address(string $locale): void
    {
        $response = $this->get($this->sharedUrl($locale, '7k2m9q'))->assertOk();

        $title = $locale === 'tr' ? 'Elif’in Favorileri' : 'Elif’s Favourites';
        $this->assertTitle($response, $title);
        $response->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee($this->product('amber-ve-sedir')->translate('name', $locale))
            ->assertSee($this->product('kuru-gul')->translate('name', $locale))
            ->assertSee(__('Adres Paylaşılmaz', [], $locale))
            ->assertSee(__('Hediye Olarak Gönderirken', [], $locale))
            ->assertSee('sw-own', false)
            ->assertDontSee('Caferağa')
            ->assertDontSee($locale === 'tr' ? 'Eklediğinizden beri' : 'since you saved it');
    }

    public function test_each_visitor_opening_it_is_counted_but_not_the_owner(): void
    {
        $opened = (int) Wishlist::query()->where('share_token', '7k2m9q')->value('share_opened');

        $this->get(route('shared-wishlist', ['t' => '7k2m9q']))->assertOk();
        $this->assertSame($opened + 1, (int) Wishlist::query()->where('share_token', '7k2m9q')->value('share_opened'));

        $this->actingAs($this->elif())->get(route('shared-wishlist', ['t' => '7k2m9q']))->assertOk();
        $this->assertSame($opened + 1, (int) Wishlist::query()->where('share_token', '7k2m9q')->value('share_opened'));
    }

    public function test_a_wrong_or_missing_token_is_not_found(): void
    {
        $this->get(route('shared-wishlist'))->assertNotFound();
        $this->get(route('shared-wishlist', ['t' => 'yanlis']))->assertNotFound();
        $this->get(route('shared-wishlist', ['t' => str_repeat('a', 40)]))->assertNotFound();
    }

    public function test_an_empty_shared_list_says_so(): void
    {
        $owner = User::factory()->create(['first_name' => 'Ayşe']);
        Wishlist::query()->create(['user_id' => $owner->getKey(), 'share_token' => 'bos-liste', 'shared_at' => now(), 'share_opened' => 0]);

        $response = $this->get(route('shared-wishlist', ['t' => 'bos-liste']))->assertOk();

        $this->assertTitle($response, 'Ayşe’nin Favorileri');
        $response->assertSee('Liste Şimdilik Boş')
            ->assertSee('Ayşe listesine henüz ürün eklemedi.');
    }
}
