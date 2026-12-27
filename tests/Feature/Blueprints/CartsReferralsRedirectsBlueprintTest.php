<?php

namespace Tests\Feature\Blueprints;

use App\Domain\Loyalty\LoyaltyService;
use App\Domain\Loyalty\Referrals;
use App\Enums\PointEntryStatus;
use App\Enums\PointEntryType;
use App\Enums\ReferralStatus;
use App\Enums\UserRole;
use App\Filament\Resources\Carts\CartResource;
use App\Filament\Resources\Carts\Pages\ListCarts;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Filament\Resources\Customers\RelationManagers\PointEntriesRelationManager;
use App\Filament\Resources\Referrals\Pages\ListReferrals;
use App\Filament\Resources\Referrals\ReferralResource;
use App\Filament\Resources\Shared\Display;
use App\Filament\Resources\SlugRedirects\Pages\ListSlugRedirects;
use App\Filament\Resources\SlugRedirects\SlugRedirectResource;
use App\Models\Address;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PointEntry;
use App\Models\Product;
use App\Models\Referral;
use App\Models\SlugRedirect;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\Feature\Seo\RequestsSlashAddresses;
use Tests\TestCase;

/** docs/40-blueprints/carts.md, referrals.md, slug-redirects.md */
class CartsReferralsRedirectsBlueprintTest extends TestCase
{
    use ChecksBlueprint, RefreshDatabase, RequestsSlashAddresses;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_carts_open_for_admin_and_editor_only(): void
    {
        $this->assertOnlyRolesOpen(CartResource::getUrl('index'), [UserRole::Admin, UserRole::Editor]);
    }

    public function test_the_cart_list_has_no_create_view_or_edit_page_and_no_row_or_bulk_action(): void
    {
        $this->assertSame(['index'], array_keys(CartResource::getPages()));

        $this->actingAsAdmin();
        $cart = Cart::factory()->create();
        CartItem::factory()->create(['cart_id' => $cart->id]);

        Livewire::test(ListCarts::class)->assertTableActionDoesNotExist('delete')->assertTableActionDoesNotExist('edit');
    }

    public function test_the_cart_table_columns_filters_and_naming_of_the_customer(): void
    {
        $this->actingAsAdmin();
        $member = User::factory()->create(['first_name' => 'Selin', 'last_name' => 'Karaca']);
        $memberCart = Cart::factory()->create(['user_id' => $member->id, 'coupon_code' => 'HOSGELDIN', 'reminded_at' => now(), 'updated_at' => now()->subHours(3)]);
        $guestCart = Cart::factory()->create(['user_id' => null, 'email' => 'misafir@example.com', 'updated_at' => now()]);
        $anonymous = Cart::factory()->create(['user_id' => null, 'email' => null, 'updated_at' => now()]);
        $empty = Cart::factory()->create();

        foreach ([$memberCart, $guestCart, $anonymous] as $cart) {
            CartItem::factory()->create(['cart_id' => $cart->id]);
        }

        $this->assertListHas(ListCarts::class, columns: ['customer', 'items_count', 'subtotal', 'coupon_code', 'reminded_at', 'updated_at'], filters: ['member', 'abandoned']);

        Livewire::test(ListCarts::class)
            ->assertCanSeeTableRecords([$memberCart, $guestCart, $anonymous])
            ->assertCanNotSeeTableRecords([$empty])
            ->assertTableColumnStateSet('customer', 'Selin Karaca', $memberCart)
            ->assertTableColumnStateSet('customer', 'misafir@example.com', $guestCart)
            ->assertTableColumnStateSet('customer', 'Misafir', $anonymous)
            ->assertTableColumnStateSet('items_count', 1, $memberCart)
            ->assertTableColumnStateSet('reminded_at', true, $memberCart)
            ->assertTableColumnStateSet('reminded_at', false, $guestCart)
            ->filterTable('member', true)->assertCanSeeTableRecords([$memberCart])->assertCanNotSeeTableRecords([$guestCart, $anonymous])
            ->filterTable('member', false)->assertCanSeeTableRecords([$guestCart, $anonymous])->assertCanNotSeeTableRecords([$memberCart])
            ->resetTableFilters()
            ->filterTable('abandoned')->assertCanSeeTableRecords([$memberCart])->assertCanNotSeeTableRecords([$guestCart])
            ->resetTableFilters()
            ->searchTable('Karaca')->assertCanSeeTableRecords([$memberCart])->assertCanNotSeeTableRecords([$guestCart])
            ->searchTable('misafir@example')->assertCanSeeTableRecords([$guestCart])->assertCanNotSeeTableRecords([$memberCart]);
    }

