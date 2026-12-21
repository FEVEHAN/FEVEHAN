<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\ReminderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member's reminder (pages_member): kind "personal" (Annemin Doğum
 * Günü, yearly, a week before), "occasion" (an Occasion switched on) or
 * "refill" (a product about to run out). remind_on is the day itself.
 */
#[Fillable([
    'user_id', 'occasion_id', 'product_id', 'kind', 'title', 'recipient', 'remind_on', 'repeats_yearly', 'days_before',
    'is_active', 'last_sent_at',
])]
class Reminder extends Model
{
    /** @use HasFactory<ReminderFactory> */
    use HasFactory;

    public const KINDS = ['personal', 'occasion', 'refill'];

    /** Database defaults, mirrored so a new model reads them before it is refreshed. */
    protected $attributes = [
        'kind' => 'personal',
        'repeats_yearly' => false,
        'days_before' => 7,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'remind_on' => 'date',
            'repeats_yearly' => 'boolean',
            'days_before' => 'integer',
            'is_active' => 'boolean',
            'last_sent_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Occasion, $this> */
    public function occasion(): BelongsTo
    {
        return $this->belongsTo(Occasion::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @param  Builder<Reminder>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** The day the e-mail goes out: days_before ahead of the next remind_on. */
    public function sendDate(): CarbonInterface
    {
        return $this->nextDate()->copy()->subDays($this->days_before);
    }

    /** remind_on, moved to this or next year when it repeats yearly. */
    public function nextDate(): CarbonInterface
    {
        $date = $this->remind_on->copy();

        if ($this->repeats_yearly) {
            while ($date->copy()->endOfDay()->isPast()) {
                $date->addYearNoOverflow();
            }
        }

        return $date;
    }

    public function isDueOn(CarbonInterface $day): bool
    {
        return $this->is_active && $this->sendDate()->isSameDay($day);
    }
}
