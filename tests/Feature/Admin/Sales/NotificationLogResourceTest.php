<?php

namespace Tests\Feature\Admin\Sales;

use App\Enums\NotificationStatus;
use App\Enums\UserRole;
use App\Filament\Resources\NotificationLogs\NotificationLogResource;
use App\Filament\Resources\NotificationLogs\Pages\ListNotificationLogs;
use App\Models\ActivityLog;
use App\Models\NotificationLog;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Admin\Sales\Concerns\ActsAsPanelUser;
use Tests\TestCase;

class NotificationLogResourceTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_admin_and_support_see_the_log(): void
    {
        NotificationLog::factory()->create([
            'template' => 'order-shipped',
            'email' => 'ayse@example.com',
            'event_key' => 'order-shipped:ORD-2026-000318',
        ]);

        foreach ([UserRole::Admin, UserRole::Support] as $role) {
            $this->actingAsAdmin($role);

            $this->get(NotificationLogResource::getUrl('index'))
                ->assertOk()
                ->assertSee('Order Shipped')
                ->assertSee('ayse@example.com')
                ->assertSee('ORD-2026-000318');
        }
    }

    public function test_customer_and_editor_are_forbidden(): void
    {
        $this->actingAsCustomer();
        $this->get(NotificationLogResource::getUrl('index'))->assertForbidden();

        $this->actingAsAdmin(UserRole::Editor);
        $this->get(NotificationLogResource::getUrl('index'))->assertForbidden();
    }

    public function test_the_log_has_no_create_or_edit(): void
    {
        $this->actingAsAdmin();

        $this->assertSame(['index'], array_keys(NotificationLogResource::getPages()));
        $this->assertFalse(NotificationLogResource::canCreate());
        $this->assertFalse(NotificationLogResource::canEdit(NotificationLog::factory()->create()));
        $this->assertTrue(NotificationLogResource::canDeleteAny());
        $this->get('/admin/notification-logs/create')->assertNotFound();
    }

    public function test_filters_and_the_reason_a_message_did_not_go(): void
    {
        $this->actingAsAdmin();
        $sent = NotificationLog::factory()->create(['template' => 'order-confirmation']);
        $skipped = NotificationLog::factory()->create([
            'template' => 'win-back',
            'status' => NotificationStatus::Skipped,
            'meta' => ['reason' => 'consent'],
            'sent_at' => null,
        ]);
        $failed = NotificationLog::factory()->create([
            'template' => 'order-confirmation',
            'status' => NotificationStatus::Failed,
            'meta' => ['error' => 'Connection could not be established with host smtp.example.com.'],
            'sent_at' => null,
        ]);

        Livewire::test(ListNotificationLogs::class)
            ->assertCanSeeTableRecords([$sent, $skipped, $failed])
            ->assertSee('İleti izni yok')
            ->filterTable('template', 'win-back')
            ->assertCanSeeTableRecords([$skipped])
            ->assertCanNotSeeTableRecords([$sent, $failed])
            ->resetTableFilters()
            ->filterTable('status', [NotificationStatus::Failed->value])
            ->assertCanSeeTableRecords([$failed])
            ->assertCanNotSeeTableRecords([$sent, $skipped]);
    }

    public function test_the_related_number_is_read_from_the_event_key(): void
    {
        $order = NotificationLog::factory()->make(['event_key' => 'payment-link:ORD-2026-000318:ab12cd34']);
        $return = NotificationLog::factory()->make(['event_key' => 'return-label:IAD-2026-000045']);
        $other = NotificationLog::factory()->make(['event_key' => 'newsletter-welcome:ayse@example.com']);

        $this->assertSame('ORD-2026-000318', NotificationLogResource::recordNumber($order));
        $this->assertSame('IAD-2026-000045', NotificationLogResource::recordNumber($return));
        $this->assertNull(NotificationLogResource::recordNumber($other));
    }

    public function test_preview_is_offered_only_locally(): void
    {
        $this->actingAsAdmin();
        $log = NotificationLog::factory()->create();

        Livewire::test(ListNotificationLogs::class)
            ->assertActionHidden(TestAction::make('preview')->table($log));

        $this->app['env'] = 'local';

        Livewire::test(ListNotificationLogs::class)
            ->assertActionVisible(TestAction::make('preview')->table($log))
            ->assertActionHasUrl(TestAction::make('preview')->table($log), url('/_mail/order-confirmation'));
    }

    public function test_the_administrator_clears_the_log_and_the_clearing_is_recorded(): void
    {
        $admin = $this->actingAsAdmin();
        $logs = NotificationLog::factory()->count(3)->create();

        Livewire::test(ListNotificationLogs::class)
            ->callAction(TestAction::make('clear')->table($logs[0]))
            ->assertNotified();
        $this->assertSame(2, NotificationLog::query()->count());

        Livewire::test(ListNotificationLogs::class)
            ->selectTableRecords([$logs[1]->getKey()])
            ->callAction(TestAction::make('clearSelected')->table()->bulk());
        $this->assertSame(1, NotificationLog::query()->count());

        Livewire::test(ListNotificationLogs::class)->callAction(TestAction::make('clearAll')->table());
        $this->assertSame(0, NotificationLog::query()->count());
        $this->assertSame(3, ActivityLog::query()->where('event', 'cleared')->count());
    }

    public function test_support_cannot_clear_the_log(): void
    {
        $this->actingAsAdmin(UserRole::Support);
        NotificationLog::factory()->create();

        Livewire::test(ListNotificationLogs::class)->assertActionHidden(TestAction::make('clearAll')->table());
        $this->assertFalse(NotificationLogResource::canDeleteAny());
    }
}
