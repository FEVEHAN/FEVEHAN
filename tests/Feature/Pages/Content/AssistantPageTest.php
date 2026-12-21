<?php

namespace Tests\Feature\Pages\Content;

use App\Domain\Assistant\Events\TranscriptRequested;
use App\Events\ContactSubmitted;
use App\Mail\AssistantTranscript;
use App\Models\AssistantConversation;
use App\Models\ContactRequest;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;

class AssistantPageTest extends ContentPageTestCase
{
    #[Test]
    public function the_assistant_greets_and_offers_questions(): void
    {
        $response = $this->get('/asistan/')->assertOk();

        $this->assertTitle($response, 'Alışveriş Asistanı');
        $response
            ->assertSee('ben yapay zekâ destekli alışveriş asistanıyım')
            ->assertSee('<button class="chip" type="submit" name="suggestion" value="Mum kaç saat yanar?" formnovalidate>', false)
            ->assertSee('id="temsilci"', false)
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->get('/en/assistant/')->assertOk()->assertSee('<html lang="en"', false);
    }

    #[Test]
    public function a_suggestion_is_answered_from_the_faq(): void
    {
        $this->post('/asistan/', ['suggestion' => 'İade nasıl yapılır?'])
            ->assertStatus(303)
            ->assertRedirect(route('assistant').'#chat-text');

        $conversation = AssistantConversation::query()->sole();
        $this->assertCount(3, $conversation->messages);
        $this->assertSame('customer', $conversation->messages[1]['who']);
        $this->assertSame('ai', $conversation->messages[2]['who']);

        $this->get('/asistan/')
            ->assertOk()
            ->assertSee('İade nasıl yapılır?')
            ->assertSee(route('shipping-returns'), false);
    }

    #[Test]
    public function a_scent_question_brings_products(): void
    {
        $this->post('/asistan/', ['message' => 'Amber kokulu bir mum arıyorum'])->assertStatus(303);

        $answer = AssistantConversation::query()->sole()->messages[2];
        $this->assertNotEmpty($answer['products']);

        $this->get('/asistan/')->assertOk()->assertSee('product-card product-card--row', false);
    }

    #[Test]
    public function a_member_sees_the_state_of_their_own_order(): void
    {
        $user = User::factory()->create();
        $order = Order::factory()->for($user)->create();

        $this->actingAs($user)->post('/asistan/', ['message' => 'Siparişim '.$order->number.' nerede?'])->assertStatus(303);

        $answer = AssistantConversation::query()->sole()->messages[2];
        $this->assertStringContainsString($order->number, $answer['html']);
        $this->assertStringContainsString(route('order-detail', $order), $answer['html']);
    }

    #[Test]
    public function someone_else_is_not_told_about_an_order(): void
    {
        $order = Order::factory()->for(User::factory())->create();

        $this->post('/asistan/', ['message' => $order->number])->assertStatus(303);

        $answer = AssistantConversation::query()->sole()->messages[2];
        $this->assertStringNotContainsString((string) $order->status_label, $answer['html']);
        $this->assertStringContainsString(route('order-tracking'), $answer['html']);
    }

    #[Test]
    public function a_member_asking_for_a_person_opens_a_contact_request_once(): void
    {
        Event::fake([ContactSubmitted::class]);
        $user = User::factory()->create();

        $this->actingAs($user)->post('/asistan/', ['message' => 'Dün verdiğim sipariş ne zaman gelir?'])->assertStatus(303);
        $this->actingAs($user)->post('/asistan/', ['message' => 'Temsilci istiyorum'])->assertStatus(303);

        $contact = ContactRequest::query()->sole();
        $this->assertSame($user->id, $contact->user_id);
        $this->assertSame('order', $contact->topic);
        $this->assertStringContainsString('Dün verdiğim sipariş ne zaman gelir?', $contact->message);
        Event::assertDispatchedTimes(ContactSubmitted::class, 1);

        $this->actingAs($user)->get('/asistan/')->assertOk()->assertSee($contact->number);
    }

    #[Test]
    public function a_guest_asking_for_a_person_is_sent_to_the_contact_form(): void
    {
        Event::fake([ContactSubmitted::class]);

        $this->post('/asistan/', ['message' => 'Temsilciyle görüşmek istiyorum'])->assertStatus(303);

        $this->assertSame(0, ContactRequest::query()->count());
        Event::assertNotDispatched(ContactSubmitted::class);
        $this->assertStringContainsString(route('contact', ['topic' => 'other']), AssistantConversation::query()->sole()->messages[3]['html']);
    }

    #[Test]
    public function an_empty_question_is_refused(): void
    {
        $this->from('/asistan/')->post('/asistan/', ['message' => '  '])->assertSessionHasErrors('message');

        $this->assertSame(0, AssistantConversation::query()->count());
    }

    #[Test]
    public function a_member_gets_the_conversation_by_email(): void
    {
        Event::fake([TranscriptRequested::class]);
        $user = User::factory()->create();

        $this->actingAs($user)->post('/asistan/', ['message' => 'Mum kaç saat yanar?']);
        $this->actingAs($user)->post('/asistan/', ['action' => 'email'])
            ->assertStatus(303)
            ->assertSessionHas('status');

        Event::assertDispatched(TranscriptRequested::class, fn (TranscriptRequested $event): bool => $event->email === $user->email);
    }

    #[Test]
    public function the_transcript_email_holds_the_messages(): void
    {
        Mail::fake();
        $user = User::factory()->create();

        $this->actingAs($user)->post('/asistan/', ['message' => 'Mum kaç saat yanar?']);
        $this->actingAs($user)->post('/asistan/', ['action' => 'email'])->assertStatus(303);

        Mail::assertQueued(AssistantTranscript::class, function (AssistantTranscript $mail) use ($user): bool {
            $mail->assertSeeInHtml('Konuşma Kaydınız');
            $mail->assertSeeInHtml('Mum kaç saat yanar?');

            return $mail->hasTo($user->email);
        });
    }

    #[Test]
    public function a_guest_is_asked_to_sign_in_for_the_email(): void
    {
        Event::fake([TranscriptRequested::class]);

        $this->post('/asistan/', ['action' => 'email'])->assertSessionHasErrors('form');

        Event::assertNotDispatched(TranscriptRequested::class);
    }

    #[Test]
    public function the_conversation_can_be_deleted(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/asistan/', ['message' => 'Mum kaç saat yanar?']);
        $this->assertSame(1, AssistantConversation::query()->count());

        $this->actingAs($user)->post('/asistan/', ['action' => 'delete'])->assertStatus(303)->assertSessionHas('status');

        $this->assertSame(0, AssistantConversation::query()->count());
    }

    #[Test]
    public function old_conversations_are_pruned(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/asistan/', ['message' => 'Mum kaç saat yanar?']);
        AssistantConversation::query()->update(['updated_at' => now()->subDays(AssistantConversation::KEEP_DAYS + 1)]);

        $this->artisan('model:prune', ['--model' => [AssistantConversation::class]])->assertSuccessful();

        $this->assertSame(0, AssistantConversation::query()->count());
    }
}
