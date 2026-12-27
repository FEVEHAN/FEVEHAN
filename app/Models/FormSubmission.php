<?php

namespace App\Models;

use App\Enums\FormType;
use App\Enums\RequestStatus;
use Database\Factories\FormSubmissionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Storage;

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

    use Prunable;

    /** Days a job application and its CV are kept (the candidate notice and the careers page say one year). */
    public const KEEP_APPLICATION_DAYS = 365;

    /**
     * Job applications older than a year (model:prune, daily).
     *
     * @return Builder<FormSubmission>
     */
    public function prunable(): Builder
    {
        return static::query()->where('type', FormType::Careers)->where('created_at', '<', now()->subDays(self::KEEP_APPLICATION_DAYS));
    }

    /** The CV goes with the record. */
    protected function pruning(): void
    {
        foreach ((array) $this->attachments as $path) {
            Storage::disk('local')->delete((string) $path);
        }
    }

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
