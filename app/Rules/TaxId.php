<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Vergi numarası (docs/20-architecture/50-security.md): a 10-digit VKN
 * with its check digit, or a sole proprietor's 11-digit T.C. kimlik
 * numarası. Same rule as resources/js/modules/fields.js › taxId.
 */
class TaxId implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::isValid((string) $value)) {
            $fail(__('Geçerli bir vergi numarası girin.'));
        }
    }

    public static function isValid(string $value): bool
    {
        if (preg_match('/^\d{11}$/', $value) === 1) {
            return NationalId::isValid($value);
        }

        if (preg_match('/^\d{10}$/', $value) !== 1) {
            return false;
        }

        $sum = 0;

        for ($i = 0; $i < 9; $i++) {
            $step = ((int) $value[$i] + 9 - $i) % 10;
            $part = ($step * (2 ** (9 - $i))) % 9;
            $sum += ($step !== 0 && $part === 0) ? 9 : $part;
        }

        return (10 - ($sum % 10)) % 10 === (int) $value[9];
    }
}
