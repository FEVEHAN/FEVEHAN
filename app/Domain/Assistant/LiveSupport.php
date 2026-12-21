<?php

namespace App\Domain\Assistant;

use App\Domain\Assistant\Events\AgentTyping;
use App\Domain\Assistant\Events\ConversationUpdated;
use App\Domain\Assistant\Events\TranscriptRequested;
use App\Domain\Content\SupportHours;
use App\Enums\ConversationState;
use App\Enums\RequestStatus;
use App\Models\AssistantConversation;
use App\Models\User;
use App\Support\Format;
use App\Support\Localization\Locales;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Live support on a conversation handed over by the assistant
 * (docs/30-operations/70-live-support.md): the queue, an agent joining,
 * writing and closing. Both sides write to one thread, so every change
 * runs on the locked row (change()). The customer's page learns of it
 * through ConversationUpdated (Reverb) or by asking every few seconds.
 */
final class LiveSupport
{
    /** Minutes without a message after which a conversation is closed (support:close-idle). */
    public const IDLE_MINUTES = 30;

    /** Seconds “… yazıyor” stays after the last key. */
    private const TYPING_SECONDS = 6;

    /** People waiting before this conversation. */
    public function ahead(AssistantConversation $conversation): int
    {
        if ($conversation->state !== ConversationState::Queued || $conversation->queued_at === null) {
            return 0;
        }

        return AssistantConversation::query()
            ->where('state', ConversationState::Queued)
            ->where(fn ($query) => $query
                ->where('queued_at', '<', $conversation->queued_at)
                ->orWhere(fn ($same) => $same->where('queued_at', $conversation->queued_at)->where('id', '<', $conversation->id)))
            ->count();
    }

    /** The agent joins; false when a colleague already has it. */
    public function take(AssistantConversation $conversation, User $agent): bool
    {
        return $this->change($conversation, function (AssistantConversation $conversation) use ($agent): bool {
            if ($conversation->state !== ConversationState::Queued) {
                return $conversation->state === ConversationState::Agent && $conversation->agent_id === $agent->id;
            }

            $this->join($conversation, $agent);

            return true;
        });
    }

    /** The agent takes the conversation over from a colleague who cannot go on; false when it is over. */
    public function takeOver(AssistantConversation $conversation, User $agent): bool
    {
        return $this->change($conversation, function (AssistantConversation $conversation) use ($agent): bool {
            if (! $conversation->state->isLive()) {
                return false;
            }

            if ($conversation->agent_id !== $agent->id || $conversation->state === ConversationState::Queued) {
                Cache::forget(self::typingKey($conversation));
                $this->join($conversation, $agent);
            }

            return true;
        });
    }

    private function join(AssistantConversation $conversation, User $agent): void
    {
        $conversation->state = ConversationState::Agent;
        $conversation->agent_id = $agent->id;
        $conversation->addMessages([self::system($conversation, fn (): string => __(':name konuşmaya katıldı.', ['name' => self::name($agent)]))]);
        $conversation->contactRequest?->update(['status' => RequestStatus::InProgress]);
    }

    /** Whether an agent has written since the customer joined the queue. */
    private static function answered(AssistantConversation $conversation): bool
    {
        return collect($conversation->messages)->contains(fn (array $message): bool => ($message['who'] ?? '') === 'agent'
            && ($conversation->queued_at === null || now()->parse($message['at'] ?? 'now')->gte($conversation->queued_at)));
    }

    /** The agent's message; the conversation is taken first when it waits. False when it is closed or someone else's. */
    public function reply(AssistantConversation $conversation, User $agent, string $text): bool
    {
        $text = mb_substr(trim($text), 0, 2000);

        if ($text === '' || ! $conversation->fresh()?->state->isLive() || ! $this->take($conversation, $agent)) {
            return false;
        }

        Cache::forget(self::typingKey($conversation));

        return $this->change($conversation, function (AssistantConversation $conversation) use ($agent, $text): bool {
            $conversation->addMessages([['who' => 'agent', 'at' => now()->toIso8601String(), 'author' => self::name($agent), 'text' => $text]]);

            return true;
        });
    }

