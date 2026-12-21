<?php

namespace App\Models;

use Database\Factories\PlaceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A neighbourhood (mahalle) or village (köy) with its postal code. */
#[Fillable(['id', 'district_id', 'name', 'postal_code'])]
#[Table(incrementing: false, timestamps: false)]
class Place extends Model
{
    /** @use HasFactory<PlaceFactory> */
    use HasFactory;

    /** @return BelongsTo<District, $this> */
    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    /** "Caferağa Mah." for a neighbourhood; a village keeps its name ("Akçam Köyü"). */
    public function label(): string
    {
        return str_ends_with($this->name, ' Köyü') ? $this->name : $this->name.' Mah.';
    }
}
