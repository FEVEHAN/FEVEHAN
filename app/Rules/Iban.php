<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A Turkish IBAN (TR + 24 digits) with its check digits (ISO 13616, mod
 * 97): where a return's money goes when the order was paid by transfer or
 * at the door. Spaces are allowed as typed; normalize() gives the stored
 * form.
 */
class Iban implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isValid($value)) {
            $fail(__('IBAN’ı kontrol edin. Örnek: TR33 0006 1005 1978 6457 8413 26'));
        }
    }

    /** "tr33 0006 …" → "TR330006…". */
    public static function normalize(string $value): string
    {
        return mb_strtoupper((string) preg_replace('/\s+/u', '', $value));
    }

    public static function isValid(string $value): bool
    {
        $iban = self::normalize($value);

        if (preg_match('/^TR\d{24}$/', $iban) !== 1) {
            return false;
        }

        /* The country and check digits move to the end, letters become numbers (T = 29, R = 27); the remainder is taken digit by digit. */
        $digits = substr($iban, 4).'2927'.substr($iban, 2, 2);
        $remainder = 0;

        foreach (str_split($digits) as $digit) {
            $remainder = ($remainder * 10 + (int) $digit) % 97;
        }

        return $remainder === 1;
    }
}
