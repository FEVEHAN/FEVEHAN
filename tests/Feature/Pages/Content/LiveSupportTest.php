<?php

namespace Tests\Feature\Pages\Content;

use App\Domain\Assistant\Events\AgentTyping;
use App\Domain\Assistant\Events\ConversationUpdated;
use App\Domain\Assistant\Events\TranscriptRequested;
use App\Domain\Assistant\LiveSupport;
use App\Enums\ConversationState;
use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Filament\Resources\LiveChats\LiveChatResource;
use App\Filament\Resources\LiveChats\Pages\AnswerLiveChat;
use App\Models\AssistantConversation;
use App\Models\ContactRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\Feature\Seo\RequestsSlashAddresses;
use Tests\TestCase;

class LiveSupportTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase, RequestsSlashAddresses;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-16 11:00:00');
    }

    public function test_asking_for_a_person_joins_the_queue_and_silences_the_assistant(): void
    {
        $this->waiting(User::factory()->create());
        $customer = User::factory()->create();

        $this->travel(1)->minutes();
        $this->actingAs($customer)->post('/asistan/', ['message' => 'Temsilci istiyorum'])->assertStatus(303);

        $conversation = AssistantConversation::query()->where('user_id', $customer->id)->sole();
        $this->assertSame(ConversationState::Queued, $conversation->state);
        $this->get('/asistan/')->assertOk()
            ->assertSee('Sizden önce 1 kişi var')
            ->assertSee('data-chat-channel="private-assistant.'.$conversation->token.'"', false);

        $before = count($conversation->messages);
        $this->post('/asistan/', ['message' => 'Mum kaç saat yanar?'])->assertStatus(303);
        $messages = $conversation->fresh()->messages;
        $this->assertCount($before + 1, $messages);
        $this->assertSame('customer', end($messages)['who']);
    }

    public function test_outside_the_hours_the_conversation_stays_a_request(): void
    {
        $this->travelTo('2026-12-16 23:30:00');
        $customer = User::factory()->create();

        $this->actingAs($customer)->post('/asistan/', ['message' => 'Temsilci istiyorum'])->assertStatus(303);

        $this->assertSame(ConversationState::Ai, AssistantConversation::query()->sole()->state);
        $this->assertSame(1, ContactRequest::query()->count());
    }

    public function test_an_agent_takes_answers_and_closes_the_conversation(): void
    {
        Event::fake([ConversationUpdated::class, AgentTyping::class, TranscriptRequested::class]);
        $this->withoutVite();
        $customer = User::factory()->create();
        $conversation = $this->waiting($customer);
        $agent = $this->actingAsAdmin(UserRole::Support);

        $this->get(LiveChatResource::getUrl('index'))->assertOk();

        Livewire::test(AnswerLiveChat::class, ['record' => $conversation->token])
            ->set('text', 'Merhaba <b>Elif</b> Hanım')
            ->call('send')
            ->assertHasNoErrors()
            ->assertSet('text', '')
            ->assertSee('Merhaba <b>Elif</b> Hanım')
            ->set('text', 'Siparişiniz')
            ->callAction('close');

        $conversation->refresh();
        $this->assertSame(ConversationState::Closed, $conversation->state);
        $this->assertSame($agent->id, $conversation->agent_id);
        $this->assertSame(['system', 'agent', 'system'], array_column(array_slice($conversation->messages, -3), 'who'));
        $this->assertSame(RequestStatus::Answered, $conversation->contactRequest->status);
        Event::assertDispatched(AgentTyping::class);
        Event::assertDispatched(ConversationUpdated::class);
        Event::assertDispatched(TranscriptRequested::class, fn (TranscriptRequested $event): bool => $event->email === $customer->email);

        $this->actingAs($customer)->get('/asistan/')->assertOk()
            ->assertSee('message message--agent', false)
            ->assertSee('Merhaba <b>Elif</b> Hanım')
            ->assertDontSee('data-chat-channel', false);
    }

    public function test_two_agents_never_answer_the_same_customer(): void
    {
        $conversation = $this->waiting(User::factory()->create());
        $support = app(LiveSupport::class);

        $this->assertTrue($support->take($conversation, User::factory()->create(['is_admin' => true])));
        $this->assertFalse($support->reply($conversation, User::factory()->create(['is_admin' => true]), 'Ben de buradayım'));
    }

    public function test_idle_conversations_and_the_evening_queue_are_closed(): void
    {
        $taken = $this->waiting(User::factory()->create());
        app(LiveSupport::class)->take($taken, User::factory()->create());

        $this->artisan('support:close-idle')->assertSuccessful();
        $this->assertSame(ConversationState::Agent, $taken->fresh()->state);

        $this->travel(LiveSupport::IDLE_MINUTES + 1)->minutes();
        $queued = $this->waiting(User::factory()->create());
        $this->artisan('support:close-idle')->assertSuccessful();
        $this->assertSame(ConversationState::Closed, $taken->fresh()->state);
        $this->assertSame(ConversationState::Queued, $queued->fresh()->state);

        $this->travelTo('2026-12-16 23:00:00');
        $this->artisan('support:close-idle')->assertSuccessful();
        $this->assertSame(ConversationState::Closed, $queued->fresh()->state);
        $this->assertSame(RequestStatus::Received, $queued->contactRequest->fresh()->status);
    }

    public function test_only_the_customer_listens_to_the_channel_and_only_staff_opens_the_panel(): void
    {
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'key', 'broadcasting.connections.reverb.secret' => 'secret', 'broadcasting.connections.reverb.app_id' => '1', 'broadcasting.connections.reverb.options.host' => '127.0.0.1']);
        require base_path('routes/channels.php');
        $customer = User::factory()->create();
        $conversation = $this->waiting($customer);
        $request = ['socket_id' => '1234.5678', 'channel_name' => 'private-'.$conversation->channel()];

        $this->actingAs($customer)->postJson('/broadcasting/auth', $request)->assertOk()->assertJsonStructure(['auth']);
        $this->actingAs(User::factory()->create())->postJson('/broadcasting/auth', $request)->assertForbidden();

        $this->withoutVite();
        $this->actingAsAdmin(UserRole::Editor);
        $this->get(LiveChatResource::getUrl('view', ['record' => $conversation]))->assertForbidden();
    }

    private function waiting(User $customer): AssistantConversation
    {
        return AssistantConversation::factory()->create([
            'user_id' => $customer->id,
            'contact_request_id' => ContactRequest::factory()->for($customer)->create()->id,
            'state' => ConversationState::Queued,
            'queued_at' => now(),
            'messages' => [['who' => 'customer', 'at' => now()->toIso8601String(), 'text' => 'Siparişim nerede?']],
        ]);
    }
}
