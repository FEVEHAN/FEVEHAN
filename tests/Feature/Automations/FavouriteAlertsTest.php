<?php

namespace Tests\Feature\Automations;

use App\Domain\Notifications\Notifier;
use App\Mail\AbandonedCart;
use App\Mail\FavouritesUpdate;
use App\Models\Cart;
use App\Models\NotificationLog;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\StockAlert;
use App\Models\User;
use App\Models\Wishlist;
use App\Models\WishlistItem;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Favori Bildirimi (40-automations.md, decision 0163): a favourite that is
 * cheaper than when it was saved, or on sale again after selling out,
 * reaches the member who wants to hear it: once, all of them in one e-mail.
 */
class FavouriteAlertsTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('tr');
        $this->travelTo('2026-12-18 11:00:00');
        Mail::fake();
    }

    /** @param  array<string, mixed>  $preferences */
    private function member(array $preferences = [], bool $consent = true): User
    {
        return User::factory()->create([
            'marketing_email' => $consent,
            'marketing_consented_at' => $consent ? now()->subYear() : null,
            'notification_preferences' => $preferences,
        ]);
    }

    /** A favourite saved today at 1.000 TL, its size in stock. */
    private function favourite(User $user, int $stock = 10): WishlistItem
    {
        $product = Product::factory()->create(['status' => 'active', 'availability' => 'available', 'published_at' => now()->subYear()]);
        $variant = ProductVariant::factory()->asDefault()->for($product)->create(['price' => 100000, 'stock' => $stock]);

        return WishlistItem::factory()->create([
            'wishlist_id' => Wishlist::query()->firstOrCreate(['user_id' => $user->id])->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'added_price' => 100000,
        ]);
    }

    private function scan(): void
    {
        $this->artisan('automations:favourites')->assertSuccessful();
    }

    public function test_a_lower_price_is_told_once_and_again_only_when_it_falls_further(): void
    {
        $item = $this->favourite($this->member());
        $this->scan();
        Mail::assertNothingQueued();

        $item->variant->update(['price' => 90000]);
        $this->travel(1)->day();
        $this->scan();
        Mail::assertQueued(FavouritesUpdate::class, 1);
        Mail::assertQueued(FavouritesUpdate::class, fn (FavouritesUpdate $mail): bool => $mail->cheaper->sole()->is($item) && $mail->restocked->isEmpty());
        $this->assertSame(90000, $item->fresh()->alerted_price);

        $this->travel(1)->day();
        $this->scan();
        $item->variant->update(['price' => 95000]);
        $this->travel(1)->day();
        $this->scan();
        Mail::assertQueued(FavouritesUpdate::class, 1);

        $item->variant->update(['price' => 80000]);
        $this->travel(1)->day();
        $this->scan();
        Mail::assertQueued(FavouritesUpdate::class, 2);
    }

    public function test_a_price_back_at_the_saved_one_makes_the_next_fall_news_again(): void
    {
        $item = $this->favourite($this->member());
        $item->forceFill(['alerted_price' => 90000])->save();
        $this->scan();
        $this->assertNull($item->fresh()->alerted_price);

        $item->variant->update(['price' => 90000]);
        $this->travel(1)->day();
        $this->scan();

        Mail::assertQueued(FavouritesUpdate::class, 1);
    }

    public function test_a_sold_out_favourite_is_told_when_it_can_be_bought_again(): void
    {
        $item = $this->favourite($this->member(), stock: 0);
        $this->scan();
        Mail::assertNothingQueued();
        $this->assertNotNull($item->fresh()->unavailable_at);

        $item->variant->update(['stock' => 5]);
        $this->travel(1)->day();
        $this->scan();
        $this->travel(1)->day();
        $this->scan();

        Mail::assertQueued(FavouritesUpdate::class, 1);
        Mail::assertQueued(FavouritesUpdate::class, fn (FavouritesUpdate $mail): bool => $mail->restocked->sole()->is($item) && $mail->cheaper->isEmpty());
        $this->assertNull($item->fresh()->unavailable_at);
    }

    public function test_everything_that_changed_goes_in_one_email_and_the_subject_says_how_many(): void
    {
        $member = $this->member();
        $cheaper = $this->favourite($member);
        $restocked = $this->favourite($member, stock: 0);
        $this->scan();

        $cheaper->variant->update(['price' => 90000]);
        $restocked->variant->update(['stock' => 5]);
        $this->travel(1)->day();
        $this->scan();

        Mail::assertQueued(FavouritesUpdate::class, 1);
        Mail::assertQueued(FavouritesUpdate::class, fn (FavouritesUpdate $mail): bool => $mail->hasTo($member->email)
            && $mail->hasSubject('Favorilerinizde 2 Değişiklik Var')
            && $mail->cheaper->sole()->is($cheaper)
            && $mail->restocked->sole()->is($restocked));
    }

    public function test_the_subject_of_a_single_favourite_carries_its_name(): void
    {
        $item = $this->favourite($this->member())->load(['product.variants', 'variant']);
        $item->product->setTranslation('name', 'tr', 'Kuru Gül');
        $item->variant->price = 90000;
        $none = $item->newCollection();
        $one = $item->newCollection([$item]);
        $two = $item->newCollection([$item, $item]);

        $this->assertSame('Kuru Gül Şimdi '.money(90000), (new FavouritesUpdate($item->wishlist->user, $one, $none))->subjectLine());
        $this->assertSame('Kuru Gül Yeniden Stokta', (new FavouritesUpdate($item->wishlist->user, $none, $one))->subjectLine());
        $this->assertSame('2 Favorinizin Fiyatı Düştü', (new FavouritesUpdate($item->wishlist->user, $two, $none))->subjectLine());
        $this->assertSame('2 Favoriniz Yeniden Stokta', (new FavouritesUpdate($item->wishlist->user, $none, $two))->subjectLine());
    }

    public function test_without_the_email_consent_nothing_goes_and_a_return_is_not_told_later(): void
    {
        $member = $this->member(consent: false);
        $cheaper = $this->favourite($member);
        $cheaper->variant->update(['price' => 90000]);
        $restocked = $this->favourite($member, stock: 0);
        $this->scan();
        $restocked->variant->update(['stock' => 5]);
        $this->travel(1)->day();
        $this->scan();

        Mail::assertNothingQueued();
        $this->assertSame(0, NotificationLog::query()->count());

        $member->forceFill(['marketing_email' => true, 'marketing_consented_at' => now()])->save();
        $this->travel(1)->day();
        $this->scan();

        Mail::assertQueued(FavouritesUpdate::class, fn (FavouritesUpdate $mail): bool => $mail->cheaper->sole()->is($cheaper) && $mail->restocked->isEmpty());
    }

    public function test_each_kind_of_news_has_its_own_switch(): void
    {
        $member = $this->member(['price_drop' => false, 'back_in_stock' => true]);
        $cheaper = $this->favourite($member);
        $cheaper->variant->update(['price' => 90000]);
        $restocked = $this->favourite($member, stock: 0);
        $this->scan();
        $restocked->variant->update(['stock' => 5]);
        $this->travel(1)->day();
        $this->scan();

        Mail::assertQueued(FavouritesUpdate::class, 1);
        Mail::assertQueued(FavouritesUpdate::class, fn (FavouritesUpdate $mail): bool => $mail->cheaper->isEmpty() && $mail->restocked->sole()->is($restocked));

        $other = $this->member(['price_drop' => true, 'back_in_stock' => false]);
        $back = $this->favourite($other, stock: 0);
        $this->travel(1)->day();
        $this->scan();
        $back->variant->update(['stock' => 5]);
        $this->travel(1)->day();
        $this->scan();

        Mail::assertNotQueued(FavouritesUpdate::class, fn (FavouritesUpdate $mail): bool => $mail->hasTo($other->email));
    }

    public function test_a_return_already_told_by_the_stock_alert_is_not_repeated(): void
    {
        $member = $this->member();
        $item = $this->favourite($member, stock: 0);
        $this->scan();

        $item->variant->update(['stock' => 5]);
        $this->travel(1)->day();
        StockAlert::factory()->notified()->create(['email' => $member->email, 'user_id' => $member->id, 'product_id' => $item->product_id]);
        $this->scan();

        Mail::assertNotQueued(FavouritesUpdate::class);
        $this->assertNull($item->fresh()->unavailable_at);
    }

    public function test_what_the_daily_limit_held_back_goes_the_next_day(): void
    {
        $member = $this->member();
        $item = $this->favourite($member);
        $item->variant->update(['price' => 90000]);
        $cart = Cart::factory()->forCustomer($member)->create();
        app(Notifier::class)->send('abandoned-cart', $member->email, new AbandonedCart($cart), $member, 'abandoned-cart:first');

        $this->scan();
        Mail::assertNotQueued(FavouritesUpdate::class);
        $this->assertNull($item->fresh()->alerted_price);

        $this->travel(1)->day();
        $this->travel(5)->minutes();
        $this->scan();
        Mail::assertQueued(FavouritesUpdate::class, 1);
    }

    public function test_the_panel_can_switch_it_off(): void
    {
        Setting::put('automations.favourites', ['enabled' => false]);
        $this->favourite($this->member())->variant->update(['price' => 90000]);

        $this->scan();

        Mail::assertNothingQueued();
    }

    public function test_it_runs_every_day_at_eleven(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event): bool => Str::endsWith((string) $event->command, 'automations:favourites'));

        $this->assertSame('0 11 * * *', $event?->expression);
    }
}
