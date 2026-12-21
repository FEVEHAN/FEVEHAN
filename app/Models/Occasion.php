<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\OccasionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A gift occasion of the year (data.py › OCCASIONS: Sevgililer Günü,
 * Anneler Günü …) with its next date; members switch reminders on per
 * occasion (default_on: on unless switched off).
 */
#[Fillable(['key', 'name', 'description', 'next_date', 'icon', 'default_on', 'sort'])]
class Occasion extends Model
{
    /** @use HasFactory<OccasionFactory> */
    use HasFactory, HasTranslations;

    /** @var array<int, string> */
    protected array $translatable = ['name', 'description'];

    protected function casts(): array
    {
        return [
            'next_date' => 'date',
            'default_on' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /** @return HasMany<Reminder, $this> */
    public function reminders(): HasMany
    {
        return $this->hasMany(Reminder::class);
    }

    /**
     * The date of this day in a year: fixed days keep their month and day,
     * Mother's Day is the second Sunday of May, Father's Day the third
     * Sunday of June, the Bayrams come from config/occasions.php (null when
     * that year is not listed).
     */
    public function dateIn(int $year): ?CarbonImmutable
    {
        $current = $this->next_date;

        return match ($this->key) {
            'mothers_day' => CarbonImmutable::create($year, 5, 1)->nthOfMonth(2, CarbonInterface::SUNDAY) ?: null,
            'fathers_day' => CarbonImmutable::create($year, 6, 1)->nthOfMonth(3, CarbonInterface::SUNDAY) ?: null,
            'ramadan_bayram', 'kurban_bayram' => ($listed = config("occasions.diyanet.{$this->key}.{$year}")) !== null ? CarbonImmutable::parse($listed) : null,
            default => $current === null ? null : CarbonImmutable::create($year, $current->month, $current->day),
        };
    }

    /**
     * Moves next_date to the first date that is not before the day: this
     * year's if still to come, else next year's. A moving day whose year is
     * not known yet stays as it is. Returns whether the date changed.
     */
    public function advance(?CarbonInterface $today = null): bool
    {
        $today = CarbonImmutable::instance($today ?? now())->startOfDay();

        if ($this->next_date === null || $this->next_date->greaterThanOrEqualTo($today)) {
            return false;
        }

        foreach ([$today->year, $today->year + 1] as $year) {
            $date = $this->dateIn($year);

            if ($date !== null && $date->greaterThanOrEqualTo($today)) {
                $this->forceFill(['next_date' => $date->toDateString()])->save();

                return true;
            }
        }

        return false;
    }

    /** The date is in the past and the next one is not known yet (a Bayram missing from the Diyanet list). */
    public function needsDate(?CarbonInterface $today = null): bool
    {
        return $this->next_date === null || $this->next_date->lt(CarbonImmutable::instance($today ?? now())->startOfDay());
    }
}