    public function test_the_cart_amount_is_the_subtotal_in_lira_and_the_page_size_choices(): void
    {
        $this->actingAsAdmin();
        $cart = Cart::factory()->create();
        CartItem::factory()->create(['cart_id' => $cart->id]);

        $component = Livewire::test(ListCarts::class);
        $this->assertSame([25, 50, 100], $component->instance()->getTable()->getPaginationPageOptions());
        $component->assertTableColumnStateSet('subtotal', Display::money($cart->fresh()->subtotal), $cart);
    }

    public function test_referrals_open_for_admin_and_editor_only_and_are_read_only(): void
    {
        $this->assertOnlyRolesOpen(ReferralResource::getUrl('index'), [UserRole::Admin, UserRole::Editor]);
        $this->assertSame(['index'], array_keys(ReferralResource::getPages()));
    }

    public function test_the_referral_table_columns_status_filter_and_search(): void
    {
        $this->actingAsAdmin();
        $referrer = User::factory()->create(['first_name' => 'Elif', 'last_name' => 'Demir']);
        $opened = Referral::factory()->create(['referrer_id' => $referrer->id, 'status' => 'opened']);
        $rewarded = Referral::factory()->create(['status' => 'rewarded', 'points' => 250, 'rewarded_at' => now()]);

        $this->assertListHas(ListReferrals::class, columns: ['referrer.full_name', 'referred_name', 'status', 'points', 'order.number', 'opened_at', 'rewarded_at'], filters: ['status']);

        Livewire::test(ListReferrals::class)
            ->assertCanSeeTableRecords([$opened, $rewarded])
            ->assertTableColumnStateSet('referrer.full_name', 'Elif Demir', $opened)
            ->assertTableColumnStateSet('points', 250, $rewarded)
            ->filterTable('status', 'rewarded')->assertCanSeeTableRecords([$rewarded])->assertCanNotSeeTableRecords([$opened])
            ->resetTableFilters()
            ->searchTable('Elif')->assertCanSeeTableRecords([$opened])->assertCanNotSeeTableRecords([$rewarded]);
    }

    public function test_slug_redirects_open_for_admin_and_editor_and_only_the_admin_deletes(): void
    {
        $this->assertOnlyRolesOpen(SlugRedirectResource::getUrl('index'), [UserRole::Admin, UserRole::Editor]);

        $redirect = SlugRedirect::factory()->create();

        $this->actingAsAdmin(UserRole::Editor);
        Livewire::test(ListSlugRedirects::class)->assertTableActionHidden('delete', $redirect);

        $this->actingAsAdmin();
        Livewire::test(ListSlugRedirects::class)->callAction(TestAction::make('delete')->table($redirect));
        $this->assertModelMissing($redirect);
    }

    public function test_the_redirect_table_columns_filters_and_bulk_delete(): void
    {
        $this->actingAsAdmin();
        $product = Product::factory()->withDefaultVariant()->create();
        $redirect = SlugRedirect::factory()->create(['locale' => 'tr', 'slug' => 'eski-adres', 'sluggable_type' => Product::class, 'sluggable_id' => $product->getKey()]);
        $other = SlugRedirect::factory()->create(['locale' => 'en', 'sluggable_type' => Category::class]);

        $this->assertListHas(ListSlugRedirects::class, columns: ['slug', 'locale', 'sluggable_type', 'target', 'created_at'], filters: ['locale', 'sluggable_type'], rowActions: ['delete'], bulkActions: ['delete']);
        $this->assertSame([25, 50, 100], Livewire::test(ListSlugRedirects::class)->instance()->getTable()->getPaginationPageOptions());

        Livewire::test(ListSlugRedirects::class)
            ->assertTableColumnFormattedStateSet('slug', '/eski-adres/', $redirect)
            ->assertTableColumnFormattedStateSet('sluggable_type', 'Ürün', $redirect)
            ->assertTableColumnFormattedStateSet('locale', 'TR', $redirect)
            ->filterTable('locale', 'en')->assertCanSeeTableRecords([$other])->assertCanNotSeeTableRecords([$redirect])
            ->resetTableFilters()
            ->filterTable('sluggable_type', Product::class)->assertCanSeeTableRecords([$redirect])->assertCanNotSeeTableRecords([$other])
            ->resetTableFilters()
            ->searchTable('eski-adres')->assertCanSeeTableRecords([$redirect])->assertCanNotSeeTableRecords([$other])
            ->searchTable('')
            ->selectTableRecords([$redirect->getKey(), $other->getKey()])->callAction(TestAction::make('delete')->table()->bulk());

        $this->assertSame(0, SlugRedirect::query()->count());
    }

