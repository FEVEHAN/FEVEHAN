<?php

namespace Tests\Feature\Blueprints;

use App\Enums\FormType;
use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Filament\Resources\ContactRequests\Actions\RequestStatusActions;
use App\Filament\Resources\ContactRequests\ContactRequestResource;
use App\Filament\Resources\ContactRequests\Pages\ListContactRequests;
use App\Filament\Resources\ContactRequests\Pages\ViewContactRequest;
use App\Filament\Resources\CorporateQuotes\CorporateQuoteResource;
use App\Filament\Resources\CorporateQuotes\Pages\ListCorporateQuotes;
use App\Filament\Resources\CorporateQuotes\Pages\ViewCorporateQuote;
use App\Filament\Resources\FormSubmissions\FormSubmissionResource;
use App\Filament\Resources\FormSubmissions\Pages\ListFormSubmissions;
use App\Filament\Resources\FormSubmissions\Pages\ViewFormSubmission;
use App\Filament\Resources\KvkkRequests\KvkkRequestResource;
use App\Filament\Resources\KvkkRequests\Pages\ListKvkkRequests;
use App\Filament\Resources\KvkkRequests\Pages\ViewKvkkRequest;
use App\Models\AdminNote;
use App\Models\ContactRequest;
use App\Models\CorporateQuote;
use App\Models\FormSubmission;
use App\Models\KvkkRequest;
use Filament\Actions\DeleteAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The four inbox resources share one status machine (RequestStatusActions):
 * docs/40-blueprints/contact-requests.md, corporate-quotes.md,
 * form-submissions.md and kvkk-requests.md.
 */
class InboxBlueprintTest extends TestCase
{
    use ChecksBlueprint, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /** @return array<string, array{0: class-string, 1: class-string, 2: class-string, 3: class-string, 4: bool}> */
    public static function inboxes(): array
    {
        return [
            'contact' => [ContactRequestResource::class, ListContactRequests::class, ViewContactRequest::class, ContactRequest::class, true],
            'quote' => [CorporateQuoteResource::class, ListCorporateQuotes::class, ViewCorporateQuote::class, CorporateQuote::class, true],
            'form' => [FormSubmissionResource::class, ListFormSubmissions::class, ViewFormSubmission::class, FormSubmission::class, true],
            'kvkk' => [KvkkRequestResource::class, ListKvkkRequests::class, ViewKvkkRequest::class, KvkkRequest::class, false],
        ];
    }

    private function viewPage(string $page, $record)
    {
        return Livewire::test($page, ['record' => $record->getRouteKey()]);
    }

    #[DataProvider('inboxes')]
    public function test_only_list_and_view_pages_exist_and_the_editor_and_customer_are_shut_out(string $resource, string $list, string $view, string $model, bool $deletable): void
    {
        $this->assertSame(['index', 'view'], array_keys($resource::getPages()));
        $this->assertOnlyRolesOpen($resource::getUrl('index'), [UserRole::Admin, UserRole::Support]);
    }

    #[DataProvider('inboxes')]
    public function test_the_default_filter_shows_only_open_records(string $resource, string $list, string $view, string $model, bool $deletable): void
    {
        $this->actingAsAdmin();
        $received = $model::factory()->create(['status' => RequestStatus::Received]);
        $progress = $model::factory()->create(['status' => RequestStatus::InProgress]);
        $closed = $model::factory()->create(['status' => RequestStatus::Closed]);

        Livewire::test($list)->assertCanSeeTableRecords([$received, $progress])->assertCanNotSeeTableRecords([$closed]);
    }

    #[DataProvider('inboxes')]
    public function test_each_move_is_offered_only_from_its_allowed_statuses(string $resource, string $list, string $view, string $model, bool $deletable): void
    {
        $this->actingAsAdmin();
        $matrix = [
            [RequestStatus::Received, ['startRequest' => true, 'answerRequest' => true, 'closeRequest' => true, 'reopenRequest' => false]],
            [RequestStatus::InProgress, ['startRequest' => false, 'answerRequest' => true, 'closeRequest' => true, 'reopenRequest' => false]],
            [RequestStatus::Answered, ['startRequest' => false, 'answerRequest' => false, 'closeRequest' => true, 'reopenRequest' => true]],
            [RequestStatus::Closed, ['startRequest' => false, 'answerRequest' => false, 'closeRequest' => false, 'reopenRequest' => true]],
        ];

        foreach ($matrix as [$status, $expected]) {
            $record = $model::factory()->create(['status' => $status]);

            foreach ($expected as $action => $visible) {
                $test = $this->viewPage($view, $record);
                $visible ? $test->assertActionVisible($action) : $test->assertActionHidden($action);
            }
        }
    }

