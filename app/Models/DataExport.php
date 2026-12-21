<?php

namespace App\Models;

use Database\Factories\DataExportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A KVKK data copy (App\Jobs\BuildDataExport): a zip of JSON and CSV on
 * the private disk. token names it in the signed download link
 * (/hesabim/veri-kopyasi/?t=…), which works for DOWNLOAD_DAYS and only
 * for its owner, signed in.
 */
#[Fillable(['user_id', 'token', 'path', 'size', 'ready_at', 'expires_at', 'downloaded_at'])]
#[Hidden(['token', 'path'])]
class DataExport extends Model
{
    /** @use HasFactory<DataExportFactory> */
    use HasFactory;

    public const DOWNLOAD_DAYS = 7;

    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'ready_at' => 'datetime',
            'expires_at' => 'datetime',
            'downloaded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isReady(): bool
    {
        return $this->ready_at !== null && $this->path !== null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
