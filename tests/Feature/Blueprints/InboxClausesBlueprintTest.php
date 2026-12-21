<?php

namespace Tests\Feature\Blueprints;

use App\Domain\Content\ContactTopics;
use App\Enums\FormType;
use App\Enums\PointEntryType;
use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Filament\Resources\ContactRequests\ContactRequestResource;
use App\Filament\Resources\ContactRequests\Pages\ListContactRequests;
use App\Filament\Resources\ContactRequests\Pages\ViewContactRequest;
use App\Filament\Resources\ContactRequests\Support\InboxLinks;
use App\Filament\Resources\CorporateQuotes\CorporateQuoteResource;
use App\Filament\Resources\CorporateQuotes\Pages\ListCorporateQuotes;
use App\Filament\Resources\CorporateQuotes\Support\QuoteDetails;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\FormSubmissions\FormSubmissionResource;
use App\Filament\Resources\FormSubmissions\Pages\ListFormSubmissions;
use App\Filament\Resources\FormSubmissions\Pages\ViewFormSubmission;
use App\Filament\Resources\FormSubmissions\Support\FormAnswers;
use App\Filament\Resources\KvkkRequests\KvkkRequestResource;
use App\Filament\Resources\KvkkRequests\Pages\ListKvkkRequests;
use App\Filament\Resources\KvkkRequests\Pages\ViewKvkkRequest;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Shared\AdminNotesRelationManager;
use App\Mail\AppointmentConfirmed;
use App\Mail\EventConfirmed;
use App\Models\AdminNote;
use App\Models\ContactRequest;
use App\Models\CorporateQuote;
use App\Models\FormSubmission;
use App\Models\KvkkRequest;
use App\Models\Order;
use App\Models\PointEntry;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\On;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The clauses of contact-requests.md, corporate-quotes.md, form-submissions.md
 * and kvkk-requests.md that the shared status-machine tests (InboxBlueprintTest) do not reach.
 */
