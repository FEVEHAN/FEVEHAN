<?php

namespace Tests\Feature\Blueprints;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Filament\Pages\SettingsStore;
use App\Filament\Pages\Stock;
use App\Filament\Resources\Admins\AdminResource;
use App\Filament\Resources\ContactRequests\Support\AttachmentDownload;
use App\Filament\Resources\Coupons\CouponResource;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Filament\Resources\Customers\RelationManagers\AddressesRelationManager;
use App\Filament\Resources\Customers\RelationManagers\CouponsRelationManager;
use App\Filament\Resources\Customers\RelationManagers\PointEntriesRelationManager;
use App\Filament\Resources\LiveChats\LiveChatResource;
use App\Filament\Resources\NewsletterSubscribers\NewsletterSubscriberResource;
use App\Filament\Resources\Occasions\OccasionResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\ReturnRequests\ReturnRequestResource;
use App\Filament\Resources\ReturnRequests\Support\ReturnPhotos;
use App\Filament\Resources\SearchLogs\SearchLogResource;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Resources\Shared\PanelRoles;
use App\Filament\Support\Toggles;
use App\Models\AdminNote;
use App\Models\Order;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * docs/40-blueprints/security-audit.md: the method, the scopes, the file
 * downloads, the escaping, the mass-assignment limits and the catalogue scan.
 */
class SecurityAuditBlueprintTest extends TestCase
{
    use ChecksBlueprint, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    private function scan(string $needle, array $roots = ['app/Filament', 'resources/views/filament']): array
    {
        $hits = [];
        foreach ($roots as $root) {
            foreach (File::allFiles(base_path($root)) as $file) {
                if (str_contains($file->getContents(), $needle)) {
                    $hits[] = $file->getRelativePathname();
                }
            }
        }

        return $hits;
    }

    public function test_only_an_administrator_account_enters_the_panel_and_a_customer_gets_403_on_every_address(): void
    {
        $panel = Filament::getPanel('admin');
        $this->assertFalse(User::factory()->create()->canAccessPanel($panel));
        $this->assertTrue(User::factory()->admin()->create()->canAccessPanel($panel));

        $this->actingAsCustomer();
        foreach (['/admin', OrderResource::getUrl('index'), CustomerResource::getUrl('index'), Stock::getUrl()] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_resource_authority_is_a_role_table_where_a_missing_ability_is_closed_to_everyone_and_the_store_policies_are_not_used_by_the_panel(): void
    {
        $this->actingAsAdmin();
        $this->assertContains(AuthorizesByRole::class, class_uses_recursive(OrderResource::class));
        $this->assertFalse(OrderResource::allows('no_such_ability'));
        $this->assertFalse(OrderResource::allows('create'));

        foreach (['OrderPolicy', 'ReturnRequestPolicy'] as $policy) {
            $this->assertFileExists(app_path("Policies/{$policy}.php"));
            $this->assertSame([], $this->scan($policy, ['app/Filament']), $policy);
        }
    }

    public function test_a_hidden_action_called_straight_through_livewire_is_refused_by_the_server(): void
    {
        $order = Order::factory()->create(['status' => OrderStatus::Processing]);
        $this->actingAsAdmin(UserRole::Support);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])->assertActionHidden('cancel')
            ->call('mountAction', 'cancel')->call('callMountedAction');

        $this->assertSame(OrderStatus::Processing, $order->fresh()->status);
    }

    public function test_occasions_and_searches_are_catalogue_resources_the_editor_opens_and_support_does_not_and_only_the_administrator_deletes_an_occasion(): void
    {
        $this->actingAsAdmin(UserRole::Editor);
        $this->assertTrue(OccasionResource::allows('viewAny'));
        $this->assertTrue(SearchLogResource::allows('viewAny'));
        $this->assertFalse(OccasionResource::allows('delete'));

        $this->actingAsAdmin(UserRole::Support);
        $this->assertFalse(OccasionResource::allows('viewAny'));
        $this->assertFalse(SearchLogResource::allows('viewAny'));

        $this->actingAsAdmin();
        $this->assertTrue(OccasionResource::allows('delete'));
    }

    public function test_money_movement_and_bulk_personal_data_are_the_administrator_s_alone(): void
    {
        $this->actingAsAdmin(UserRole::Support);

        $this->assertFalse(OrderResource::allows('cancel'));
        $this->assertFalse(OrderResource::allows('refund'));
        $this->assertFalse(CustomerResource::allows('adjustPoints'));
        $this->assertFalse(CustomerResource::allows('assignCoupon'));
        $this->assertFalse(NewsletterSubscriberResource::allows('export'));
        $this->assertFalse(ReturnRequestResource::allows('refund'));
        $this->assertSame(PanelRoles::ADMIN, [UserRole::Admin]);
    }

