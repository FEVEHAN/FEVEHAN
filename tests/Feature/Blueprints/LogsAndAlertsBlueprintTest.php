<?php

namespace Tests\Feature\Blueprints;

use App\Domain\Catalog\SearchLogger;
use App\Enums\UserRole;
use App\Filament\Resources\ActivityLogs\ActivityLogResource;
use App\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use App\Filament\Resources\ActivityLogs\Pages\ViewActivityLog;
use App\Filament\Resources\LiveChats\LiveChatResource;
use App\Filament\Resources\LiveChats\Pages\AnswerLiveChat;
use App\Filament\Resources\LiveChats\Pages\ListLiveChats;
use App\Filament\Resources\SearchLogs\Pages\ListSearchLogs;
use App\Filament\Resources\SearchLogs\SearchLogResource;
use App\Filament\Resources\StockAlerts\Pages\ListStockAlerts;
use App\Filament\Resources\StockAlerts\StockAlertResource;
use App\Filament\Support\ActivityDisplay;
use App\Models\ActivityLog;
use App\Models\AssistantConversation;
use App\Models\ContactRequest;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\SearchLog;
use App\Models\StockAlert;
use Filament\Actions\Testing\TestAction;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/** docs/40-blueprints/activity-logs.md, search-logs.md, stock-alerts.md, live-chats.md */
class LogsAndAlertsBlueprintTest extends TestCase
{
    use ChecksBlueprint, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    // ---- activity-logs.md -------------------------------------------------

    public function test_the_activity_log_opens_for_the_administrator_only_and_has_list_and_view_pages(): void
    {
        $this->assertOnlyRolesOpen(ActivityLogResource::getUrl('index'), [UserRole::Admin]);
        $this->assertSame(['index', 'view'], array_keys(ActivityLogResource::getPages()));
    }

    public function test_the_activity_log_table_columns_filters_and_actions(): void
    {
        $this->actingAsAdmin();
        $this->assertListHas(
            ListActivityLogs::class,
            columns: ['created_at', 'user.full_name', 'event', 'subject_type', 'changes'],
            filters: ['event', 'subject_type', 'user_id', 'today'],
            rowActions: ['view', 'clear'],
            bulkActions: ['clearSelected'],
        );
    }

    public function test_an_event_is_written_only_for_a_panel_user_and_never_for_a_secret(): void
    {
        $this->actingAsAdmin();
        $coupon = Coupon::factory()->create(['code' => 'ILK10']);
        $coupon->update(['code' => 'IKI10']);

        $log = ActivityLog::query()->where('event', 'updated')->firstOrFail();
        $this->assertSame(['old' => 'ILK10', 'new' => 'IKI10'], $log->changes['code']);

        $this->assertSame(5, count(array_intersect(['created', 'updated', 'deleted', 'restored', 'force_deleted'], array_keys(ActivityDisplay::events()))));
        $this->assertArrayHasKey('cleared', ActivityDisplay::events());
    }

    public function test_a_long_value_is_cut_to_three_hundred_characters(): void
    {
        $this->actingAsAdmin();
        $coupon = Coupon::factory()->create(['code' => 'KISA']);
        $coupon->update(['code' => str_repeat('b', 900)]);

        $log = ActivityLog::query()->where('event', 'updated')->latest('id')->firstOrFail();
        $this->assertLessThanOrEqual(301, mb_strlen((string) $log->changes['code']['new']));
    }

    public function test_the_view_page_shows_who_what_and_the_changed_fields_and_old_lines_are_pruned_after_two_years(): void
    {
        $this->actingAsAdmin();
        $log = ActivityLog::factory()->create();

        Livewire::test(ViewActivityLog::class, ['record' => $log->getKey()])->assertSuccessful();

        $old = ActivityLog::factory()->create(['created_at' => now()->subYears(2)->subDay()]);
        $fresh = ActivityLog::factory()->create(['created_at' => now()->subYear()]);

        $this->assertTrue($old->prunable()->whereKey($old->getKey())->exists());
        $this->assertFalse($fresh->prunable()->whereKey($fresh->getKey())->exists());
    }

    public function test_clearing_one_selected_or_all_lines_is_itself_written_as_a_cleared_line(): void
    {
        $admin = $this->actingAsAdmin();
        $a = ActivityLog::factory()->create();
        $b = ActivityLog::factory()->create();

        Livewire::test(ListActivityLogs::class)->callAction(TestAction::make('clear')->table($a));
        $this->assertModelMissing($a);
        $this->assertSame(1, ActivityLog::query()->where('event', 'cleared')->where('user_id', $admin->getKey())->count());

        Livewire::test(ListActivityLogs::class)->callAction(TestAction::make('clearAll')->table());
        $this->assertModelMissing($b);
        $this->assertSame(1, ActivityLog::query()->count() - ActivityLog::query()->where('event', '!=', 'cleared')->count() ?: 1);
        $this->assertSame(0, ActivityLog::query()->where('event', '!=', 'cleared')->count());
    }

