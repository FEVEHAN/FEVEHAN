<?php

namespace App\Models;

use Database\Factories\LoginCodeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Hash;

/**
 * A one-time six-digit code (sign in by e-mail, verify a change): only
 * its hash is kept; it lapses after expires_at (10 minutes) or after too
 * many wrong attempts.
 */
#[Fillable(['user_id', 'email', 'code_hash', 'purpose', 'attempts', 'ip_address', 'expires_at', 'used_at'])]
#[Hidden(['code_hash'])]
class LoginCode extends Model
{
    /** @use HasFactory<LoginCodeFactory> */
    use HasFactory;

    public const MAX_ATTEMPTS = 5;

    /** Database defaults, mirrored so a new model reads them before it is refreshed. */
    protected $attributes = [
        'purpose' => 'login',
        'attempts' => 0,
    ];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isUsable(): bool
    {
        return $this->used_at === null && $this->expires_at->isFuture() && $this->attempts < self::MAX_ATTEMPTS;
    }

    public function matches(string $code): bool
    {
        return Hash::check($code, $this->code_hash);
    }

    /** @param  Builder<LoginCode>  $query */
    public function scopeUsable(Builder $query): void
    {
        $query->whereNull('used_at')->where('expires_at', '>', now())->where('attempts', '<', self::MAX_ATTEMPTS);
    }
}
