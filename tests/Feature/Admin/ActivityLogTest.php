<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use App\Filament\Resources\ActivityLogs\Pages\ViewActivityLog;
use App\Filament\Support\ActivityDisplay;
use App\Models\ActivityLog;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use App\Observers\ActivityObserver;
use App\Providers\AdminServiceProvider;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use ReflectionClass;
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

    public function test_a_text_in_two_languages_reads_per_language_and_a_cut_one_by_its_beginning(): void
    {
        $this->assertSame('TR: Amber Mum · EN: Amber Candle', ActivityDisplay::value('name', '{"tr":"Amber Mum","en":"Amber Candle"}'));
        $this->assertSame('Amber Mum', ActivityDisplay::value('name', '{"tr":"Amber Mum","en":""}'));
        $this->assertSame('Merhaba dünya İkinci', ActivityDisplay::value('note', '<p>Merhaba <strong>dünya</strong></p><p>İkinci</p>'));
        $this->assertSame('a, b, c', ActivityDisplay::value('tags', '["a","b","c"]'));
        $this->assertSame('Ayrıntılı içerik', ActivityDisplay::value('value', '[{"id":"mum","title":{"tr":"Mum"}}]'));

        $stored = mb_substr((string) json_encode(['tr' => '<p>Üç ana <strong>ailemiz</strong> var.</p>'.str_repeat(' Çok uzun bir yazı.', 40)]), 0, 300).'…';
        $read = ActivityDisplay::value('body', $stored);

        $this->assertStringStartsWith('Üç ana ailemiz var. Çok uzun bir yazı.', $read);
        $this->assertStringNotContainsString('\\u', $read);
        $this->assertStringNotContainsString('{', $read);
    }

    public function test_a_status_a_carrier_and_a_day_read_as_the_order_page_shows_them(): void
    {
        $this->assertSame(OrderStatus::Shipped->label(), ActivityDisplay::value('status', OrderStatus::Shipped->value, Order::class));
        $this->assertSame(OrderStatus::Shipped->label(), ActivityDisplay::value('status', OrderStatus::Shipped->value, (new Order)->getMorphClass()));
        $this->assertSame(config('shop.carriers.aras'), ActivityDisplay::value('carrier', 'aras', Order::class));
        $this->assertSame('Mağazadan Teslim', ActivityDisplay::value('carrier', 'store', Order::class));
        $this->assertSame('21 Aralık 2026', ActivityDisplay::value('estimated_from', '2026-12-21 00:00:00', Order::class));
    }

    public function test_every_column_a_watched_record_can_log_has_a_panel_name_with_an_english_value(): void
    {
        $english = json_decode(File::get(lang_path('en.json')), true, flags: JSON_THROW_ON_ERROR);
        $watched = (new ReflectionClass(AdminServiceProvider::class))->getConstant('AUDITED');
        $never = (new ReflectionClass(ActivityObserver::class))->getConstant('HIDDEN');
        $unnamed = [];

        foreach ($watched as $class) {
            $model = new $class;

            foreach (array_diff(Schema::getColumnListing($model->getTable()), $never, $model->getHidden()) as $column) {
                if (! array_key_exists(ActivityDisplay::field($column), $english)) {
                    $unnamed[] = class_basename($class).'.'.$column;
                }
            }
        }

        $this->assertNotEmpty($watched);
        $this->assertSame([], $unnamed);
    }

    public function test_a_column_reads_in_english_for_a_member_who_works_in_english(): void
    {
        app()->setLocale('en');

        $this->assertSame('Availability', ActivityDisplay::field('availability'));
        $this->assertSame('Note Summary', ActivityDisplay::field('notes_summary'));
        $this->assertSame('Invoice Link', ActivityDisplay::field('invoice_url'));
        $this->assertSame('Billing Address', ActivityDisplay::field('billing_address'));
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
