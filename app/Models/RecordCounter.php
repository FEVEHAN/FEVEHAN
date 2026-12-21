<?php

namespace App\Models;

use Database\Factories\RecordCounterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** The last number given per prefix and year (year 0: no year). Used by App\Domain\Orders\RecordNumber. */
#[Fillable(['prefix', 'year', 'value'])]
class RecordCounter extends Model
{
    /** @use HasFactory<RecordCounterFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'value' => 'integer',
        ];
    }
}
