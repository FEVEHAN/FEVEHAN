<?php

namespace Tests\Feature\Mail;

use App\Mail\AbandonedCart;
use App\Mail\AbandonedCartReminder;
use App\Mail\BrowseAbandonment;
use App\Mail\FavouritesUpdate;
use App\Mail\FirstBurnCare;
use App\Mail\ReorderReminder;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Models\WishlistItem;
use Illuminate\Database\Eloquent\Collection;

/**
 * Reminders and suggestions (75-emails.md › Hatırlatma ve öneri) against
 * the design system, Turkish and English.
 */
class ReminderMailsTest extends MailTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seedShop();
    }

    private function elif(): User
    {
        return User::query()->where('email', 'elif.demir@fevehan.com')->firstOrFail();
    }

    /** Elif's cart: Amber ve Sedir (Orta · 220 g) and Beyaz Ada Çayı (20 çubuk). */
    private function cart(): Cart
    {
        $cart = Cart::factory()->create(['user_id' => $this->elif()->id, 'session_id' => null, 'email' => 'elif.demir@fevehan.com']);

        foreach ([['amber-ve-sedir', 'medium'], ['beyaz-ada-cayi', '20 çubuk']] as [$slug, $size]) {
            CartItem::factory()->create(['cart_id' => $cart->id, 'product_variant_id' => $this->variant($slug, $size)->id, 'quantity' => 1]);
        }

        return $cart;
    }

    private function order(): Order
    {
        return Order::query()->where('number', 'ORD-2026-000318')->firstOrFail();
    }

    public function test_abandoned_cart_matches_the_design_system(): void
    {
        $cart = $this->cart();

        $this->assertMatchesDesign(new AbandonedCart($cart));
        $this->assertMatchesDesign(new AbandonedCart($cart->fresh()), 'en');
    }

    public function test_abandoned_cart_reminder_matches_the_design_system(): void
    {
        $cart = $this->cart();
        $mail = new AbandonedCartReminder($cart);

        $this->assertTrue($mail->isMarketing());
        $this->assertMatchesDesign($mail);
        $this->assertMatchesDesign(new AbandonedCartReminder($cart->fresh()), 'en');
    }

    public function test_browse_abandonment_matches_the_design_system(): void
    {
        $product = $this->product('siyah-tutun');

        $this->assertMatchesDesign(new BrowseAbandonment($this->elif(), $product));
        $this->assertMatchesDesign(new BrowseAbandonment($this->elif(), $product->fresh()), 'en');
    }

    public function test_favourites_update_matches_the_design_system(): void
    {
        $favourite = fn (string $slug): Collection => WishlistItem::query()
            ->whereRelation('wishlist', 'user_id', $this->elif()->id)
            ->where('product_id', $this->product($slug)->id)
            ->with(['product.variants', 'variant'])
            ->get();
        $mail = new FavouritesUpdate($this->elif(), $favourite('kuru-gul'), $favourite('sabun-cicegi'));

        $this->assertTrue($mail->isMarketing());
        $mail->assertTo('elif.demir@fevehan.com');
        $this->assertMatchesDesign($mail);
        $this->assertMatchesDesign(new FavouritesUpdate($this->elif(), $favourite('kuru-gul'), $favourite('sabun-cicegi')), 'en');
    }

    public function test_reorder_reminder_matches_the_design_system(): void
    {
        $order = $this->order();
        $order->update(['placed_at' => '2026-10-14 10:00']);
        $item = fn (): OrderItem => $this->order()->items->firstOrFail(fn (OrderItem $item): bool => $item->product_id === $this->product('amber-ve-sedir')->id);

        $this->assertMatchesDesign(new ReorderReminder($this->elif(), $item()));
        $this->assertMatchesDesign(new ReorderReminder($this->elif(), $item()), 'en');
    }

    public function test_first_burn_care_matches_the_design_system(): void
    {
        $this->assertMatchesDesign(new FirstBurnCare($this->order()));
        $this->assertMatchesDesign(new FirstBurnCare($this->order()), 'en');
    }
}