    #[DataProvider('inboxes')]
    public function test_the_moves_change_the_status_and_write_a_note_with_the_actor(string $resource, string $list, string $view, string $model, bool $deletable): void
    {
        $admin = $this->actingAsAdmin();
        $record = $model::factory()->create(['status' => RequestStatus::Received, 'answered_at' => null]);

        $this->viewPage($view, $record)->callAction('startRequest');
        $this->assertSame(RequestStatus::InProgress, $record->fresh()->status);

        $note = AdminNote::query()->where('notable_type', $record->getMorphClass())->where('notable_id', $record->getKey())->latest('id')->firstOrFail();
        $this->assertSame('Durum: Alındı → İnceleniyor.', $note->body);
        $this->assertSame($admin->getKey(), $note->user_id);

        $this->viewPage($view, $record)->callAction('answerRequest', ['summary' => 'Telefonla bilgi verildi.']);
        $record->refresh();
        $this->assertSame(RequestStatus::Answered, $record->status);
        $this->assertNotNull($record->answered_at);
        $answeredAt = $record->answered_at->toDateTimeString();
        $this->assertTrue(AdminNote::query()->where('notable_id', $record->getKey())->where('body', 'like', '%Yanıt özeti: Telefonla bilgi verildi.%')->exists());

        $this->viewPage($view, $record)->callAction('reopenRequest');
        $record->refresh();
        $this->assertSame(RequestStatus::InProgress, $record->status);
        $this->assertSame($answeredAt, $record->answered_at->toDateTimeString());

        $this->viewPage($view, $record)->callAction('closeRequest');
        $this->assertSame(RequestStatus::Closed, $record->fresh()->status);
    }

    #[DataProvider('inboxes')]
    public function test_a_stale_move_is_refused_on_the_server_and_the_summary_is_capped(string $resource, string $list, string $view, string $model, bool $deletable): void
    {
        $this->actingAsAdmin();
        $record = $model::factory()->create(['status' => RequestStatus::Received]);
        $page = $this->viewPage($view, $record);

        $record->forceFill(['status' => RequestStatus::Closed])->save();
        RequestStatusActions::move($record, [RequestStatus::Received], RequestStatus::InProgress);
        $this->assertSame(RequestStatus::Closed, $record->fresh()->status);
        $this->assertSame(0, AdminNote::query()->where('notable_id', $record->getKey())->where('notable_type', $record->getMorphClass())->count());

        $open = $model::factory()->create(['status' => RequestStatus::Received]);
        $this->viewPage($view, $open)->callAction('answerRequest', ['summary' => str_repeat('a', 2001)])->assertHasActionErrors(['summary' => 'max']);
    }

    #[DataProvider('inboxes')]
    public function test_support_changes_the_status_and_only_the_administrator_deletes(string $resource, string $list, string $view, string $model, bool $deletable): void
    {
        $record = $model::factory()->create(['status' => RequestStatus::Received]);

        $this->actingAsAdmin(UserRole::Support);
        $this->viewPage($view, $record)->callAction('startRequest');
        $this->assertSame(RequestStatus::InProgress, $record->fresh()->status);
        $this->assertFalse($resource::allows('delete'));

        $this->actingAsAdmin();
        $this->assertSame($deletable, $resource::allows('delete'));

        if ($deletable) {
            $this->viewPage($view, $record)->callAction(DeleteAction::class);
            $this->assertModelMissing($record);
        }
    }

    public function test_the_contact_message_is_shown_as_plain_text_and_the_ip_only_to_the_administrator(): void
    {
        $message = ContactRequest::factory()->create(['message' => "Birinci satır <b>kalın</b>\nİkinci satır", 'ip_address' => '203.0.113.9']);

        $this->actingAsAdmin(UserRole::Support);
        $this->get(ContactRequestResource::getUrl('view', ['record' => $message]))->assertOk()->assertSee('&lt;b&gt;kalın&lt;/b&gt;', false)->assertDontSee('203.0.113.9');

        $this->actingAsAdmin();
        $this->get(ContactRequestResource::getUrl('view', ['record' => $message]))->assertOk()->assertSee('203.0.113.9');
    }

    public function test_the_contact_list_has_its_filters_columns_and_opens_a_row_by_its_number(): void
    {
        $this->actingAsAdmin();
        $message = ContactRequest::factory()->create();

        $this->assertListHas(ListContactRequests::class, columns: ['number', 'topic', 'name', 'email', 'order_number', 'status', 'created_at', 'answered_at'], filters: ['status', 'topic', 'received_between']);
        $this->assertStringContainsString(strtolower($message->number), ContactRequestResource::getUrl('view', ['record' => $message]));
    }

    public function test_the_kvkk_answer_needs_a_summary(): void
    {
        $this->actingAsAdmin();
        $record = KvkkRequest::factory()->create(['status' => RequestStatus::Received]);

        $this->viewPage(ViewKvkkRequest::class, $record)->callAction('answerRequest', ['summary' => ''])->assertHasActionErrors(['summary' => 'required']);
        $this->assertSame(RequestStatus::Received, $record->fresh()->status);
    }

    public function test_the_press_page_is_not_a_form_type(): void
    {
        $this->assertNull(FormType::tryFrom('press'));
        $this->assertNotContains('Press', array_column(FormType::cases(), 'name'));
    }
}
