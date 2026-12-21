<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * T.C. kimlik numarası (docs/20-architecture/50-security.md): 11 digits,
 * the first not 0, the 10th and 11th digits are check digits. The same
 * rule runs in the browser (resources/js/modules/fields.js › nationalId).
 * An empty value is left to required / nullable.
 */
class NationalId implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::isValid((string) $value)) {
            $fail(__('Geçerli bir T.C. kimlik numarası girin.'));
        }
    }

    public static function isValid(string $value): bool
    {
        if (preg_match('/^[1-9]\d{10}$/', $value) !== 1) {
            return false;
        }

        $digits = array_map('intval', str_split($value));
        $odd = $digits[0] + $digits[2] + $digits[4] + $digits[6] + $digits[8];
        $even = $digits[1] + $digits[3] + $digits[5] + $digits[7];
        $tenth = (($odd * 7 - $even) % 10 + 10) % 10;
        $eleventh = array_sum(array_slice($digits, 0, 10)) % 10;

        return $tenth === $digits[9] && $eleventh === $digits[10];
    }
}
