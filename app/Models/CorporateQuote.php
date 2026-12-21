<?php

namespace App\Models;

use App\Enums\RequestStatus;
use App\Models\Concerns\HasRecordNumber;
use Database\Factories\CorporateQuoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A corporate gift quote request (KRM-2026-000012): company, quantity,
 * budget per person (kuruş), delivery date, logo print, chosen products.
 */
#[Fillable([
    'number', 'user_id', 'company', 'name', 'email', 'phone', 'phone_country', 'quantity', 'budget_per_person',
    'delivery_date', 'logo_print', 'products', 'message', 'marketing_consent', 'locale', 'status', 'answered_at',
    'ip_address',
])]
class CorporateQuote extends Model
{
    /** @use HasFactory<CorporateQuoteFactory> */
    use HasFactory, HasRecordNumber;

    public const NUMBER_PREFIX = 'KRM';

    /** Database defaults, mirrored so a new model reads them before it is refreshed. */
    protected $attributes = [
        'status' => 'received',
        'locale' => 'tr',
        'logo_print' => false,
        'marketing_consent' => false,
    ];

    protected function casts(): array
    {
        return [
            'status' => RequestStatus::class,
            'quantity' => 'integer',
            'budget_per_person' => 'integer',
            'delivery_date' => 'date',
            'logo_print' => 'boolean',
            'products' => 'array',
            'marketing_consent' => 'boolean',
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

    /**
     * The volume discount tier for the quantity (config shop.corporate_tiers).
     *
     * @return array{min: int, max: int|null, discount: int, days: int}|null
     */
    public function tier(): ?array
    {
        foreach (config('shop.corporate_tiers') as $tier) {
            if ($this->quantity >= $tier['min'] && ($tier['max'] === null || $this->quantity <= $tier['max'])) {
                return $tier;
            }
        }

        return null;
    }
}
