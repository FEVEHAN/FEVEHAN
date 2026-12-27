<?php

namespace Tests\Feature\Pages\Product;

use App\Domain\Product\WishlistService;
use App\Models\User;
use App\Models\Wishlist;
use App\Models\WishlistItem;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;

class WishlistTest extends ProductPageTestCase
{
    /** @return array<string, array{0: string}> */
    public static function locales(): array
    {
        return ['tr' => ['tr'], 'en' => ['en']];
    }

    private function localized(string $name, string $locale, array $parameters = []): string
    {
        return $locale === 'tr' ? route($name, $parameters) : route('en.'.$name, $parameters);
    }

    #[DataProvider('locales')]
    public function test_a_guests_empty_list_invites_them_to_save(string $locale): void
    {
        $response = $this->get($this->localized('wishlist', $locale))->assertOk();

        $this->assertTitle($response, __('Favorilerim (Boş)', [], $locale));
        $response->assertSee(__('Favori Listeniz Boş', [], $locale))
            ->assertSee('s-çoksatanlar', false)
            ->assertSee('page-header', false);
    }

    #[DataProvider('locales')]
    public function test_a_guest_saves_on_this_device(string $locale): void
    {
        $first = $this->postJson($this->localized('wishlist.toggle', $locale), ['product' => $this->product('amber-ve-sedir')->translate('slug', $locale)])
            ->assertOk()
            ->assertJson(['in_wishlist' => true, 'count' => 1, 'message' => __('Favorilere eklendi.', [], $locale)]);

        $this->keepSession($first);

        $page = $this->get($this->localized('wishlist', $locale))->assertOk();
        $this->assertTitle($page, __('Favorilerim', [], $locale));
        $page->assertSee('data-wishlist-list', false)
            ->assertSee($this->product('amber-ve-sedir')->translate('name', $locale))
            ->assertSee('data-wishlist-count', false)
            ->assertSee(__('Listeniz şimdilik bu cihazda. Paylaşmak için giriş yapın; bu cihazdaki favoriler hesabınıza eklenir.', [], $locale))
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->postJson($this->localized('wishlist.toggle', $locale), ['product' => $this->product('amber-ve-sedir')->translate('slug', $locale)])
            ->assertOk()
            ->assertJson(['in_wishlist' => false, 'count' => 0, 'message' => __('Favorilerden çıkarıldı.', [], $locale)]);

        $this->assertSame(0, Wishlist::query()->whereNull('user_id')->count());
    }

    public function test_the_buy_box_heart_saves_the_chosen_size_without_javascript(): void
    {
        $product = $this->product('amber-ve-sedir');
        $variant = $product->variants()->orderByDesc('price')->firstOrFail();
        $member = User::factory()->create();

        $this->actingAs($member)
            ->from($product->url)
            ->post(route('wishlist.toggle'), ['wishlist' => 'amber-ve-sedir', 'size' => $variant->size_code ?? $variant->sku])
            ->assertStatus(303)
            ->assertRedirect($product->url)
            ->assertSessionHas('status', 'Favorilere eklendi.');

        $item = WishlistItem::query()->whereRelation('wishlist', 'user_id', $member->getKey())->firstOrFail();
        $this->assertSame($variant->getKey(), $item->product_variant_id);
        $this->assertSame((int) $variant->price, (int) $item->added_price);
    }

    public function test_an_unknown_product_is_refused(): void
    {
        $this->postJson(route('wishlist.toggle'), ['product' => 'olmayan-urun'])->assertUnprocessable();
        $this->postJson(route('wishlist.toggle'), [])->assertUnprocessable();
    }

    public function test_the_guests_list_joins_the_account_at_sign_in(): void
    {
        $member = User::factory()->create();
        app(WishlistService::class)->add($this->product('kuru-gul'), null, null);
        app(WishlistService::class)->add($this->product('amber-ve-sedir'), null, null);

        Auth::login($member);

        $this->assertSame(2, WishlistItem::query()->whereRelation('wishlist', 'user_id', $member->getKey())->count());
        $this->assertSame([], session(WishlistService::SESSION_KEY, []));
    }

    public function test_a_product_already_on_the_account_keeps_its_date_and_price(): void
    {
        $elif = $this->elif();
        $amber = $this->product('amber-ve-sedir');
        $before = WishlistItem::query()->whereRelation('wishlist', 'user_id', $elif->getKey())->where('product_id', $amber->getKey())->firstOrFail();

        app(WishlistService::class)->add($amber, null, null);
        Auth::login($elif);

        $items = WishlistItem::query()->whereRelation('wishlist', 'user_id', $elif->getKey())->where('product_id', $amber->getKey())->get();
        $this->assertCount(1, $items);
        $this->assertSame((int) $before->added_price, (int) $items->first()->added_price);
        $this->assertTrue($before->created_at->equalTo($items->first()->created_at));
    }

