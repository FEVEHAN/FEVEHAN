<?php

namespace App\Models;

use App\Enums\NotificationStatus;
use Database\Factories\NotificationLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Every customer message sent (e-mail, SMS): event_key is unique, so the
 * same event never goes twice ("order-shipped:ORD-2026-000318").
 */
#[Fillable(['user_id', 'email', 'template', 'channel', 'status', 'event_key', 'meta', 'sent_at', 'newsletter_id'])]
#[Table(name: 'notification_log')]
class NotificationLog extends Model
{
    /** @use HasFactory<NotificationLogFactory> */
    use HasFactory;

    /** Database defaults, mirrored so a new model reads them before it is refreshed. */
    protected $attributes = [
        'channel' => 'mail',
        'status' => 'queued',
    ];

    protected function casts(): array
    {
        return [
            'status' => NotificationStatus::class,
            'meta' => 'array',
            'sent_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Newsletter, $this> */
    public function newsletter(): BelongsTo
    {
        return $this->belongsTo(Newsletter::class);
    }

    public static function alreadySent(string $eventKey): bool
    {
        return static::query()->where('event_key', $eventKey)->exists();
    }
}