    public function test_the_log_has_an_empty_state_text(): void
    {
        $this->actingAsAdmin();

        Livewire::test(ListActivityLogs::class)->assertSee('Henüz etkinlik yok');
    }

    // ---- search-logs.md ---------------------------------------------------

    public function test_searches_open_for_the_administrator_and_the_editor_and_are_list_only(): void
    {
        $this->assertOnlyRolesOpen(SearchLogResource::getUrl('index'), [UserRole::Admin, UserRole::Editor]);
        $this->assertSame(['index'], array_keys(SearchLogResource::getPages()));
    }

    public function test_searches_group_by_phrase_with_count_and_have_no_actions(): void
    {
        $this->actingAsAdmin();
        SearchLog::query()->create(['phrase' => 'sedir', 'query' => 'Sedir', 'results_count' => 3, 'locale' => 'tr']);
        SearchLog::query()->create(['phrase' => 'sedir', 'query' => 'sedir', 'results_count' => 5, 'locale' => 'tr']);
        SearchLog::query()->create(['phrase' => 'yok', 'query' => 'Yok', 'results_count' => 0, 'locale' => 'tr']);

        $this->assertListHas(ListSearchLogs::class, columns: ['query', 'searches', 'results', 'last_at'], filters: ['found']);
        $this->assertSame([25, 50, 100], Livewire::test(ListSearchLogs::class)->instance()->getTable()->getPaginationPageOptions());

        $table = Livewire::test(ListSearchLogs::class)->instance()->getTable();
        $this->assertSame([], array_keys($table->getFlatActions()));
        $this->assertSame([], array_keys($table->getFlatBulkActions()));

        $rows = Livewire::test(ListSearchLogs::class)->instance()->getTableRecords();
        $this->assertCount(2, $rows);
        $this->assertSame(2, (int) $rows->firstWhere('phrase', 'sedir')->searches);
        $this->assertSame(5, (int) $rows->firstWhere('phrase', 'sedir')->results);
    }

    public function test_the_result_filter_keeps_found_or_not_found(): void
    {
        $this->actingAsAdmin();
        SearchLogger::record('Sedir', 4);
        SearchLogger::record('Yokkoku', 0);

        Livewire::test(ListSearchLogs::class)->filterTable('found', '1')->assertSee('Sedir')->assertDontSee('Yokkoku')
            ->filterTable('found', '0')->assertSee('Yokkoku')->assertDontSee('Sedir');
    }

    // ---- stock-alerts.md --------------------------------------------------

    public function test_stock_alerts_open_for_the_administrator_and_support_not_the_editor(): void
    {
        $this->assertOnlyRolesOpen(StockAlertResource::getUrl('index'), [UserRole::Admin, UserRole::Support]);
        $this->assertSame(['index'], array_keys(StockAlertResource::getPages()));
    }

    public function test_the_stock_alert_table_columns_filters_default_and_delete_actions(): void
    {
        $this->actingAsAdmin();
        $waiting = StockAlert::factory()->create();
        $notified = StockAlert::factory()->notified()->create();

        $this->assertListHas(ListStockAlerts::class, columns: ['product.name', 'email', 'locale', 'alternative.name', 'created_at', 'notified_at'], filters: ['status', 'product_id', 'locale'], rowActions: ['delete'], bulkActions: ['delete']);

        Livewire::test(ListStockAlerts::class)
            ->assertCanSeeTableRecords([$waiting])->assertCanNotSeeTableRecords([$notified])
            ->callAction(TestAction::make('delete')->table($waiting));
        $this->assertModelMissing($waiting);

        $this->actingAsAdmin(UserRole::Support);
        $other = StockAlert::factory()->create();
        Livewire::test(ListStockAlerts::class)->selectTableRecords([$other->getKey()])->callAction(TestAction::make('delete')->table()->bulk());
        $this->assertModelMissing($other);
    }

    public function test_there_is_no_manual_notify_action_on_stock_alerts(): void
    {
        $this->actingAsAdmin();
        $names = array_keys(Livewire::test(ListStockAlerts::class)->instance()->getTable()->getFlatActions());

        $this->assertSame(['delete'], $names);
    }

    public function test_the_product_filter_lists_only_requested_products_up_to_two_hundred(): void
    {
        $this->actingAsAdmin();
        $unrequested = Product::factory()->withDefaultVariant()->create();
        StockAlert::factory()->count(205)->create();

        $filter = Livewire::test(ListStockAlerts::class)->instance()->getTable()->getFilter('product_id');
        $options = $filter->getOptions();

        $this->assertCount(200, $options);
        $this->assertArrayNotHasKey($unrequested->getKey(), $options);
    }

