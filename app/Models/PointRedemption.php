<?php

namespace App\Models;

use Database\Factories\PointRedemptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** How many points a spending took from which earning (the FIFO trail; a refund gives them back there). */
#[Fillable(['spend_entry_id', 'earn_entry_id', 'points', 'created_at'])]
class PointRedemption extends Model
{
    /** @use HasFactory<PointRedemptionFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'points' => 'integer',
        ];
    }

    /** @return BelongsTo<PointEntry, $this> */
    public function spendEntry(): BelongsTo
    {
        return $this->belongsTo(PointEntry::class, 'spend_entry_id');
    }

    /** @return BelongsTo<PointEntry, $this> */
    public function earnEntry(): BelongsTo
    {
        return $this->belongsTo(PointEntry::class, 'earn_entry_id');
    }
}
