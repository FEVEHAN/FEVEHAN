<?php

namespace App\Domain\Assistant;

use App\Domain\Assistant\Events\CustomerWaiting;
use App\Domain\Assistant\Events\TranscriptRequested;
use App\Domain\Content\ContactTopics;
use App\Domain\Content\SupportHours;
use App\Enums\ConversationState;
use App\Enums\RequestStatus;
use App\Events\ContactSubmitted;
use App\Models\AssistantConversation;
use App\Models\ContactRequest;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The visitor's conversation with the assistant: found by the token kept
 * in the session (a member's latest one from another device too), asked,
 * handed over to the team, sent by e-mail or deleted.
 *
 * A hand-over opens a contact request (TLP-…) with the whole conversation
 * as its message (ContactSubmitted), for a signed-in member; a guest is
 * sent to the contact form with the topic chosen, because the team
 * answers by e-mail and only the account holder may see an order. Asking
 * again later puts the longer conversation on the same request and opens
 * it again. While
 * live support is open the conversation also joins its queue
 * (LiveSupport): until it is closed, what the customer writes goes to the
 * agent and the assistant stays silent.
 */
final class Conversations
{
    private const SESSION = 'assistant.conversation';

    /** Characters of the conversation a contact request holds: the latest ones. */
    private const REQUEST_LIMIT = 2000;

    public function __construct(private Assistant $assistant) {}

    public function current(Request $request): ?AssistantConversation
    {
        $token = $request->session()->get(self::SESSION);
        $user = $request->user();

        $conversation = is_string($token)
            ? AssistantConversation::query()->recent()->where('token', $token)->first()
            : null;

        if ($conversation !== null && $conversation->user_id !== null && $conversation->user_id !== $user?->id) {
            $conversation = null;
        }

        if ($conversation === null && $user !== null) {
            $conversation = AssistantConversation::query()->recent()->where('user_id', $user->id)->latest('updated_at')->latest('id')->first();
        }

        return $conversation;
    }

    /** The question and its answer, added to the conversation (started when there is none). */
    public function ask(Request $request, string $question): AssistantConversation
    {
        $conversation = $this->current($request) ?? $this->start($request);

        $conversation = DB::transaction(fn (): AssistantConversation => $this->add(
            AssistantConversation::query()->lockForUpdate()->findOrFail($conversation->id),
            $request->user(),
            $question,
        ));

        /* A guest who was asked to sign in comes back here, not to the account. */
        if ($request->user() === null && $conversation->wasHandedOver()) {
            redirect()->setIntendedUrl(route('assistant').'#chat-text');
        }

        return $conversation;
    }

    private function add(AssistantConversation $conversation, ?User $user, string $question): AssistantConversation
    {
        $asked = ['who' => 'customer', 'at' => now()->toIso8601String(), 'text' => mb_substr(Sensitive::mask(trim($question)), 0, 1000)];

        if ($conversation->state->isLive()) {
            $conversation->addMessages([$asked]);
            $conversation->save();

            return $conversation;
        }

        $conversation->state = ConversationState::Ai;
        $reply = $this->assistant->answer($asked['text'], $user);

        $messages = $conversation->messages;
        $messages[] = $asked;
        $messages[] = $reply->toMessage();

        if ($reply->handover) {
            $messages[] = $this->handOver($conversation, $user, $reply->topic ?? 'other', $messages);
        }

        $conversation->forceFill(['messages' => $messages, 'user_id' => $conversation->user_id ?? $user?->id])->save();

        if ($conversation->state === ConversationState::Queued) {
            CustomerWaiting::dispatch($conversation);
        }

        return $conversation;
    }

    /** “E-postama Gönder”: false when there is no address to send to. */
    public function email(Request $request): bool
    {
        $conversation = $this->current($request);
        $user = $request->user();

        if ($conversation === null || $user === null) {
            return false;
        }

        TranscriptRequested::dispatch($conversation, (string) $user->email);

        return true;
    }

    /** “Konuşmayı Sil”: false when there is none. */
    public function delete(Request $request): bool
    {
        $deleted = (bool) $this->current($request)?->delete();
        $request->session()->forget(self::SESSION);

        return $deleted;
    }

    /**
     * The conversation as plain text (the hand-over's message and the
     * e-mail): one line per message, time and who wrote it. customer: the
     * name the team reads instead of “Siz”.
     */
    public static function transcript(AssistantConversation $conversation, ?string $customer = null): string
    {
        return collect($conversation->messages)
            ->reject(fn (array $message): bool => ($message['who'] ?? '') === 'system')
            ->map(function (array $message) use ($customer): string {
                $who = ($message['who'] ?? '') === 'customer' && filled($customer) ? $customer : self::author($message);
                $text = self::plain($message);
                $time = isset($message['at']) ? time_text(now()->parse($message['at'])) : '';

                return trim($time.' '.labelled($who, trim($text)));
            })
            ->implode("\n");
    }

    /**
     * A message's words without markup, the products it showed by name.
     *
     * @param  array<string, mixed>  $message
     */
    public static function plain(array $message): string
    {
        $text = (string) ($message['text'] ?? html_entity_decode(strip_tags((string) ($message['html'] ?? '')), ENT_QUOTES | ENT_HTML5));

        return trim($text.' '.implode(', ', self::productNames($message)));
    }

    /**
     * @param  array<string, mixed>  $message
     * @return list<string>
     */
    public static function productNames(array $message): array
    {
        $ids = array_values((array) ($message['products'] ?? []));

        return $ids === [] ? [] : Product::query()->whereIn('id', $ids)->get()
            ->sortBy(fn (Product $product): int|false => array_search($product->id, $ids, true))
            ->map(fn (Product $product): string => (string) $product->name)
            ->values()
            ->all();
    }

    /** @param  array<string, mixed>  $message */
    public static function author(array $message): string
    {
        return match ($message['who'] ?? '') {
            'customer' => __('Siz'),
            'agent' => (string) ($message['author'] ?? __('Müşteri Deneyimi')),
            default => __('Alışveriş Asistanı'),
        };
    }

    private function start(Request $request): AssistantConversation
    {
        $conversation = AssistantConversation::query()->create([
            'token' => (string) Str::uuid(),
            'user_id' => $request->user()?->id,
            'locale' => app()->getLocale(),
            'messages' => [Assistant::welcome()->toMessage()],
        ]);

        $request->session()->put(self::SESSION, $conversation->token);

        return $conversation;
    }

    /**
     * The system line after a hand-over.
     *
     * @param  list<array<string, mixed>>  $messages
     * @return array{who: string, at: string, html: string}
     */
    private function handOver(AssistantConversation $conversation, ?User $user, string $topic, array $messages): array
    {
        $line = fn (string $html): array => ['who' => 'system', 'at' => now()->toIso8601String(), 'html' => $html];

        if ($user === null) {
            return $line(tagged(
                __('Temsilcimiz hesabınızı yalnız siz giriş yaptığınızda görebilir. <0>Giriş yapıp</0> buraya yeniden “temsilci” yazın ya da <1>İletişim formunu</1> doldurun; 1 iş günü içinde e-postayla yanıt veririz.'),
                ['<a href="'.e(route('login')).'">', '<a href="'.e(route('contact', ['topic' => $topic])).'#ct-form">'],
            )->toHtml());
        }

        $open = SupportHours::live()->isOpen();

        if ($open) {
            $conversation->state = ConversationState::Queued;
            $conversation->queued_at = now();
            $conversation->agent_id = null;
        }

        $draft = $conversation->replicate()->forceFill(['messages' => $messages]);
        $message = self::latest(self::transcript($draft, $user->full_name));
        $contact = $conversation->contactRequest;

        if ($contact !== null) {
            $contact->update(['message' => $message, 'status' => RequestStatus::Received, 'answered_at' => null]);

            return $line(e($open
                ? __('Temsilci sırasındasınız. Konuşmanız :number numaralı talebinizde; temsilcimiz tamamını görür ve burada yanıtlar.', ['number' => $contact->number])
                : __('Mesai dışındayız. Konuşmanız :number numaralı talebinize eklendi; ertesi iş günü e-postayla yanıt veririz.', ['number' => $contact->number])));
        }

        $contact = ContactRequest::query()->create([
            'user_id' => $user->id,
            'name' => Str::limit($user->full_name, 120, ''),
            'email' => (string) $user->email,
            'topic' => ContactTopics::fromQuery($topic) ?? 'other',
            'message' => $message,
            'locale' => app()->getLocale(),
        ]);

        $conversation->contact_request_id = $contact->id;
        ContactSubmitted::dispatch($contact, $open);

        return $line(e($open
            ? __('Temsilci sırasındasınız. :number numaralı talebiniz açıldı; temsilcimiz konuşmanın tamamını görür ve burada yanıtlar, döküm e-postanıza gelir.', ['number' => $contact->number])
            : __('Mesai dışındayız. Konuşmanız :number numaralı e-posta talebine dönüştü; ertesi iş günü yanıt veririz.', ['number' => $contact->number])));
    }

    /** The end of a long transcript, from the start of a line. */
    private static function latest(string $transcript): string
    {
        if (mb_strlen($transcript) <= self::REQUEST_LIMIT) {
            return $transcript;
        }

        $end = mb_substr($transcript, 1 - self::REQUEST_LIMIT);
        $line = mb_strpos($end, "\n");

        return '…'.($line === false ? $end : mb_substr($end, $line));
    }
}