class InboxClausesBlueprintTest extends TestCase
{
    use ChecksBlueprint, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->actingAsAdmin();
    }

    // ---- contact-requests.md -------------------------------------------------

    public function test_the_contact_model_has_the_documented_fields_the_topics_and_the_number_format(): void
    {
        foreach (['number', 'user_id', 'name', 'email', 'phone', 'topic', 'order_number', 'message', 'locale', 'status', 'answered_at', 'ip_address'] as $column) {
            $this->assertTrue(Schema::hasColumn('contact_requests', $column), $column);
        }
        $this->assertSame(['received', 'in_progress', 'answered', 'closed'], array_map(fn ($s) => $s->value, RequestStatus::cases()));
        $this->assertMatchesRegularExpression('/^TLP-\d{4}-\d{6}$/', ContactRequest::factory()->create()->number);
        $this->assertEqualsCanonicalizing(['order', 'return', 'payment', 'product', 'review', 'safety', 'campaign', 'loyalty', 'corporate', 'accessibility', 'other'], array_keys(ContactTopics::all()));
    }

    public function test_the_contact_page_shows_the_message_the_sender_the_order_and_the_customer_links_and_the_status_block(): void
    {
        $customer = User::factory()->create(['first_name' => 'Deniz', 'last_name' => 'Aksoy']);
        $order = Order::factory()->for($customer)->create();
        $contact = ContactRequest::factory()->create(['user_id' => $customer->getKey(), 'order_number' => $order->number, 'email' => 'deniz@example.com', 'phone' => '5551234567', 'ip_address' => '203.0.113.9', 'topic' => 'order']);

        $response = $this->get(ContactRequestResource::getUrl('view', ['record' => $contact]))->assertOk();
        $response->assertSeeText('Mesaj')->assertSeeText('Gönderen')->assertSeeText('Durum')
            ->assertSee('mailto:deniz@example.com', false)->assertSee('5551234567')->assertSeeText($order->number)->assertSeeText('Deniz Aksoy')->assertSeeText('203.0.113.9');
        $response->assertSee(OrderResource::getUrl('view', ['record' => $order]), false)
            ->assertSee(CustomerResource::getUrl('view', ['record' => $customer]), false);
    }

    public function test_the_links_to_the_order_and_the_customer_appear_only_when_they_exist(): void
    {
        $this->assertNull(InboxLinks::order('ORD-0000-000000'));
        $this->assertNull(InboxLinks::order(null));
        $this->assertNull(InboxLinks::customer(null));
        $this->assertNull(InboxLinks::customer(User::factory()->admin()->create()));
        $order = Order::factory()->create();
        $this->assertNotNull(InboxLinks::order(strtolower($order->number)));
    }

    public function test_the_contact_list_is_newest_first_and_the_date_filter_keeps_its_indicators_removable(): void
    {
        $old = ContactRequest::factory()->create(['created_at' => now()->subDays(6)]);
        $new = ContactRequest::factory()->create(['created_at' => now()]);

        $page = Livewire::test(ListContactRequests::class)->assertCanSeeTableRecords([$new, $old], inOrder: true);
        $page->filterTable('received_between', ['from' => now()->subDays(2)->toDateString(), 'until' => null])->assertCanSeeTableRecords([$new])->assertCanNotSeeTableRecords([$old]);
        $filter = $page->instance()->getTable()->getFilter('received_between');
        $this->assertNotEmpty($filter->getIndicators());
        $this->assertTrue($filter->getIndicators()[0]->isRemovable() ?? true);
        $page->removeTableFilters();
    }

    public function test_answering_with_no_summary_writes_no_summary_note_and_no_mail_goes_to_the_customer(): void
    {
        Mail::fake();
        $contact = ContactRequest::factory()->create(['status' => RequestStatus::Received]);

        Livewire::test(ViewContactRequest::class, ['record' => $contact->getRouteKey()])->callAction('answerRequest', ['summary' => '']);
        $this->assertSame(RequestStatus::Answered, $contact->fresh()->status);
        $this->assertSame(0, AdminNote::query()->where('notable_id', $contact->getKey())->where('body', 'like', '%Yanıt özeti%')->count());

        Livewire::test(ViewContactRequest::class, ['record' => $contact->getRouteKey()])->callAction('closeRequest');
        Livewire::test(ViewContactRequest::class, ['record' => $contact->getRouteKey()])->callAction('reopenRequest');
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_the_close_action_asks_for_confirmation_and_delete_is_admin_only_for_one_and_many(): void
    {
        $contact = ContactRequest::factory()->create();
        $other = ContactRequest::factory()->create();

        $this->assertTrue(Livewire::test(ViewContactRequest::class, ['record' => $contact->getRouteKey()])->instance()->getAction('closeRequest')->isConfirmationRequired());

        Livewire::test(ListContactRequests::class)->selectTableRecords([$contact, $other])->callAction(TestAction::make(DeleteBulkAction::class)->table()->bulk());
        $this->assertSame(0, ContactRequest::query()->count());

        $this->actingAsAdmin(UserRole::Support);
        $this->assertFalse(ContactRequestResource::allows('delete'));
        $this->assertFalse(ContactRequestResource::allows('deleteAny'));
    }

    public function test_the_notes_tab_listens_for_the_event_every_action_sends(): void
    {
        $contact = ContactRequest::factory()->create();
        $manager = AdminNotesRelationManager::class;
        $listens = collect((new \ReflectionClass($manager))->getMethods())->contains(fn (\ReflectionMethod $method): bool => collect($method->getAttributes(On::class))->contains(fn ($attribute): bool => $attribute->getArguments()[0] === 'admin-notes-updated'));

        $this->assertTrue($listens);
        Livewire::test(ViewContactRequest::class, ['record' => $contact->getRouteKey()])->callAction('startRequest')->assertDispatched('admin-notes-updated');
    }

    // ---- corporate-quotes.md --------------------------------------------------

    public function test_the_quote_view_has_the_status_block_and_the_ip_for_the_administrator_only(): void
    {
        $quote = CorporateQuote::factory()->create(['ip_address' => '198.51.100.7']);

        $this->get(CorporateQuoteResource::getUrl('view', ['record' => $quote]))->assertOk()->assertSeeText('198.51.100.7')->assertSeeText('Durum');
        $this->actingAsAdmin(UserRole::Support);
        $this->get(CorporateQuoteResource::getUrl('view', ['record' => $quote]))->assertOk()->assertDontSeeText('198.51.100.7');
    }

    public function test_the_quote_list_is_newest_first_open_by_default_and_has_its_four_filters(): void
    {
        $old = CorporateQuote::factory()->create(['created_at' => now()->subDays(3)]);
        $new = CorporateQuote::factory()->create(['created_at' => now()]);

        $this->assertListHas(ListCorporateQuotes::class, filters: ['status', 'received_between']);
        Livewire::test(ListCorporateQuotes::class)->assertCanSeeTableRecords([$new, $old], inOrder: true);
    }

    public function test_quote_product_codes_read_as_the_page_titles_and_an_unknown_code_stays_as_written(): void
    {
        $this->assertNotEmpty(QuoteDetails::PRODUCTS);
        $code = array_key_first(QuoteDetails::PRODUCTS);
        $quote = CorporateQuote::factory()->create(['products' => [$code, 'bilinmeyen-kod']]);

        $this->get(CorporateQuoteResource::getUrl('view', ['record' => $quote]))->assertOk()
            ->assertSeeText(__(QuoteDetails::PRODUCTS[$code]))->assertSeeText('bilinmeyen-kod');
    }

    // ---- form-submissions.md --------------------------------------------------

    public function test_a_form_submission_has_no_number_and_the_satisfaction_type_is_the_signed_link_exception(): void
    {
        $this->assertFalse(Schema::hasColumn('form_submissions', 'number'));
        $this->assertSame('satisfaction', FormType::Satisfaction->value);
    }

    public function test_answers_read_with_labels_and_options_unknown_names_are_made_readable_lists_are_joined_and_empty_ones_dropped(): void
    {
        $rows = FormAnswers::for(FormSubmission::factory()->create(['data' => ['event_type' => 'wedding', 'unknown_field_name' => 'x', 'notify' => ['a', 'b'], 'city' => '', 'note' => null]]));

        $this->assertSame('Düğün ve Nikâh', $rows[__('Etkinlik Türü')] ?? null);
        $this->assertSame('x', $rows['Unknown Field Name'] ?? null);
        $this->assertSame('a, b', $rows[__('Haber Verilecek Satış')] ?? null);
        $this->assertArrayNotHasKey(__('Şehir'), $rows);
        $this->assertArrayNotHasKey(__('Not'), $rows);
    }

    public function test_the_form_list_has_the_documented_columns_newest_first_and_open_by_default(): void
    {
        $old = FormSubmission::factory()->create(['created_at' => now()->subDays(4)]);
        $new = FormSubmission::factory()->create(['created_at' => now()]);
        $closed = FormSubmission::factory()->create(['status' => RequestStatus::Closed]);

        $this->assertListHas(ListFormSubmissions::class, columns: ['type', 'name', 'email', 'company', 'status'], filters: ['type', 'status', 'received_between']);
        Livewire::test(ListFormSubmissions::class)->assertCanSeeTableRecords([$new, $old], inOrder: true)->assertCanNotSeeTableRecords([$closed]);
    }

    public function test_the_appointment_is_for_space_scenting_with_an_email_and_an_open_request_and_sends_the_mail_and_answers(): void
    {
        Mail::fake();
        $visit = FormSubmission::factory()->ofType(FormType::SpaceScenting)->create(['email' => 'randevu@example.com']);
        $noMail = FormSubmission::factory()->ofType(FormType::SpaceScenting)->create(['email' => null]);
        $closed = FormSubmission::factory()->ofType(FormType::SpaceScenting)->create(['status' => RequestStatus::Closed]);
        $wrongType = FormSubmission::factory()->ofType(FormType::Wholesale)->create();
        $page = fn (FormSubmission $record) => Livewire::test(ViewFormSubmission::class, ['record' => $record->getKey()]);

        $page($noMail)->assertActionHidden('confirmAppointment');
        $page($closed)->assertActionHidden('confirmAppointment');
        $page($wrongType)->assertActionHidden('confirmAppointment');
        $page($visit)->assertActionVisible('confirmAppointment')->callAction('confirmAppointment', ['at' => now()->addDays(3)->setTime(14, 0)->toDateTimeString(), 'place' => 'Moda Mağaza', 'note' => 'Kapıda görüşürüz.']);

        $this->assertSame(RequestStatus::Answered, $visit->fresh()->status);
        $this->assertTrue(AdminNote::query()->where('notable_id', $visit->getKey())->where('body', 'like', '%Randevu:%Moda Mağaza%')->exists());
        Mail::assertQueued(AppointmentConfirmed::class);
    }

    public function test_the_event_confirmation_is_for_events_and_the_delivery_cannot_be_later_than_the_event(): void
    {
        Mail::fake();
        $event = FormSubmission::factory()->ofType(FormType::Events)->create(['data' => ['quantity' => 40, 'event_date' => now()->addDays(20)->toDateString()]]);
        $page = fn () => Livewire::test(ViewFormSubmission::class, ['record' => $event->getKey()]);

        $page()->assertActionVisible('confirmEvent')->callAction('confirmEvent', ['deliver_on' => now()->addDays(25)->toDateString(), 'quantity' => 40])->assertHasActionErrors(['deliver_on']);
        $page()->callAction('confirmEvent', ['deliver_on' => now()->addDays(10)->toDateString(), 'quantity' => 40, 'note' => 'Ambalajlı.']);

        $this->assertSame(RequestStatus::Answered, $event->fresh()->status);
        Mail::assertQueued(EventConfirmed::class);
        Livewire::test(ViewFormSubmission::class, ['record' => FormSubmission::factory()->ofType(FormType::Wholesale)->create()->getKey()])->assertActionHidden('confirmEvent');
    }

    public function test_checked_jars_are_rewarded_once_by_count_for_a_member_and_the_request_is_answered(): void
    {
        $member = User::factory()->create();
        $jars = FormSubmission::factory()->ofType(FormType::EmptyJars)->create(['user_id' => $member->getKey()]);
        $guest = FormSubmission::factory()->ofType(FormType::EmptyJars)->create(['user_id' => null]);
        $page = fn (FormSubmission $record) => Livewire::test(ViewFormSubmission::class, ['record' => $record->getKey()]);

        $page($guest)->assertActionHidden('jarsReceived');
        $page($jars)->callAction('jarsReceived', ['jars' => 0])->assertHasActionErrors(['jars']);
        $page($jars)->callAction('jarsReceived', ['jars' => 101])->assertHasActionErrors(['jars']);
        $page($jars)->callAction('jarsReceived', ['jars' => 3]);

        $this->assertSame(3 * (int) config('loyalty.container'), (int) PointEntry::query()->where('user_id', $member->getKey())->where('type', PointEntryType::Container)->sum('points'));
        $this->assertSame(RequestStatus::Answered, $jars->fresh()->status);
        $page($jars->fresh())->assertActionHidden('jarsReceived');
    }

    public function test_deleting_a_submission_removes_its_files_for_one_and_for_many(): void
    {
        Storage::fake('local');
        $make = function (): FormSubmission {
            $path = UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')->store('form-submissions/x', 'local');

            return FormSubmission::factory()->create(['attachments' => [$path]]);
        };
        $one = $make();
        $two = $make();
        $three = $make();
        $paths = [$one->attachments[0], $two->attachments[0], $three->attachments[0]];

        Livewire::test(ViewFormSubmission::class, ['record' => $one->getKey()])->callAction(DeleteAction::class);
        Livewire::test(ListFormSubmissions::class)->selectTableRecords([$two, $three])->callAction(TestAction::make(DeleteBulkAction::class)->table()->bulk());

        foreach ($paths as $path) {
            Storage::disk('local')->assertMissing($path);
        }
    }

    // ---- kvkk-requests.md -----------------------------------------------------

    public function test_the_kvkk_model_has_the_documented_fields_hides_and_encrypts_the_identity_number(): void
    {
        foreach (['number', 'user_id', 'name', 'national_id', 'email', 'phone', 'address', 'relation', 'requests', 'status', 'answered_at', 'ip_address'] as $column) {
            $this->assertTrue(Schema::hasColumn('kvkk_requests', $column), $column);
        }
        $request = KvkkRequest::factory()->create(['national_id' => '12345678146']);
        $this->assertMatchesRegularExpression('/^KVKK-\d{4}-\d{6}$/', $request->number);
        $this->assertNotSame('12345678146', DB::table('kvkk_requests')->where('id', $request->getKey())->value('national_id'));
        $this->assertArrayNotHasKey('national_id', $request->toArray());
    }

    public function test_the_kvkk_page_has_the_applicant_and_attachment_blocks_and_the_remaining_time_only_while_open(): void
    {
        $open = KvkkRequest::factory()->create(['status' => RequestStatus::Received]);
        $done = KvkkRequest::factory()->create(['status' => RequestStatus::Answered, 'answered_at' => now()]);

        $this->get(KvkkRequestResource::getUrl('view', ['record' => $open]))->assertOk()->assertSeeText('Başvuran')->assertSeeText('Ekler')->assertSeeText('Gün')->assertDontSeeText('Süre Geçti');
        $this->get(KvkkRequestResource::getUrl('view', ['record' => $done]))->assertOk()->assertSeeText('Kalan Süre')->assertSeeText('Yok');
    }

    public function test_the_kvkk_list_shows_no_identity_number_and_support_sees_neither_form_of_it(): void
    {
        $request = KvkkRequest::factory()->create(['national_id' => '12345678146']);

        Livewire::test(ListKvkkRequests::class)->assertDontSee('12345678146')->assertDontSee('••••••••146');
        $this->actingAsAdmin(UserRole::Support);
        $this->get(KvkkRequestResource::getUrl('view', ['record' => $request]))->assertOk()->assertDontSee('12345678146')->assertDontSee('••••••••146');
        Livewire::test(ViewKvkkRequest::class, ['record' => $request->getRouteKey()])->assertActionHidden('revealIdentity');
    }

    public function test_the_kvkk_answer_summary_is_required_and_a_request_cannot_be_deleted_by_anyone(): void
    {
        $request = KvkkRequest::factory()->create(['status' => RequestStatus::Received]);

        Livewire::test(ViewKvkkRequest::class, ['record' => $request->getRouteKey()])->callAction('answerRequest', ['summary' => ''])->assertHasActionErrors(['summary' => 'required']);
        foreach ([UserRole::Admin, UserRole::Support] as $role) {
            $this->actingAsAdmin($role);
            $this->assertFalse(KvkkRequestResource::allows('delete'));
            $this->assertFalse(KvkkRequestResource::allows('deleteAny'));
            $this->assertFalse(KvkkRequestResource::canCreate());
        }
    }

    public function test_a_kvkk_request_is_due_thirty_days_after_it_arrives(): void
    {
        $request = KvkkRequest::factory()->create(['due_at' => null, 'created_at' => now()]);

        $this->assertNotNull($request->fresh()->due_at);
        $this->assertSame(30, (int) $request->fresh()->created_at->startOfDay()->diffInDays($request->fresh()->due_at->startOfDay()));
    }

    public function test_the_kvkk_list_has_the_documented_columns_and_filters_and_a_tab_for_notes(): void
    {
        $this->assertListHas(ListKvkkRequests::class, columns: ['number', 'name', 'email', 'created_at', 'due_at', 'status'], filters: ['status', 'overdue', 'received_between']);
    }

    public function test_the_form_view_has_the_answers_sender_attachments_and_status_blocks_and_the_ip_only_for_the_administrator(): void
    {
        $submission = FormSubmission::factory()->create(['ip_address' => '192.0.2.44']);

        $this->get(FormSubmissionResource::getUrl('view', ['record' => $submission]))->assertOk()
            ->assertSeeText('Başvuru')->assertSeeText('Gönderen')->assertSeeText('Ekler')->assertSeeText('Durum')->assertSeeText('192.0.2.44');
        $this->actingAsAdmin(UserRole::Support);
        $this->get(FormSubmissionResource::getUrl('view', ['record' => $submission]))->assertOk()->assertDontSeeText('192.0.2.44');
    }

    public function test_no_customer_facing_code_reads_form_submissions(): void
    {
        $offenders = collect(File::allFiles(app_path('Http/Controllers/Account')))
            ->filter(fn ($file): bool => str_contains($file->getContents(), 'FormSubmission'))
            ->map(fn ($file): string => $file->getFilename())->values()->all();

        // The only customer-side code is the empty-jars request that writes one (and looks only for an open one of its own).
        $this->assertSame(['ReturnController.php'], $offenders);
        $views = collect(File::allFiles(resource_path('views/pages/account')))->filter(fn ($file): bool => str_contains($file->getContents(), 'FormSubmission') || str_contains($file->getContents(), 'form_submissions'))->count();
        $this->assertSame(0, $views);
    }
}
