<?php

namespace App\Models;

use Database\Factories\CityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A province; the id is its plate code (İstanbul = 34). */
#[Fillable(['id', 'name'])]
#[Table(incrementing: false, timestamps: false)]
class City extends Model
{
    /** @use HasFactory<CityFactory> */
    use HasFactory;

    /** @return HasMany<District, $this> */
    public function districts(): HasMany
    {
        return $this->hasMany(District::class);
    }
}