    /**
     * The conversation is over. Once an agent has written, the transcript
     * goes to the customer and the request is answered; otherwise the
     * request stays open, to be answered by e-mail.
     */
    public function close(AssistantConversation $conversation): bool
    {
        $answered = false;

        $closed = $this->change($conversation, function (AssistantConversation $conversation) use (&$answered): bool {
            if (! $conversation->state->isLive()) {
                return false;
            }

            $answered = $conversation->state === ConversationState::Agent && self::answered($conversation);
            $number = (string) $conversation->contactRequest?->number;
            $conversation->state = ConversationState::Closed;
            $conversation->addMessages([self::system($conversation, fn (): string => match (true) {
                $answered => __('Görüşme bitti; dökümü e-postanıza gönderdik. Yeni bir sorunuz olursa buraya yazın, asistan yanıtlar.'),
                SupportHours::live()->isOpen() => __('Görüşme bitti. Konuşmanız :number numaralı talebinizde; 1 iş günü içinde e-postayla yanıt veririz.', ['number' => $number]),
                default => __('Mesai bitti. Konuşmanız :number numaralı talebinizde; ertesi iş günü e-postayla yanıt veririz.', ['number' => $number]),
            })]);

            $conversation->contactRequest?->update($answered
                ? ['status' => RequestStatus::Answered, 'answered_at' => now()]
                : ['status' => RequestStatus::Received]);

            return true;
        });

        if ($closed && $answered && filled($conversation->user?->email)) {
            TranscriptRequested::dispatch($conversation, (string) $conversation->user->email);
        }

        return $closed;
    }

    /** Conversations nobody wrote to for a while, and the queue left when the team goes home. */
    public function closeIdle(): int
    {
        $closed = 0;

        AssistantConversation::query()
            ->where(fn ($query) => $query
                ->where(fn ($agent) => $agent->where('state', ConversationState::Agent)->where('updated_at', '<', now()->subMinutes(self::IDLE_MINUTES)))
                ->when(! SupportHours::live()->isOpen(), fn ($query) => $query->orWhere('state', ConversationState::Queued)))
            ->get()
            ->each(function (AssistantConversation $conversation) use (&$closed): void {
                $closed += (int) $this->close($conversation);
            });

        return $closed;
    }

    public function typing(AssistantConversation $conversation, User $agent): void
    {
        if ($conversation->state !== ConversationState::Agent || ! Cache::add(self::typingKey($conversation), self::name($agent), self::TYPING_SECONDS)) {
            return;
        }

        AgentTyping::dispatch($conversation, (string) self::typingLabel($conversation));
    }

    /** “Selin yazıyor”, or null. */
    public static function typingLabel(AssistantConversation $conversation): ?string
    {
        $name = Cache::get(self::typingKey($conversation));

        return is_string($name)
            ? Locales::in($conversation->locale, fn (): string => __(':name yazıyor', ['name' => Str::before($name, ' ')]))
            : null;
    }

    /** The name a customer sees: first name and the surname's initial. */
    public static function name(User $agent): string
    {
        return Format::shortName((string) $agent->first_name, $agent->last_name);
    }

    /** How the page connects to Reverb; null when broadcasting is off (the page asks on its own). @return array{key: string, host: string, port: int, tls: bool}|null */
    public static function socket(): ?array
    {
        $options = (array) config('broadcasting.connections.reverb');

        if (config('broadcasting.default') !== 'reverb' || blank($options['key'] ?? null)) {
            return null;
        }

        return [
            'key' => (string) $options['key'],
            'host' => (string) config('reverb.public_host'),
            'port' => (int) config('reverb.public_port'),
            'tls' => config('reverb.public_scheme') === 'https',
        ];
    }

    /**
     * The change on the locked row, then the news to the customer's page.
     *
     * @param  Closure(AssistantConversation): bool  $change
     */
    private function change(AssistantConversation $conversation, Closure $change): bool
    {
        $done = DB::transaction(function () use ($conversation, $change): bool {
            $locked = AssistantConversation::query()->lockForUpdate()->findOrFail($conversation->id);
            $result = $change($locked);

            if ($locked->isDirty()) {
                $locked->save();
            }

            return $result;
        });

        $conversation->refresh();

        if ($done) {
            ConversationUpdated::dispatch($conversation);
        }

        return $done;
    }

    /**
     * A system line in the conversation's language.
     *
     * @param  Closure(): string  $text
     * @return array{who: string, at: string, html: string}
     */
    private static function system(AssistantConversation $conversation, Closure $text): array
    {
        return ['who' => 'system', 'at' => now()->toIso8601String(), 'html' => e(Locales::in($conversation->locale, $text))];
    }

    private static function typingKey(AssistantConversation $conversation): string
    {
        return 'assistant.typing.'.$conversation->id;
    }
}