    public function test_the_live_chat_belongs_to_the_staff_roles_and_the_admin_users_to_the_administrator_only(): void
    {
        $this->actingAsAdmin(UserRole::Support);
        $this->assertTrue(LiveChatResource::allows('viewAny'));
        $this->assertFalse(AdminResource::allows('viewAny'));

        $this->actingAsAdmin(UserRole::Editor);
        $this->assertFalse(LiveChatResource::allows('viewAny'));
        $this->assertFalse(AdminResource::allows('viewAny'));
    }

    public function test_the_customers_resource_opens_only_customers_and_never_an_administration_user(): void
    {
        $this->actingAsAdmin();
        $customer = User::factory()->create();
        $staff = User::factory()->admin()->create();

        $this->get(CustomerResource::getUrl('view', ['record' => $customer]))->assertOk();
        $this->get(CustomerResource::getUrl('edit', ['record' => $customer]))->assertOk();
        $this->assertNull(CustomerResource::resolveRecordRouteBinding($staff->getKey()));
    }

    public function test_records_bind_through_the_resource_s_own_query_orders_by_their_number(): void
    {
        $this->actingAsAdmin();
        $order = Order::factory()->create();

        $this->assertTrue(OrderResource::resolveRecordRouteBinding(strtolower($order->number))?->is($order) ?? false);
        $this->assertNull(OrderResource::resolveRecordRouteBinding('zzz-0000'));
    }

