<?php

namespace App\Models;

use Database\Factories\AdminDraftFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What an admin had typed in a form and not saved (admin.html › Otomatik
 * Kaydetme): one draft per admin and page (the path of the create or edit
 * page). It never touches the record: publishing, price and stock stay out
 * of it, and the form is only refilled from it on the next visit.
 *
 * @property int $user_id
 * @property string $page
 * @property array<string, mixed> $data
 */
#[Fillable(['user_id', 'page', 'data'])]
class AdminDraft extends Model
{
    /** @use HasFactory<AdminDraftFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
