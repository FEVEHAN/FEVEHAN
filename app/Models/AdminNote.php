<?php

namespace App\Models;

use Database\Factories\AdminNoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * An internal note of the panel team on a record (order, customer, return,
 * inbox message). Never shown to the customer; the author and the time are
 * the audit trail (docs/40-blueprints/orders.md › Notlar).
 */
#[Fillable(['notable_type', 'notable_id', 'user_id', 'body'])]
class AdminNote extends Model
{
    /** @use HasFactory<AdminNoteFactory> */
    use HasFactory;

    /** @return MorphTo<Model, $this> */
    public function notable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