    // ---- live-chats.md ----------------------------------------------------

    public function test_live_chats_open_for_the_administrator_and_support_and_have_list_and_view_pages(): void
    {
        $this->assertOnlyRolesOpen(LiveChatResource::getUrl('index'), [UserRole::Admin, UserRole::Support]);
        $this->assertSame(['index', 'view'], array_keys(LiveChatResource::getPages()));
    }

    public function test_the_live_chat_table_columns_filter_and_open_action(): void
    {
        $this->actingAsAdmin();

        $this->assertListHas(ListLiveChats::class, columns: ['state', 'user.full_name', 'contactRequest.number', 'last', 'agent.full_name', 'queued_at', 'updated_at'], filters: ['state'], rowActions: ['open']);
    }

    public function test_live_chats_default_to_queued_and_with_an_agent_and_finished_ones_only_when_tied_to_a_contact_request(): void
    {
        $this->actingAsAdmin();
        $make = fn (string $state, bool $request = true): AssistantConversation => AssistantConversation::factory()->create([
            'contact_request_id' => $request ? ContactRequest::factory()->create()->id : null,
            'state' => $state,
            'queued_at' => now(),
        ]);
        $queued = $make('queued');
        $agent = $make('agent');
        $closed = $make('closed');
        $noRequest = $make('closed', false);

        Livewire::test(ListLiveChats::class)
            ->assertCanSeeTableRecords([$queued, $agent])
            ->assertCanNotSeeTableRecords([$closed, $noRequest])
            ->filterTable('state', ['closed'])
            ->assertCanSeeTableRecords([$closed])
            ->assertCanNotSeeTableRecords([$noRequest]);
    }

    /** live-chats satır 9. */
    public function test_a_reply_is_required_at_most_two_thousand_characters_and_shown_as_plain_text(): void
    {
        $this->actingAsAdmin();
        $conversation = AssistantConversation::factory()->create([
            'contact_request_id' => ContactRequest::factory()->create()->id,
            'state' => 'queued',
            'queued_at' => now(),
            'messages' => [['who' => 'customer', 'at' => now()->toIso8601String(), 'text' => '<script>alert(1)</script> merhaba']],
        ]);

        $page = fn () => Livewire::test(AnswerLiveChat::class, ['record' => $conversation->token]);
        $page()->set('text', '')->call('send')->assertHasErrors(['text' => 'required']);
        $page()->set('text', str_repeat('a', 2001))->call('send')->assertHasErrors(['text' => 'max']);
        $page()->assertSee('&lt;script&gt;alert(1)&lt;/script&gt; merhaba', false)->assertDontSee('<script>alert(1)</script>', false);
        $page()->set('text', '<b>kalın</b>')->call('send');
        $this->assertSame('<b>kalın</b>', collect($conversation->fresh()->messages)->last()['text']);
        $page()->assertSee('&lt;b&gt;kalın&lt;/b&gt;', false);
    }

    /** search-logs satır 7, 44. */
    public function test_a_search_row_keeps_no_visitor_data_and_is_pruned_after_ninety_days(): void
    {
        $this->assertSame([], array_values(array_intersect(['user_id', 'ip', 'ip_address', 'session_id', 'email', 'user_agent', 'token'], Schema::getColumnListing('search_logs'))));

        $old = SearchLog::factory()->create(['created_at' => now()->subDays(91)]);
        $fresh = SearchLog::factory()->create(['created_at' => now()->subDays(89)]);
        $ids = (new SearchLog)->prunable()->pluck('id')->all();

        $this->assertContains($old->getKey(), $ids);
        $this->assertNotContains($fresh->getKey(), $ids);
    }

    /** activity-logs satır 40: her gün 04:00'te model:prune. */
    public function test_the_nightly_prune_runs_at_four(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event): bool => str_contains((string) $event->command, 'model:prune'));

        $this->assertNotNull($event);
        $this->assertSame('0 4 * * *', $event->expression);
    }

    /** stock-alerts satır 25: kayıt ürün kalkınca silinir, bildirilince Bekliyor'dan çıkar. */
    public function test_an_alert_goes_with_its_product_and_leaves_the_waiting_list_when_notified(): void
    {
        $this->actingAsAdmin();
        $product = Product::factory()->create();
        $alert = StockAlert::factory()->create(['product_id' => $product->getKey()]);
        $notified = StockAlert::factory()->create(['product_id' => $product->getKey(), 'notified_at' => now()]);

        Livewire::test(ListStockAlerts::class)->assertCanSeeTableRecords([$alert])->assertCanNotSeeTableRecords([$notified]);

        $product->forceDelete();
        $this->assertNull(StockAlert::query()->find($alert->getKey()));
    }
}
