<?php

namespace App\Models;

use Database\Factories\LoginActivityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A sign-in or a refused attempt (Hesabım › Güvenlik › Son Girişler),
 * kept RETENTION_DAYS. method: password, code, register, reset,
 * activation, verification. location is approximate (from the edge's
 * visitor location headers), null when unknown.
 */
#[Fillable(['user_id', 'session_id', 'method', 'succeeded', 'device', 'ip_address', 'location', 'created_at'])]
class LoginActivity extends Model
{
    /** @use HasFactory<LoginActivityFactory> */
    use HasFactory;

    public const RETENTION_DAYS = 90;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'succeeded' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @param  Builder<LoginActivity>  $query */
    public function scopeRecent(Builder $query): void
    {
        $query->where('created_at', '>=', now()->subDays(self::RETENTION_DAYS))->latest('created_at')->latest('id');
    }
}
