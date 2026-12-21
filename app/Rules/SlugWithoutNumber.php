<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * No address carries a machine's number (/misk-ve-sedir-54268067/). Checked
 * by the models themselves (HasRootSlug, HasSectionSlug), so the panel, an
 * import and code are all refused. A size, a percentage or a year is a
 * word of the name and stays: mum-450-g, kis-kokularinda-15, yilbasi-2027.
 */
class SlugWithoutNumber implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && self::hasNumber($value)) {
            $fail(self::message($value));
        }
    }

    /** Four digits or more in a row that are not a year (1900–2099). */
    public static function hasNumber(string $slug): bool
    {
        preg_match_all('/\d{4,}/', $slug, $numbers);

        return array_filter($numbers[0], fn (string $number): bool => preg_match('/^(?:19|20)\d{2}$/', $number) !== 1) !== [];
    }

    public static function message(string $slug): string
    {
        return __('Adreste uzun sayı olamaz: :slug. Sayıyı silin ya da ayırt edici bir kelime yazın.', ['slug' => $slug]);
    }
}
