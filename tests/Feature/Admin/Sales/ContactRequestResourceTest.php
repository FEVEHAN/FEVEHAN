<?php

namespace Tests\Feature\Admin\Sales;

use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Filament\Resources\ContactRequests\ContactRequestResource;
use App\Filament\Resources\ContactRequests\Pages\ListContactRequests;
use App\Filament\Resources\ContactRequests\Pages\ViewContactRequest;
use App\Models\AdminNote;
use App\Models\ContactRequest;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Admin\Sales\Concerns\ActsAsPanelUser;
use Tests\TestCase;

class ContactRequestResourceTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_admin_and_support_see_the_list_and_the_message_by_its_number(): void
    {
        $message = ContactRequest::factory()->create(['topic' => 'return', 'message' => 'İade kodum gelmedi.']);

        foreach ([UserRole::Admin, UserRole::Support] as $role) {
            $this->actingAsAdmin($role);

            $this->get(ContactRequestResource::getUrl('index'))
                ->assertOk()
                ->assertSee($message->number);

            $url = ContactRequestResource::getUrl('view', ['record' => $message]);
            $this->assertStringContainsString(strtolower($message->number), $url);

            $this->get($url)
                ->assertOk()
                ->assertSee('İade kodum gelmedi.')
                ->assertSee('İade ve Değişim');
        }
    }

    public function test_customer_and_editor_are_forbidden(): void
    {
        $message = ContactRequest::factory()->create();

        $this->actingAsCustomer();
        $this->get(ContactRequestResource::getUrl('index'))->assertForbidden();

        $this->actingAsAdmin(UserRole::Editor);
        $this->get(ContactRequestResource::getUrl('index'))->assertForbidden();
        $this->get(ContactRequestResource::getUrl('view', ['record' => $message]))->assertForbidden();
    }

    public function test_the_list_shows_open_messages_by_default(): void
    {
        $this->actingAsAdmin();
        $open = ContactRequest::factory()->create();
        $answered = ContactRequest::factory()->answered()->create();

        Livewire::test(ListContactRequests::class)
            ->assertCanSeeTableRecords([$open])
            ->assertCanNotSeeTableRecords([$answered])
            ->filterTable('status', [RequestStatus::Answered->value])
            ->assertCanSeeTableRecords([$answered])
            ->assertCanNotSeeTableRecords([$open]);
    }

    public function test_status_moves_are_written_with_who_did_them(): void
    {
        $user = $this->actingAsAdmin(UserRole::Support);
        $message = ContactRequest::factory()->create();

        Livewire::test(ViewContactRequest::class, ['record' => $message->getRouteKey()])
            ->callAction('startRequest')
            ->assertHasNoActionErrors();

        $this->assertSame(RequestStatus::InProgress, $message->fresh()->status);

        Livewire::test(ViewContactRequest::class, ['record' => $message->getRouteKey()])
            ->callAction('answerRequest', data: ['summary' => 'Kargo takip numarası e-postayla iletildi.'])
            ->assertHasNoActionErrors();

        $message->refresh();
        $this->assertSame(RequestStatus::Answered, $message->status);
        $this->assertNotNull($message->answered_at);

        $notes = AdminNote::query()->where('notable_type', $message->getMorphClass())->where('notable_id', $message->id)->get();
        $this->assertCount(2, $notes);
        $this->assertTrue($notes->every(fn (AdminNote $note): bool => $note->user_id === $user->id));
        $this->assertTrue($notes->contains(fn (AdminNote $note): bool => str_contains($note->body, 'Kargo takip numarası e-postayla iletildi.')));

        Livewire::test(ListContactRequests::class)
            ->filterTable('status', [RequestStatus::Answered->value])
            ->callAction(TestAction::make('closeRequest')->table($message));

        $this->assertSame(RequestStatus::Closed, $message->fresh()->status);

        Livewire::test(ViewContactRequest::class, ['record' => $message->getRouteKey()])
            ->assertActionHidden('startRequest')
            ->assertActionHidden('answerRequest')
            ->callAction('reopenRequest');

        $message->refresh();
        $this->assertSame(RequestStatus::InProgress, $message->status);
        $this->assertNotNull($message->answered_at);
    }

    public function test_only_the_administrator_deletes(): void
    {
        $message = ContactRequest::factory()->create();

        $this->actingAsAdmin(UserRole::Support);
        Livewire::test(ViewContactRequest::class, ['record' => $message->getRouteKey()])
            ->assertActionHidden(DeleteAction::class);

        $this->actingAsAdmin();
        Livewire::test(ViewContactRequest::class, ['record' => $message->getRouteKey()])
            ->callAction(DeleteAction::class);

        $this->assertModelMissing($message);
    }
}
