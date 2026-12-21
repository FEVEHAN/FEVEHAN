<?php

namespace App\Models;

use App\Enums\RequestStatus;
use App\Models\Concerns\HasRecordNumber;
use Database\Factories\KvkkRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A data subject application under KVKK art. 11 (KVKK-2026-000027):
 * answered within 30 days (due_at). The national id is stored encrypted.
 */
#[Fillable([
    'number', 'user_id', 'name', 'national_id', 'email', 'phone', 'address', 'relation', 'requests', 'details',
    'attachments', 'reply_by', 'declaration', 'locale', 'status', 'due_at', 'answered_at', 'ip_address',
])]
#[Hidden(['national_id'])]
class KvkkRequest extends Model
{
    /** @use HasFactory<KvkkRequestFactory> */
    use HasFactory, HasRecordNumber;

    public const NUMBER_PREFIX = 'KVKK';

    /** Days the law gives to answer. */
    public const ANSWER_DAYS = 30;

    /** Database defaults, mirrored so a new model reads them before it is refreshed. */
    protected $attributes = [
        'status' => 'received',
        'locale' => 'tr',
        'reply_by' => 'email',
        'declaration' => false,
    ];

    protected static function booted(): void
    {
        static::creating(function (KvkkRequest $request): void {
            $request->due_at ??= now()->addDays(self::ANSWER_DAYS);
        });
    }

    protected function casts(): array
    {
        return [
            'status' => RequestStatus::class,
            'national_id' => 'encrypted',
            'requests' => 'array',
            'attachments' => 'array',
            'declaration' => 'boolean',
            'due_at' => 'date',
            'answered_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The panel team's internal notes, newest first. @return MorphMany<AdminNote, $this> */
    public function adminNotes(): MorphMany
    {
        return $this->morphMany(AdminNote::class, 'notable')->latest()->latest('id');
    }
}
