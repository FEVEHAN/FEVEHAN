<?php

namespace Tests\Feature\Admin\Sales;

use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Events\SubscriptionCancelled;
use App\Filament\Resources\Subscriptions\Pages\ListSubscriptions;
use App\Filament\Resources\Subscriptions\Pages\ViewSubscription;
use App\Filament\Resources\Subscriptions\SubscriptionResource;
use App\Models\Subscription;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\Feature\Admin\Sales\Concerns\ActsAsPanelUser;
use Tests\TestCase;

class SubscriptionResourceTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_admin_sees_the_list_and_opens_a_subscription_by_its_number(): void
    {
        $this->actingAsAdmin();
        $subscription = Subscription::factory()->create();

        $this->get(SubscriptionResource::getUrl('index'))->assertOk()->assertSee($subscription->number);

        $url = SubscriptionResource::getUrl('view', ['record' => $subscription]);
        $this->assertStringEndsWith('/'.strtolower($subscription->number), $url);

        $this->get($url)->assertOk()->assertSee($subscription->number)->assertSee('2 Ayda Bir');
    }

    public function test_customer_and_editor_are_forbidden(): void
    {
        $subscription = Subscription::factory()->create();

        $this->actingAsCustomer();
        $this->get(SubscriptionResource::getUrl('index'))->assertForbidden();

        $this->actingAsAdmin(UserRole::Editor);
        $this->get(SubscriptionResource::getUrl('view', ['record' => $subscription]))->assertForbidden();
    }

    public function test_cancelling_keeps_the_reason_and_dispatches_the_event(): void
    {
        Event::fake([SubscriptionCancelled::class]);
        $admin = $this->actingAsAdmin();
        $subscription = Subscription::factory()->create();

        Livewire::test(ViewSubscription::class, ['record' => $subscription->getRouteKey()])
            ->callAction('cancel', data: ['cancel_reason' => 'Müşteri taşındı.'])
            ->assertHasNoFormErrors();

        $note = $subscription->adminNotes()->sole();
        $this->assertSame($admin->getKey(), $note->user_id, 'The note names who cancelled it.');
        $this->assertSame('İptal edildi: Müşteri taşındı.', $note->body);

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Cancelled, $subscription->status);
        $this->assertSame('Müşteri taşındı.', $subscription->cancel_reason);
        $this->assertNotNull($subscription->cancelled_at);

        Event::assertDispatched(SubscriptionCancelled::class, fn (SubscriptionCancelled $event): bool => $event->subscription->is($subscription));
    }

    public function test_pausing_and_resuming(): void
    {
        $admin = $this->actingAsAdmin();
        $subscription = Subscription::factory()->create(['payment_attempts' => 3, 'payment_failed_at' => now()->subDays(3)]);
        $until = today()->addMonth()->toDateString();
        $next = today()->addMonth()->addDays(3)->toDateString();

        Livewire::test(ListSubscriptions::class)
            ->callAction(TestAction::make('pause')->table($subscription), data: ['paused_until' => $until])
            ->assertHasNoFormErrors();

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Paused, $subscription->status);
        $this->assertSame($until, $subscription->paused_until->toDateString());

        Livewire::test(ListSubscriptions::class)
            ->callAction(TestAction::make('resume')->table($subscription), data: ['next_delivery_at' => $next])
            ->assertHasNoFormErrors();

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertNull($subscription->paused_until);
        $this->assertSame($next, $subscription->next_delivery_at->toDateString());
        $this->assertSame(0, $subscription->payment_attempts, 'A resumed subscription starts its charge tries again.');
        $this->assertNull($subscription->payment_failed_at);
        $this->assertSame([$admin->getKey()], $subscription->adminNotes()->pluck('user_id')->unique()->all());
        $this->assertSame(2, $subscription->adminNotes()->count());
    }

    public function test_the_next_delivery_cannot_move_into_the_past(): void
    {
        $this->actingAsAdmin();
        $subscription = Subscription::factory()->create();
        $before = $subscription->next_delivery_at->toDateString();

        Livewire::test(ViewSubscription::class, ['record' => $subscription->getRouteKey()])
            ->callAction('reschedule', data: ['next_delivery_at' => today()->subDay()->toDateString()])
            ->assertHasFormErrors(['next_delivery_at']);

        $this->assertSame($before, $subscription->refresh()->next_delivery_at->toDateString());
    }

    public function test_support_cannot_cancel(): void
    {
        $this->actingAsAdmin(UserRole::Support);
        $subscription = Subscription::factory()->create();

        Livewire::test(ViewSubscription::class, ['record' => $subscription->getRouteKey()])
            ->assertActionHidden('cancel')
            ->assertActionHidden('pause');
    }
}
