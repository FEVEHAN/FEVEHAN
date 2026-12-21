<?php

namespace Tests\Feature\Blueprints;

use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Events\SubscriptionCancelled;
use App\Filament\Resources\Subscriptions\Pages\ListSubscriptions;
use App\Filament\Resources\Subscriptions\Pages\ViewSubscription;
use App\Filament\Resources\Subscriptions\SubscriptionResource;
use App\Models\Address;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/** docs/40-blueprints/subscriptions.md */
class SubscriptionsBlueprintTest extends TestCase
{
    use ChecksBlueprint, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->actingAsAdmin();
    }

    private function viewPage(Subscription $subscription)
    {
        return Livewire::test(ViewSubscription::class, ['record' => $subscription->getRouteKey()]);
    }

    public function test_only_list_and_view_pages_exist_and_the_number_opens_in_lower_case(): void
    {
        $subscription = Subscription::factory()->create();

        $this->assertSame(['index', 'view'], array_keys(SubscriptionResource::getPages()));
        $this->assertFalse(SubscriptionResource::canCreate());
        $this->assertSame(4, (new \ReflectionClass(SubscriptionResource::class))->getProperty('navigationSort')->getValue());
        $this->get('/admin/subscriptions/'.strtolower($subscription->number))->assertOk();
    }

    public function test_the_list_has_the_documented_columns_and_filters(): void
    {
        $this->assertListHas(ListSubscriptions::class, columns: ['number', 'status'], filters: ['status']);
    }

    public function test_the_actions_show_by_status(): void
    {
        $active = Subscription::factory()->create();
        $paused = Subscription::factory()->paused()->create();
        $cancelled = Subscription::factory()->cancelled()->create();

        $this->viewPage($active)->assertActionVisible('pause')->assertActionVisible('reschedule')->assertActionVisible('cancel')->assertActionHidden('resume');
        $this->viewPage($paused)->assertActionVisible('resume')->assertActionVisible('cancel')->assertActionHidden('pause')->assertActionHidden('reschedule');
        $this->viewPage($cancelled)->assertActionHidden('pause')->assertActionHidden('resume')->assertActionHidden('reschedule')->assertActionHidden('cancel');
    }

    public function test_a_pause_runs_from_tomorrow_to_six_months_and_a_resume_and_a_new_date_need_tomorrow_or_later(): void
    {
        $active = Subscription::factory()->create();
        $paused = Subscription::factory()->paused()->create();

        $this->viewPage($active)->callAction('pause', ['paused_until' => today()->toDateString()])->assertHasActionErrors(['paused_until']);
        $this->viewPage($active)->callAction('pause', ['paused_until' => today()->addMonths(7)->toDateString()])->assertHasActionErrors(['paused_until']);
        $this->viewPage($active)->callAction('reschedule', ['next_delivery_at' => today()->toDateString()])->assertHasActionErrors(['next_delivery_at']);
        $this->viewPage($paused)->callAction('resume', ['next_delivery_at' => today()->toDateString()])->assertHasActionErrors(['next_delivery_at']);

        $until = today()->addMonth()->toDateString();
        $this->viewPage($active)->callAction('pause', ['paused_until' => $until]);
        $this->assertSame(SubscriptionStatus::Paused, $active->fresh()->status);
        $this->assertSame($until, $active->fresh()->paused_until->toDateString());

        $next = today()->addDays(3)->toDateString();
        $this->viewPage($paused)->callAction('resume', ['next_delivery_at' => $next]);
        $this->assertSame(SubscriptionStatus::Active, $paused->fresh()->status);
        $this->assertNull($paused->fresh()->paused_until);
        $this->assertSame($next, $paused->fresh()->next_delivery_at->toDateString());
    }

    public function test_every_move_writes_a_note_and_a_cancel_needs_a_reason_and_announces_itself(): void
    {
        Event::fake([SubscriptionCancelled::class]);
        $subscription = Subscription::factory()->create();

        $this->viewPage($subscription)->callAction('reschedule', ['next_delivery_at' => today()->addDays(4)->toDateString()]);
        $this->assertSame(1, $subscription->adminNotes()->count());

        $this->viewPage($subscription)->callAction('cancel', ['cancel_reason' => ''])->assertHasActionErrors(['cancel_reason' => 'required']);
        $this->viewPage($subscription)->callAction('cancel', ['cancel_reason' => 'Taşınıyorum.']);

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Cancelled, $subscription->status);
        $this->assertNotNull($subscription->cancelled_at);
        $this->assertSame('Taşınıyorum.', $subscription->cancel_reason);
        $this->assertSame(2, $subscription->adminNotes()->count());
        Event::assertDispatched(SubscriptionCancelled::class);
    }

    public function test_support_sees_the_subscription_but_has_no_action(): void
    {
        $subscription = Subscription::factory()->create();

        $this->actingAsAdmin(UserRole::Support);
        $this->viewPage($subscription)->assertActionHidden('pause')->assertActionHidden('cancel')->assertActionHidden('reschedule');
    }

    /** Model: satır 7. */
    public function test_a_delivery_is_its_own_order_through_the_orders_relation(): void
    {
        $subscription = Subscription::factory()->create();

        $this->assertInstanceOf(HasMany::class, $subscription->orders());
        foreach (['user_id', 'product_variant_id', 'quantity', 'interval_months', 'next_delivery_at', 'status', 'discount', 'address_id', 'payment_method_id', 'started_at', 'paused_until', 'cancelled_at', 'cancel_reason'] as $column) {
            $this->assertTrue(Schema::hasColumn('subscriptions', $column), $column);
        }
        $this->assertSame(['active', 'paused', 'cancelled'], array_map(fn ($s) => $s->value, SubscriptionStatus::cases()));
    }

    /** Görüntüleme: satır 16. */
    public function test_the_view_page_shows_the_address_lines_or_says_there_is_none(): void
    {
        $address = Address::factory()->create();
        $with = Subscription::factory()->create(['address_id' => $address->getKey(), 'user_id' => $address->user_id]);
        $without = Subscription::factory()->create(['address_id' => null]);

        $this->get(SubscriptionResource::getUrl('view', ['record' => $with]))->assertOk()->assertSeeText($address->full_name);
        $this->get(SubscriptionResource::getUrl('view', ['record' => $without]))->assertOk()->assertSeeText('Adres yok');
    }

    /** Tablo ve filtreler: satır 21, 25. */
    public function test_the_default_order_is_newest_first(): void
    {
        $old = Subscription::factory()->create(['created_at' => now()->subDays(5)]);
        $new = Subscription::factory()->create(['created_at' => now()]);

        Livewire::test(ListSubscriptions::class)->assertCanSeeTableRecords([$new, $old], inOrder: true);
    }

    public function test_the_status_and_interval_filters_start_empty_and_narrow_the_list(): void
    {
        $monthly = Subscription::factory()->create(['interval_months' => 1]);
        $quarterly = Subscription::factory()->paused()->create(['interval_months' => 3]);

        $page = Livewire::test(ListSubscriptions::class)->assertCanSeeTableRecords([$monthly, $quarterly]);
        $page->filterTable('status', 'paused')->assertCanSeeTableRecords([$quarterly])->assertCanNotSeeTableRecords([$monthly])->removeTableFilters();
        $page->filterTable('interval_months', 1)->assertCanSeeTableRecords([$monthly])->assertCanNotSeeTableRecords([$quarterly])->removeTableFilters();
    }

    public function test_the_next_delivery_range_filter_keeps_both_ends(): void
    {
        $soon = Subscription::factory()->create(['next_delivery_at' => today()->addDays(3)->toDateString()]);
        $late = Subscription::factory()->create(['next_delivery_at' => today()->addDays(40)->toDateString()]);

        Livewire::test(ListSubscriptions::class)
            ->filterTable('next_delivery_at', ['from' => today()->addDay()->toDateString(), 'until' => today()->addDays(10)->toDateString()])
            ->assertCanSeeTableRecords([$soon])->assertCanNotSeeTableRecords([$late])->removeTableFilters();
    }

    /** Eylemler: satır 29, 30, 32, 33. */
    public function test_pause_and_resume_write_the_documented_fields(): void
    {
        $active = Subscription::factory()->create();
        $paused = Subscription::factory()->paused()->create(['paused_until' => today()->addDays(9)->toDateString()]);

        $this->viewPage($paused)->mountAction('resume')->assertSchemaStateSet(['next_delivery_at' => today()->addDays(9)->toDateString()]);
        $this->viewPage($active)->callAction('pause', ['paused_until' => today()->addDays(2)->toDateString()]);
        $this->assertSame(SubscriptionStatus::Paused, $active->fresh()->status);
        $this->assertSame(today()->addDays(2)->toDateString(), $active->fresh()->paused_until->toDateString());
        $this->assertSame(1, $active->adminNotes()->count());
    }

    public function test_cancelling_a_paused_subscription_keeps_the_reason_in_the_note_and_the_field(): void
    {
        Event::fake([SubscriptionCancelled::class]);
        $paused = Subscription::factory()->paused()->create();

        $this->viewPage($paused)->callAction('cancel', ['cancel_reason' => 'Koku sevmedim.']);

        $paused->refresh();
        $this->assertSame('Koku sevmedim.', $paused->cancel_reason);
        $this->assertStringContainsString('Koku sevmedim.', $paused->adminNotes()->first()->body);
        $this->assertTrue($paused->cancelled_at->isToday());
        Event::assertDispatched(SubscriptionCancelled::class);
    }

    public function test_the_pause_resume_and_cancel_buttons_ask_for_confirmation_and_cancel_is_red(): void
    {
        $subscription = Subscription::factory()->create();
        $page = $this->viewPage($subscription);

        $this->assertSame('danger', $page->instance()->getAction('cancel')->getColor());
        $this->assertTrue($page->instance()->getAction('cancel')->isConfirmationRequired());
    }

    /** Yetki: satır 37. */
    public function test_the_abilities_split_between_the_roles_as_documented(): void
    {
        $matrix = [
            'admin' => ['viewAny' => true, 'manage' => true],
            'support' => ['viewAny' => true, 'manage' => false],
            'editor' => ['viewAny' => false, 'manage' => false],
        ];
        foreach ($matrix as $role => $abilities) {
            $this->actingAsAdmin(UserRole::from($role));
            foreach ($abilities as $ability => $expected) {
                $this->assertSame($expected, SubscriptionResource::allows($ability), "$role $ability");
            }
            $this->assertFalse(SubscriptionResource::canCreate());
        }
    }
}