    public function test_a_redirect_whose_record_is_gone_says_so_and_a_live_one_shows_its_current_address(): void
    {
        $this->actingAsAdmin();
        $product = Product::factory()->withDefaultVariant()->create();
        $live = SlugRedirect::factory()->create(['locale' => 'tr', 'sluggable_type' => Product::class, 'sluggable_id' => $product->getKey()]);
        $gone = SlugRedirect::factory()->create(['locale' => 'tr', 'sluggable_type' => Product::class, 'sluggable_id' => 999999]);

        Livewire::test(ListSlugRedirects::class)
            ->assertTableColumnStateSet('target', '/'.$product->translate('slug', 'tr').'/', $live)
            ->assertTableColumnStateSet('target', 'Kayıt silinmiş', $gone);
    }

    public function test_an_old_address_moves_to_the_record_and_a_deleted_one_answers_404(): void
    {
        $this->actingAsAdmin();
        $product = Product::factory()->withDefaultVariant()->create();
        $redirect = SlugRedirect::factory()->create(['locale' => 'tr', 'slug' => 'eski-kok-adres', 'sluggable_type' => Product::class, 'sluggable_id' => $product->getKey()]);

        $this->get('/eski-kok-adres/')->assertStatus(301)->assertRedirect('/'.$product->translate('slug', 'tr').'/');
        $this->get('/eski-kok-adres/?view=quick')->assertStatus(301)->assertRedirect('/'.$product->translate('slug', 'tr').'/?view=quick');

        $redirect->delete();

        $this->get('/eski-kok-adres/')->assertNotFound();
    }

    public function test_opening_an_invite_writes_an_opened_referral_with_the_friends_short_name(): void
    {
        $referrer = User::factory()->create();
        $friend = User::factory()->create(['first_name' => 'Deniz', 'last_name' => 'Yılmaz']);

        app(Referrals::class)->attach($friend, $referrer);

        $referral = Referral::query()->where('referrer_id', $referrer->id)->firstOrFail();
        $this->assertSame('opened', $referral->status->value);
        $this->assertSame('Deniz Y.', $referral->referred_name);
        $this->assertNotNull($referral->opened_at);
        $this->assertNull($referral->rewarded_at);
    }

    public function test_changing_a_slug_writes_the_old_address_as_a_redirect(): void
    {
        $this->actingAsAdmin();
        $category = Category::factory()->create();
        $old = $category->translate('slug', 'tr');

        Livewire::test(EditCategory::class, ['record' => $category->getRouteKey()])
            ->fillForm(['slug' => ['tr' => 'yepyeni-adres']])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue(SlugRedirect::query()->where('slug', $old)->where('locale', 'tr')->exists());
    }

    private function friendOrder(User $friend, array $state = []): Order
    {
        $order = Order::factory()->for($friend)->create(array_merge(['subtotal' => 100000, 'grand_total' => 100000, 'points_rate' => 1.0], $state));
        OrderItem::factory()->for($order)->create(['unit_price' => 100000, 'quantity' => 1, 'line_total' => 100000]);

        return $order->fresh();
    }

    /** carts satır 7. */
    public function test_the_cart_model_has_the_documented_fields_and_items(): void
    {
        foreach (['user_id', 'session_id', 'email', 'coupon_code', 'points', 'gift_wrap', 'gift_message', 'gift_receipt', 'gift_card_code', 'locale', 'checkout_started_at', 'reminded_at'] as $column) {
            $this->assertTrue(Schema::hasColumn('carts', $column), $column);
        }
        $this->assertInstanceOf(HasMany::class, Cart::factory()->create()->items());
    }

