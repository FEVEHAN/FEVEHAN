<?php

namespace App\Models;

use Database\Factories\UserDeviceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A device the customer signed in from (App\Domain\Auth\DeviceRecognizer):
 * a long-lived cookie holds a random token, only its hash is kept here.
 * name is what the security page says ("Mac · Safari").
 */
#[Fillable(['user_id', 'token_hash', 'name', 'ip_address', 'location', 'last_login_at'])]
#[Hidden(['token_hash'])]
class UserDevice extends Model
{
    /** @use HasFactory<UserDeviceFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'last_login_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
