<?php

namespace App\Models;

use App\Enums\FormType;
use App\Enums\RequestStatus;
use Database\Factories\FormSubmissionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * The smaller forms in one table (wholesale, events, space scenting,
 * early access, careers, build-a-set, press): the common contact columns
 * and the rest of the form as data, keyed by the form's field names.
 */
#[Fillable([
    'type', 'user_id', 'name', 'email', 'phone', 'company', 'data', 'attachments', 'locale', 'status', 'answered_at',
    'ip_address',
])]
class FormSubmission extends Model
{
    /** @use HasFactory<FormSubmissionFactory> */
    use HasFactory;

    /** Database defaults, mirrored so a new model reads them before it is refreshed. */
    protected $attributes = [
        'status' => 'received',
        'locale' => 'tr',
    ];

    protected function casts(): array
    {
        return [
            'type' => FormType::class,
            'status' => RequestStatus::class,
            'data' => 'array',
            'attachments' => 'array',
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

    /** @param  Builder<FormSubmission>  $query */
    public function scopeOfType(Builder $query, FormType $type): void
    {
        $query->where('type', $type);
    }
}
