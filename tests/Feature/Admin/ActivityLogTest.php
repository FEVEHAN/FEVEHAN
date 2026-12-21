<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use App\Filament\Resources\ActivityLogs\Pages\ViewActivityLog;
use App\Filament\Support\ActivityDisplay;
use App\Models\ActivityLog;
use App\Models\Coupon;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * What a panel member changes is written to the activity log, with the old
 * and the new value, and nothing secret; the shop's own work is not.
 */
class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Filament::setCurrentPanel('admin');
    }

    public function test_a_change_made_by_a_panel_member_is_written_with_old_and_new_values(): void
    {
        $admin = User::factory()->admin()->create(['role' => UserRole::Admin]);
        $this->actingAs($admin);
        $coupon = Coupon::factory()->create(['code' => 'YAZ10']);

        $coupon->update(['code' => 'YAZ15']);
        $coupon->delete();
        $coupon->restore();

        $events = ActivityLog::query()->where('subject_type', $coupon->getMorphClass())->oldest('id')->pluck('event')->all();
        $this->assertSame(['created', 'updated', 'deleted', 'restored'], $events);

        $update = ActivityLog::query()->where('event', 'updated')->firstOrFail();
        $this->assertSame($admin->getKey(), $update->user_id);
        $this->assertSame('YAZ15', $update->subject_label);
        $this->assertSame(['old' => 'YAZ10', 'new' => 'YAZ15'], $update->changes['code']);
        $this->assertArrayNotHasKey('updated_at', $update->changes);
    }

    public function test_the_shops_own_work_and_a_customer_leave_no_line(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer);
        Coupon::factory()->create();

        auth()->logout();
        Coupon::factory()->create();

        $this->assertSame(0, ActivityLog::query()->count());
    }

    public function test_passwords_and_secret_settings_are_never_written(): void
    {
        $admin = User::factory()->admin()->create(['role' => UserRole::Admin]);
        $this->actingAs($admin);

        $admin->update(['password' => 'a-new-password-1', 'first_name' => 'Elif']);
        Setting::put('payment.api_key', ['live' => 'sk_live_123456']);

        $user = ActivityLog::query()->where('subject_type', $admin->getMorphClass())->where('event', 'updated')->firstOrFail();
        $this->assertArrayHasKey('first_name', $user->changes);
        $this->assertArrayNotHasKey('password', $user->changes);

        $setting = ActivityLog::query()->where('subject_label', 'payment.api_key')->firstOrFail();
        $this->assertSame('••••', $setting->changes['value']['new']);
        $this->assertStringNotContainsString('sk_live', json_encode($setting->changes));
    }

    public function test_the_log_opens_for_the_administrator_only(): void
    {
        $admin = User::factory()->admin()->create(['role' => UserRole::Admin]);
        $this->actingAs($admin);
        Page::factory()->create(['key' => 'terms']);
        $log = ActivityLog::query()->firstOrFail();

        Livewire::test(ListActivityLogs::class)->assertCanSeeTableRecords([$log]);
        Livewire::test(ViewActivityLog::class, ['record' => $log->getKey()])->assertOk();

        $this->actingAs(User::factory()->admin()->create(['role' => UserRole::Editor]));
        $this->get('/admin/activity-logs')->assertForbidden();
    }

    public function test_changes_read_in_the_words_the_panel_uses(): void
    {
        $this->assertSame('Genel Toplam', ActivityDisplay::field('grand_total'));
        $this->assertSame(money(125000), ActivityDisplay::value('grand_total', 125000));
        $this->assertSame('Evet', ActivityDisplay::value('is_active', 1));
        $this->assertSame('Boş', ActivityDisplay::value('cta_label', null));
        $this->assertSame('20 Aralık 2026, 05:23', ActivityDisplay::value('paid_at', '2026-12-20 05:23:00'));
    }

    public function test_the_administrator_clears_the_activity_log(): void
    {
        $admin = User::factory()->admin()->create(['role' => UserRole::Admin]);
        $this->actingAs($admin);
        Page::factory()->count(2)->create();
        $this->assertGreaterThan(1, ActivityLog::query()->count());

        Livewire::test(ListActivityLogs::class)->callAction(TestAction::make('clearAll')->table());

        $lines = ActivityLog::query()->get();
        $this->assertCount(1, $lines);
        $this->assertSame('cleared', $lines->first()->event);
    }
}