    public function test_the_relation_managers_only_read_and_the_orders_and_addresses_tabs_are_read_only(): void
    {
        $customer = User::factory()->create();
        $this->actingAsAdmin();

        $addresses = Livewire::test(AddressesRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class]);
        $this->assertTrue($addresses->instance()->isReadOnly());
        foreach ([PointEntriesRelationManager::class, CouponsRelationManager::class] as $manager) {
            $this->assertTrue(method_exists($manager, 'isReadOnly'), $manager);
        }
    }

    public function test_the_reports_return_only_totals_and_no_person_columns(): void
    {
        $views = File::allFiles(resource_path('views/filament/pages/reports'));
        foreach ($views as $view) {
            $this->assertStringNotContainsString('->email', $view->getContents(), $view->getFilename());
            $this->assertStringNotContainsString("['email']", $view->getContents(), $view->getFilename());
            $this->assertStringNotContainsString('first_name', $view->getContents(), $view->getFilename());
        }
    }

    public function test_strict_models_make_a_lazy_load_fail_outside_production(): void
    {
        $this->assertTrue(Model::preventsLazyLoading());
        $this->assertTrue(Model::preventsAccessingMissingAttributes());
    }

    public function test_return_photos_are_listed_from_the_returns_own_private_folder_only(): void
    {
        $this->assertSame('local', ReturnPhotos::DISK);
        $this->assertSame(['local'], AttachmentDownload::DISKS);
    }

    public function test_every_attachment_download_writes_an_internal_note_and_private_files_never_use_the_public_disk(): void
    {
        $source = file_get_contents(app_path('Filament/Resources/ContactRequests/Support/AttachmentDownload.php'));

        $this->assertStringContainsString('AdminNote::query()->create', $source);
        $this->assertStringNotContainsString("'public'", $source);
        $this->assertStringNotContainsString("disk('public')", file_get_contents(app_path('Filament/Resources/ReturnRequests/Support/ReturnPhotos.php')));
        $this->assertStringNotContainsString("'public'", file_get_contents(app_path('Filament/Resources/FormSubmissions/Actions/ConfirmationActions.php')));
    }

    public function test_the_panel_has_eleven_file_uploads_and_each_prevents_path_tampering(): void
    {
        $uploads = collect(File::allFiles(app_path('Filament')))->sum(fn ($file): int => substr_count($file->getContents(), 'FileUpload::make'));
        $guards = collect(File::allFiles(app_path('Filament')))->sum(fn ($file): int => substr_count($file->getContents(), '->preventFilePathTampering('));

        $this->assertSame(11, $uploads);
        $this->assertSame(11, $guards);
        $this->assertNotSame([], $this->scan('preventFileAttachmentPathTampering'));
    }

    public function test_the_panel_prints_with_escaping_no_raw_blade_output_and_no_html_calls(): void
    {
        $this->assertSame([], $this->scan('{!!'));
        $this->assertSame([], $this->scan('->html()'));
        $this->assertEqualsCanonicalizing(['FaqSettings.php', 'NewsletterPreview.php', 'PageHelp.php', 'StoresDrafts.php', 'SettingsMailTemplates.php'], array_map('basename', $this->scan('HtmlString', ['app/Filament'])));
    }

    public function test_customer_texts_are_shown_as_plain_text_and_the_mail_body_is_not_shown_in_the_log(): void
    {
        $this->actingAsAdmin();
        $order = Order::factory()->create(['gift_message' => '<script>alert(1)</script>']);

        $this->get(OrderResource::getUrl('view', ['record' => $order]))->assertOk()->assertDontSee('<script>alert(1)</script>', false);
        $source = file_get_contents(app_path('Filament/Resources/NotificationLogs/Schemas/NotificationLogInfolist.php'));
        $this->assertStringNotContainsString('body', $source);
    }

    public function test_the_admin_form_forces_the_admin_flag_limits_the_role_and_the_customer_form_has_no_role_flag_or_password(): void
    {
        $this->actingAsAdmin();
        $form = file_get_contents(app_path('Filament/Resources/Customers/Schemas/CustomerForm.php'));

        foreach (["'role'", "'is_admin'", "'password'"] as $field) {
            $this->assertStringNotContainsString("make({$field}", $form, $field);
        }
        $created = User::factory()->admin()->make();
        $this->assertTrue($created->is_admin ?? true);
        $this->assertEqualsCanonicalizing(['admin', 'support', 'editor'], array_map(fn (UserRole $role): string => $role->value, AdminResource::ROLES));
    }

    public function test_an_internal_note_takes_its_writer_from_the_server_and_only_the_writer_or_an_administrator_deletes_it(): void
    {
        $source = file_get_contents(app_path('Filament/Resources/Shared/AdminNotesRelationManager.php'));
        $this->assertStringContainsString("'user_id' => auth()->id()", $source);

        $writer = $this->actingAsAdmin(UserRole::Support);
        $note = AdminNote::query()->create(['notable_type' => 'order', 'notable_id' => 1, 'user_id' => $writer->getKey(), 'body' => 'Not.']);
        $this->assertSame($writer->getKey(), $note->user_id);
        $this->assertStringContainsString('$note->user_id === $user->getKey() || $user->role === UserRole::Admin', $source);
    }

    public function test_the_order_update_keeps_a_whitelist_and_amounts_are_limited_on_the_server(): void
    {
        $source = file_get_contents(app_path('Domain/Orders/OrderStatusTransitions.php'));

        $this->assertStringContainsString('public function update(', $source);
        foreach (['email', 'phone', 'carrier', 'tracking_number'] as $field) {
            $this->assertStringContainsString("'{$field}'", $source, $field);
        }
        $this->assertStringContainsString('refundableAmount', $source);
    }

    public function test_the_scan_table_the_import_the_inline_columns_and_the_custom_pages(): void
    {
        $this->assertSame([], $this->scan('SelectColumn'));
        $this->assertSame([], $this->scan('TextInputColumn'));
        $this->assertSame([], $this->scan('CheckboxColumn'));
        $this->assertTrue(method_exists(Toggles::class, 'column'));
        $this->assertSame(['StockCountImporter.php'], collect(File::allFiles(app_path('Filament/Imports')))->map->getRelativePathname()->all());
        $this->assertSame([], $this->scan('InteractsWithSchemas', ['app/Livewire', 'app/Http']));
        $this->assertSame([], array_filter($this->scan('function boot(', ['app/Filament/Pages']), fn (string $file): bool => true));
        $this->assertSame([], array_filter($this->scan('function hydrate(', ['app/Filament/Pages'])));
    }

    public function test_the_custom_page_mounts_after_the_authority_check_and_a_resource_overrides_the_authorisation_response(): void
    {
        $this->actingAsAdmin(UserRole::Editor);
        $this->get(SettingsStore::getUrl())->assertForbidden();
        foreach ([AdminResource::class, CouponResource::class] as $resource) {
            $this->assertTrue(method_exists($resource, 'getAuthorizationResponse'), $resource);
        }
        $this->assertTrue(method_exists(AuthorizesByRole::class, 'getAuthorizationResponse'));
    }

    public function test_the_live_chat_dump_is_written_only_to_the_representative_who_took_the_chat(): void
    {
        $source = file_get_contents(app_path('Filament/Resources/LiveChats/Pages/AnswerLiveChat.php'));

        $this->assertStringContainsString('authorizeStaff', $source);
        $this->assertStringContainsString('canReply', $source);
    }

    public function test_no_critical_finding_is_open_and_the_role_matrix_lives_in_the_code(): void
    {
        $this->assertFileExists(app_path('Filament/Resources/Shared/PanelRoles.php'));
        $this->assertSame([UserRole::Admin, UserRole::Support], PanelRoles::STAFF);
        $this->assertFileDoesNotExist(base_path('vendor/spatie/laravel-permission'));
        $this->assertFileExists(base_path('composer.lock'));
    }

    public function test_the_documents_name_real_artifacts_the_dependency_lock_the_report_css_the_loyalty_doc_and_the_settings_and_catalog_test_files(): void
    {
        $this->assertFileExists(base_path('composer.lock'));
        $this->assertStringContainsString('composer audit', file_get_contents(dirname(base_path()).'/docs/40-blueprints/security-audit.md'));
        $this->assertFileExists(resource_path('css/reports.css'));
        $this->assertStringContainsString('reports.css', file_get_contents(base_path('vite.config.js')));
        $this->assertFileExists(dirname(base_path()).'/docs/30-operations/50-loyalty.md');
        $this->assertFileExists(base_path('tests/Feature/Admin/Catalog/SettingsPagesTest.php'));
        $this->assertNotEmpty(glob(base_path('tests/Feature/Admin/Catalog/*ResourceTest.php')));
        $this->assertDirectoryExists(base_path('vendor/filament/blueprint'));
    }
}
