<?php

namespace Tests\Feature\Blueprints;

use App\Enums\NotificationStatus;
use App\Enums\UserRole;
use App\Filament\Resources\NewsletterSubscribers\NewsletterSubscriberResource;
use App\Filament\Resources\NewsletterSubscribers\Pages\ListNewsletterSubscribers;
use App\Filament\Resources\NotificationLogs\NotificationLogResource;
use App\Filament\Resources\NotificationLogs\Pages\ListNotificationLogs;
use App\Filament\Resources\NotificationLogs\Support\LogDetails;
use App\Models\NewsletterSubscriber;
use App\Models\NotificationLog;
use Filament\Actions\Testing\TestAction;
use Filament\Actions\ViewAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * The clauses of newsletter-subscribers.md and notification-logs.md that
 * the resource tests (Admin/Sales) do not name.
 */
class NewsletterNotificationsBlueprintTest extends TestCase
{
    use ChecksBlueprint, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->actingAsAdmin();
    }

    // ---- newsletter-subscribers.md --------------------------------------------

    public function test_the_subscriber_model_has_the_documented_fields_and_active_means_confirmed_and_not_left(): void
    {
        foreach (['email', 'first_name', 'user_id', 'locale', 'source', 'interests', 'preferences', 'token', 'consented_at', 'confirmed_at', 'unsubscribed_at', 'ip_address'] as $column) {
            $this->assertTrue(Schema::hasColumn('newsletter_subscribers', $column), $column);
        }
        $active = NewsletterSubscriber::factory()->create();
        $pending = NewsletterSubscriber::factory()->unconfirmed()->create();
        $left = NewsletterSubscriber::factory()->unsubscribed()->create();

        $this->assertSame([$active->getKey()], NewsletterSubscriber::query()->active()->pluck('id')->all());
        $this->assertArrayNotHasKey('token', $active->toArray());
        $this->assertSame(['footer', 'newsletter', 'coming-soon'], array_keys(NewsletterSubscriberResource::SOURCES));
        $this->assertNotNull($pending->getKey().$left->getKey());
    }

    public function test_the_address_is_stored_in_lower_case(): void
    {
        $subscriber = NewsletterSubscriber::factory()->create(['email' => 'Elif.Kaya@Example.COM']);

        $this->assertSame('elif.kaya@example.com', $subscriber->fresh()->email);
    }

    public function test_only_a_list_page_exists_without_a_global_search_and_the_detail_opens_in_the_view_window(): void
    {
        $this->assertSame(['index'], array_keys(NewsletterSubscriberResource::getPages()));
        $this->assertFalse(NewsletterSubscriberResource::canGloballySearch());
        $this->assertFalse(NewsletterSubscriberResource::canCreate());
        $subscriber = NewsletterSubscriber::factory()->create(['first_name' => 'Elif', 'ip_address' => '198.51.100.8', 'source' => 'newsletter']);

        Livewire::test(ListNewsletterSubscribers::class)
            ->mountAction(TestAction::make(ViewAction::class)->table($subscriber))
            ->assertMountedActionModalSee(['Elif', '198.51.100.8', 'İzin Tarihi', 'Onay Tarihi', 'Ayrılma Tarihi', 'IP Adresi', 'İlgi Alanları', 'Durum', 'Dil', 'Kaynak']);
    }

    public function test_the_list_has_the_documented_columns_filters_and_newest_first(): void
    {
        $old = NewsletterSubscriber::factory()->create(['created_at' => now()->subDays(5)]);
        $new = NewsletterSubscriber::factory()->create(['created_at' => now()]);

        $this->assertListHas(ListNewsletterSubscribers::class, columns: ['email', 'first_name', 'locale', 'source', 'status', 'consented_at', 'confirmed_at', 'unsubscribed_at'], filters: ['status', 'locale', 'source', 'created_at']);
        $page = Livewire::test(ListNewsletterSubscribers::class)->assertCanSeeTableRecords([$new, $old], inOrder: true);
        $table = $page->instance()->getTable();
        $this->assertTrue($table->getColumn('email')->isSearchable());
        $this->assertTrue($table->getColumn('email')->isCopyable($new->email));
        $this->assertTrue($table->getColumn('unsubscribed_at')->isToggleable());
        $this->assertSame([__('Alt Bilgi'), __('Bülten Sayfası'), __('Açılış Sayfası')], array_map(fn (string $source): string => __(NewsletterSubscriberResource::SOURCES[$source]), ['footer', 'newsletter', 'coming-soon']));
    }

    public function test_the_filters_cut_by_language_source_and_registration_date(): void
    {
        $tr = NewsletterSubscriber::factory()->create(['locale' => 'tr', 'source' => 'footer', 'created_at' => now()->subDays(10)]);
        $en = NewsletterSubscriber::factory()->create(['locale' => 'en', 'source' => 'newsletter', 'created_at' => now()]);

        Livewire::test(ListNewsletterSubscribers::class)
            ->filterTable('locale', 'en')->assertCanSeeTableRecords([$en])->assertCanNotSeeTableRecords([$tr])
            ->removeTableFilters()
            ->filterTable('source', 'footer')->assertCanSeeTableRecords([$tr])->assertCanNotSeeTableRecords([$en])
            ->removeTableFilters()
            ->filterTable('created_at', ['from' => now()->subDays(2)->toDateString(), 'until' => null])->assertCanSeeTableRecords([$en])->assertCanNotSeeTableRecords([$tr]);
    }

    public function test_ending_a_subscription_asks_for_confirmation_and_is_offered_only_before_the_end_and_never_deletes(): void
    {
        $active = NewsletterSubscriber::factory()->create();
        $pending = NewsletterSubscriber::factory()->unconfirmed()->create();
        $left = NewsletterSubscriber::factory()->unsubscribed()->create();

        $page = Livewire::test(ListNewsletterSubscribers::class);
        $page->assertActionVisible(TestAction::make('unsubscribe')->table($active))
            ->assertActionVisible(TestAction::make('unsubscribe')->table($pending))
            ->assertActionHidden(TestAction::make('unsubscribe')->table($left));
        $this->assertTrue($page->instance()->getTable()->getAction('unsubscribe')->isConfirmationRequired());

        $page->callAction(TestAction::make('unsubscribe')->table($pending));
        $this->assertNotNull($pending->fresh()->unsubscribed_at);
        $this->assertSame(3, NewsletterSubscriber::query()->count());
        $this->assertFalse(NewsletterSubscriberResource::allows('delete'));
        $this->assertFalse(NewsletterSubscriberResource::allows('deleteAny'));
    }

    public function test_the_role_matrix_gives_the_administrator_everything_support_a_part_and_the_editor_nothing(): void
    {
        $this->assertTrue(NewsletterSubscriberResource::allows('export'));

        $this->actingAsAdmin(UserRole::Support);
        foreach (['viewAny', 'view', 'unsubscribe'] as $ability) {
            $this->assertTrue(NewsletterSubscriberResource::allows($ability), $ability);
        }
        $this->assertFalse(NewsletterSubscriberResource::allows('export'));

        $this->actingAsAdmin(UserRole::Editor);
        $this->assertFalse(NewsletterSubscriberResource::allows('viewAny'));
    }

    public function test_the_csv_follows_search_and_order_escapes_formulas_and_leaves_out_the_ip_and_the_token_and_the_method_refuses_support(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 18));
        NewsletterSubscriber::factory()->create(['email' => 'a@example.com', 'first_name' => '=SUM(1+1)', 'ip_address' => '203.0.113.99']);
        NewsletterSubscriber::factory()->create(['email' => 'b@example.com', 'first_name' => 'Bora']);

        $component = Livewire::test(ListNewsletterSubscribers::class)->searchTable('a@example.com')->callAction('exportCsv');
        $csv = base64_decode(data_get($component->effects, 'download.content'));

        $this->assertStringContainsString("'=SUM(1+1)", $csv);
        $this->assertStringContainsString('a@example.com', $csv);
        $this->assertStringNotContainsString('b@example.com', $csv);
        $this->assertStringNotContainsString('203.0.113.99', $csv);
        $this->assertStringContainsString('consented_at,confirmed_at,unsubscribed_at', $csv);
        $this->assertStringNotContainsString('subscribed_at,', str_replace('unsubscribed_at', '', $csv));

        $this->actingAsAdmin(UserRole::Support);
        Livewire::test(ListNewsletterSubscribers::class)->assertActionHidden('exportCsv');
        $this->expectException(HttpException::class);
        Livewire::test(ListNewsletterSubscribers::class)->instance()->exportCsv();
    }

    public function test_the_task_definition_s_subscribed_at_column_is_not_in_the_table(): void
    {
        $this->assertFalse(Schema::hasColumn('newsletter_subscribers', 'subscribed_at'));
    }

    // ---- notification-logs.md -------------------------------------------------

    public function test_the_log_has_no_badge_and_a_group_in_settings_and_no_global_search(): void
    {
        $this->assertNull(NotificationLogResource::getNavigationBadge());
        $this->assertSame(__('Ayarlar'), NotificationLogResource::getNavigationGroup());
        $this->assertFalse(NotificationLogResource::canGloballySearch());
    }

    public function test_the_log_columns_read_in_the_panel_s_words_newest_first(): void
    {
        $old = NotificationLog::factory()->create(['template' => 'order-shipped', 'created_at' => now()->subDay()]);
        $new = NotificationLog::factory()->create(['template' => 'order-confirmation', 'created_at' => now()]);

        $this->assertListHas(ListNotificationLogs::class, columns: ['created_at', 'template', 'channel', 'recipient', 'status', 'sent_at', 'problem', 'related'], filters: ['template', 'status', 'channel', 'received_between']);
        Livewire::test(ListNotificationLogs::class)->assertCanSeeTableRecords([$new, $old], inOrder: true)->assertDontSee('order-shipped');
        $this->assertSame('Kargo · Kargoya Verildi', LogDetails::template('shipped'));
    }

    public function test_an_sms_shows_the_masked_phone_and_an_e_mail_shows_the_whole_address_to_support_too(): void
    {
        $sms = NotificationLog::factory()->create(['channel' => 'sms', 'email' => null, 'meta' => ['phone' => '+90 5•• ••• 12 34']]);
        $mail = NotificationLog::factory()->create(['channel' => 'mail', 'email' => 'tam.adres@example.com']);

        $this->assertSame('+90 5•• ••• 12 34', LogDetails::recipient($sms));
        $this->actingAsAdmin(UserRole::Support);
        Livewire::test(ListNotificationLogs::class)->assertSee('tam.adres@example.com');
        $this->assertSame('tam.adres@example.com', LogDetails::recipient($mail));
    }

    public function test_the_details_window_holds_the_fields_and_the_meta_without_the_technical_code_and_the_event_key(): void
    {
        $log = NotificationLog::factory()->create(['template' => 'order-shipped', 'event_key' => 'order-shipped:ORD-2026-000318', 'meta' => ['carrier' => 'Yurtiçi']]);

        Livewire::test(ListNotificationLogs::class)
            ->mountAction(TestAction::make('view')->table($log))
            ->assertMountedActionModalSee(['ORD-2026-000318', 'Yurtiçi'])
            ->assertMountedActionModalDontSee(['order-shipped:ORD-2026-000318']);
    }

    public function test_clearing_asks_for_confirmation_and_only_the_administrator_may_do_it(): void
    {
        $log = NotificationLog::factory()->create();
        $table = Livewire::test(ListNotificationLogs::class)->instance()->getTable();

        $this->assertTrue($table->getAction('clear')->isConfirmationRequired());
        $this->assertTrue($table->getBulkAction('clearSelected')->isConfirmationRequired());
        $this->assertTrue(NotificationLogResource::allows('deleteAny'));

        $this->actingAsAdmin(UserRole::Support);
        $this->assertFalse(NotificationLogResource::allows('delete'));
        Livewire::test(ListNotificationLogs::class)->assertActionHidden(TestAction::make('clear')->table($log));
    }

    public function test_a_skipped_record_names_the_reason_and_a_failed_one_cuts_the_error_short_with_the_whole_text_available(): void
    {
        $long = str_repeat('Hata ', 40);
        $skippedFrequency = NotificationLog::factory()->create(['status' => NotificationStatus::Skipped, 'meta' => ['reason' => 'frequency']]);
        $failed = NotificationLog::factory()->create(['status' => NotificationStatus::Failed, 'meta' => ['error' => $long]]);

        $this->assertSame('Sıklık sınırı', LogDetails::problem($skippedFrequency));
        $this->assertLessThan(strlen($long), strlen((string) LogDetails::problem($failed)));
        $this->assertSame($long, LogDetails::problem($failed, null));
    }

    public function test_the_log_has_no_subject_column(): void
    {
        $this->assertFalse(Schema::hasColumn('notification_log', 'subject'));
        $this->assertFalse(Schema::hasColumn('notification_logs', 'subject'));
    }
}
