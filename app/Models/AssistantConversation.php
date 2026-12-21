<?php

namespace App\Models;

use App\Enums\ConversationState;
use Database\Factories\AssistantConversationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A conversation with the shopping assistant (/asistan/). messages is the
 * thread, oldest first: who (customer, ai, agent, system), at (ISO time), text
 * (what the customer wrote, or the assistant's plain answer), html (the
 * assistant's answer with links, written by App\Domain\Assistant and
 * sanitised again when shown), products (ids shown as cards) and note
 * (the answer's source); an agent's message also has author. state says who
 * answers now (App\Domain\Assistant\LiveSupport). Kept 30 days after the last message.
 */
#[Fillable(['token', 'user_id', 'contact_request_id', 'agent_id', 'locale', 'state', 'queued_at', 'messages'])]
class AssistantConversation extends Model
{
    /** @use HasFactory<AssistantConversationFactory> */
    use HasFactory;

    use MassPrunable;

    /** Days a conversation is kept after its last message (the page says so). */
    public const KEEP_DAYS = 30;

    /** Database defaults, mirrored so a new model reads them before it is refreshed. */
    protected $attributes = [
        'state' => 'ai',
    ];

    protected function casts(): array
    {
        return [
            'state' => ConversationState::class,
            'queued_at' => 'datetime',
            'messages' => 'array',
        ];
    }

    /** The panel's address names the conversation by its token. */
    public function getRouteKeyName(): string
    {
        return 'token';
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<ContactRequest, $this> */
    public function contactRequest(): BelongsTo
    {
        return $this->belongsTo(ContactRequest::class);
    }

    /** The agent who has (or had) the conversation. @return BelongsTo<User, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    /** The private broadcast channel (routes/channels.php). */
    public function channel(): string
    {
        return 'assistant.'.$this->token;
    }

    /** The last thing said is a system line: the conversation just went to the team, or a person closed it. */
    public function wasHandedOver(): bool
    {
        $messages = $this->messages;

        return (end($messages)['who'] ?? null) === 'system';
    }

    /** @param  list<array<string, mixed>>  $messages */
    public function addMessages(array $messages): void
    {
        $this->messages = [...$this->messages, ...$messages];
    }

    /** @return Builder<AssistantConversation> */
    public function prunable(): Builder
    {
        return static::query()->where('updated_at', '<', now()->subDays(self::KEEP_DAYS));
    }

    /** @param  Builder<AssistantConversation>  $query */
    public function scopeRecent(Builder $query): void
    {
        $query->where('updated_at', '>=', now()->subDays(self::KEEP_DAYS));
    }
}