    /** carts satır 21: hatırlatma yalnız zamanlanmış otomasyonla. */
    public function test_the_abandoned_cart_reminder_is_only_a_scheduled_automation_and_the_panel_has_no_send_action(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event): bool => str_contains((string) $event->command, 'automations:abandoned-carts'));
        $this->assertNotNull($event);
        $this->assertSame('*/10 * * * *', $event->expression);

        $this->actingAsAdmin();
        CartItem::factory()->create(['cart_id' => Cart::factory()->create()->id]);
        Livewire::test(ListCarts::class)->assertTableActionDoesNotExist('delete')->assertTableActionDoesNotExist('edit');
    }

    /** referrals satır 7. */
    public function test_the_referral_model_has_the_documented_fields_and_the_four_statuses(): void
    {
        foreach (['referrer_id', 'referred_user_id', 'referred_name', 'referred_email', 'order_id', 'status', 'points', 'opened_at', 'ordered_at', 'delivered_at', 'rewarded_at'] as $column) {
            $this->assertTrue(Schema::hasColumn('referrals', $column), $column);
        }
        $this->assertSame(['opened', 'pending', 'rewarded', 'cancelled'], array_map(fn ($s) => $s->value, ReferralStatus::cases()));
        $this->assertFalse(ReferralResource::canCreate());
    }

    public function test_the_reward_is_written_once_when_the_friends_first_order_is_final(): void
    {
        $referrer = User::factory()->create();
        $friend = User::factory()->create(['referred_by_id' => $referrer->getKey()]);
        $referral = Referral::factory()->create(['referrer_id' => $referrer->getKey(), 'referred_user_id' => $friend->getKey(), 'referred_email' => $friend->email, 'status' => 'opened']);

        $service = app(LoyaltyService::class);
        $service->finalize($this->friendOrder($friend));
        $service->finalize($this->friendOrder($friend));

        $referral->refresh();
        $this->assertSame(ReferralStatus::Rewarded, $referral->status);
        $this->assertSame(250, $referral->points);
        $this->assertSame(1, PointEntry::query()->where('user_id', $referrer->getKey())->where('type', PointEntryType::Referral)->count());
        $this->assertSame(250, $service->account($referrer)->fresh()->balance_available);
    }

    public function test_no_reward_before_the_order_is_final_and_a_referral_to_the_referrers_own_address_is_cancelled(): void
    {
        $referrer = User::factory()->create();
        $friend = User::factory()->create(['referred_by_id' => $referrer->getKey()]);
        $referral = Referral::factory()->create(['referrer_id' => $referrer->getKey(), 'referred_user_id' => $friend->getKey(), 'referred_email' => $friend->email, 'status' => 'opened']);
        $address = Address::factory()->create(['user_id' => $referrer->getKey()]);
        $order = $this->friendOrder($friend, ['shipping_address' => ['line' => $address->line, 'district' => $address->district?->name ?? '']]);

        $this->assertSame(ReferralStatus::Opened, $referral->fresh()->status);
        $this->assertSame(0, PointEntry::query()->where('type', PointEntryType::Referral)->count());

        app(LoyaltyService::class)->finalize($order);

        $this->assertSame(ReferralStatus::Cancelled, $referral->fresh()->status);
        $this->assertSame(0, PointEntry::query()->where('type', PointEntryType::Referral)->count());
    }

    public function test_a_referrer_stops_earning_after_the_yearly_cap(): void
    {
        $referrer = User::factory()->create();
        foreach (range(1, (int) config('loyalty.referral_yearly_cap')) as $i) {
            PointEntry::query()->create(['user_id' => $referrer->getKey(), 'type' => PointEntryType::Referral, 'status' => PointEntryStatus::Available, 'points' => 250, 'remaining' => 250, 'expires_at' => now()->addYear(), 'available_at' => now(), 'idempotency_key' => 'seed:referral:'.$i]);
        }
        $friend = User::factory()->create(['referred_by_id' => $referrer->getKey()]);
        $referral = Referral::factory()->create(['referrer_id' => $referrer->getKey(), 'referred_user_id' => $friend->getKey(), 'referred_email' => $friend->email, 'status' => 'opened']);

        app(LoyaltyService::class)->finalize($this->friendOrder($friend));

        $this->assertSame(ReferralStatus::Pending, $referral->fresh()->status);
        $this->assertSame((int) config('loyalty.referral_yearly_cap'), PointEntry::query()->where('user_id', $referrer->getKey())->where('type', PointEntryType::Referral)->count());
    }

    /** referrals satır 19: puan sistemce yazılır; elle düzeltme Puan Düzelt ile. */
    public function test_the_panel_writes_no_referral_points_and_a_manual_fix_goes_through_the_customers_point_tab(): void
    {
        $this->actingAsAdmin();
        Referral::factory()->create();
        Livewire::test(ListReferrals::class)->assertTableActionDoesNotExist('edit')->assertTableActionDoesNotExist('delete');
        $this->assertTrue((new \ReflectionClass(PointEntriesRelationManager::class))->hasMethod('table'));
        $this->assertStringContainsString('adjustPoints', file_get_contents((new \ReflectionClass(PointEntriesRelationManager::class))->getFileName()));
    }
}
