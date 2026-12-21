<?php

namespace App\Models;

use App\Enums\RequestStatus;
use App\Models\Concerns\HasRecordNumber;
use Database\Factories\ContactRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A contact form message (TLP-2026-000184). topic is the form's value
 * (order, return, payment, product, wholesale, other …).
 */
#[Fillable([
    'number', 'user_id', 'name', 'email', 'phone', 'topic', 'order_number', 'message', 'locale', 'status',
    'answered_at', 'ip_address',
])]
class ContactRequest extends Model
{
    /** @use HasFactory<ContactRequestFactory> */
    use HasFactory, HasRecordNumber;

    public const NUMBER_PREFIX = 'TLP';

    /** Database defaults, mirrored so a new model reads them before it is refreshed. */
    protected $attributes = [
        'status' => 'received',
        'locale' => 'tr',
    ];

    protected function casts(): array
    {
        return [
            'status' => RequestStatus::class,
            'answered_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The assistant's conversation the request came from. @return HasOne<AssistantConversation, $this> */
    public function conversation(): HasOne
    {
        return $this->hasOne(AssistantConversation::class)->latestOfMany();
    }

    /** The panel team's internal notes, newest first. @return MorphMany<AdminNote, $this> */
    public function adminNotes(): MorphMany
    {
        return $this->morphMany(AdminNote::class, 'notable')->latest()->latest('id');
    }
}
