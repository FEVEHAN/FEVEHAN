<?php

namespace App\Models\Concerns;

use App\Domain\Orders\RecordNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Records with a number (ORD-2026-000318, IAD-…, ABN-…): the number is
 * given on create (App\Domain\Orders\RecordNumber) unless set, it is the
 * route key, lower case in the address (/hesabim/siparisler/ord-2026-000318/)
 * and found in any case.
 *
 * The model declares its prefix: public const NUMBER_PREFIX = 'ORD';
 *
 * @mixin Model
 */
trait HasRecordNumber
{
    public static function bootHasRecordNumber(): void
    {
        static::creating(function (Model $model): void {
            if (blank($model->getAttribute('number'))) {
                $model->setAttribute('number', RecordNumber::next(static::NUMBER_PREFIX));
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    public function getRouteKey(): mixed
    {
        return strtolower((string) $this->getAttribute('number'));
    }

    public function resolveRouteBinding($value, $field = null): ?Model
    {
        if ($field !== null && $field !== 'number') {
            return parent::resolveRouteBinding($value, $field);
        }

        return static::query()->where('number', strtoupper((string) $value))->first();
    }

    /** @param  Builder<static>  $query */
    public function scopeWhereNumber(Builder $query, string $number): void
    {
        $query->where('number', strtoupper(trim($number)));
    }
}