    #[DataProvider('locales')]
    public function test_a_members_list_shows_its_sharing_and_alerts(string $locale): void
    {
        $elif = $this->elif();

        $response = $this->actingAs($elif)->get($this->localized('wishlist', $locale))->assertOk();

        $response->assertSee('data-wishlist-list', false)
            ->assertSee('<p class="toolbar__count" role="status" data-wishlist-count>'.e(__(':count ürün', ['count' => 6], $locale)).'</p>', false)
            ->assertSee('id="paylas"', false)
            ->assertSee('7k2m9q', false)
            ->assertSee('id="bildirimler"', false)
            ->assertSee('wl-sort', false);
    }

    public function test_a_sold_out_favourite_is_watched_only_while_the_member_can_be_written_to(): void
    {
        $elif = $this->elif();
        $promise = 'Stoka girince e-postayla haber veririz';
        $askLink = 'data-stock-alert="sabun-cicegi"';

        $this->actingAs($elif)->get(route('wishlist'))->assertOk()
            ->assertSee($promise)->assertDontSee($askLink, false)->assertDontSee('E-posta İzniniz Kapalı');

        $elif->forceFill(['notification_preferences' => ['back_in_stock' => false]])->save();
        $this->actingAs($elif)->get(route('wishlist'))->assertOk()
            ->assertDontSee($promise)->assertSee($askLink, false)->assertDontSee('E-posta İzniniz Kapalı');

        $elif->forceFill(['notification_preferences' => null, 'marketing_email' => false])->save();
        $this->actingAs($elif)->get(route('wishlist'))->assertOk()
            ->assertDontSee($promise)->assertSee($askLink, false)
            ->assertSee('E-posta İzniniz Kapalı')->assertSee(route('communication').'#cm-promo', false);
    }

    public function test_a_saved_size_that_sold_out_is_named_when_nobody_will_write(): void
    {
        $elif = $this->elif();
        $elif->forceFill(['marketing_email' => false])->save();
        WishlistItem::query()->whereRelation('wishlist', 'user_id', $elif->getKey())->where('product_id', $this->product('amber-ve-sedir')->getKey())
            ->firstOrFail()->variant->update(['stock' => 0]);

        $this->actingAs($elif)->get(route('wishlist'))->assertOk()->assertSee('Kaydettiğiniz boyut tükendi');
    }

    public function test_the_list_sorts_by_price_drop(): void
    {
        $elif = $this->elif();
        $entries = app(WishlistService::class)->entries($elif);
        $dropped = $entries->filter(fn ($entry): bool => $entry->priceDrop() > 0);

        $response = $this->actingAs($elif)->get(route('wishlist', ['sort' => 'price_drop']))->assertOk();
        $response->assertSee('<option value="price_drop" selected', false);

        if ($dropped->isNotEmpty()) {
            $response->assertSee(__('Eklediğinizden beri :amount düştü', ['amount' => money($dropped->first()->priceDrop())]));
        }
    }

    public function test_a_member_shares_and_stops_sharing(): void
    {
        $member = User::factory()->create();
        app(WishlistService::class)->add($this->product('kuru-gul'), null, $member);

        $this->actingAs($member)->post(route('wishlist.share'))
            ->assertStatus(303)
            ->assertRedirect(route('wishlist').'#paylas')
            ->assertSessionHas('status', 'Listeniz paylaşıma açıldı; bağlantıyı kopyalayıp gönderebilirsiniz.');

        $token = Wishlist::query()->where('user_id', $member->getKey())->value('share_token');
        $this->assertNotEmpty($token);
        $this->get(route('shared-wishlist', ['t' => $token]))->assertOk();

        $this->actingAs($member)->delete(route('wishlist.unshare'))
            ->assertStatus(303)
            ->assertSessionHas('status', 'Paylaşım kapatıldı; eski bağlantı artık çalışmıyor.');

        $this->assertNull(Wishlist::query()->where('user_id', $member->getKey())->value('share_token'));
        $this->get(route('shared-wishlist', ['t' => $token]))->assertNotFound();
    }

    public function test_a_guest_signs_in_before_sharing(): void
    {
        $this->post(route('wishlist.share'))
            ->assertStatus(303)
            ->assertRedirect(route('login'));

        $this->assertSame(route('wishlist').'#paylas', session('url.intended'));
    }

    public function test_a_member_sets_the_lists_alerts(): void
    {
        $elif = $this->elif();

        $this->actingAs($elif)->put(route('wishlist.notifications'), ['notify' => ['price_drop' => '1']])
            ->assertStatus(303)
            ->assertRedirect(route('wishlist').'#bildirimler')
            ->assertSessionHas('status', 'Bildirim tercihleriniz kaydedildi.');

        $preferences = (array) $elif->refresh()->notification_preferences;
        $this->assertTrue($preferences['price_drop']);
        $this->assertFalse($preferences['back_in_stock']);

        $this->put(route('wishlist.notifications'), [])->assertRedirect();
    }
}
