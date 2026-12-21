<?php

namespace App\Domain\Assistant;

/**
 * Numbers nobody should write to us: a card number and a T.C. kimlik
 * numarası are masked before the message is stored, so neither the
 * conversation, the agent nor an e-mail ever holds them. Only numbers
 * whose check digits are right are masked; a phone number, an order number
 * or a tracking number stays as it was written.
 */
final class Sensitive
{
    public static function mask(string $text): string
    {
        return (string) preg_replace_callback('/(?<!\d)\d(?:[ -]?\d){10,18}(?!\d)/', function (array $match): string {
            $digits = (string) preg_replace('/\D/', '', $match[0]);

            return match (true) {
                self::isCard($digits) => '•••• '.substr($digits, -4),
                self::isIdentity($digits) => '•••••••••••',
                default => $match[0],
            };
        }, $text);
    }

    /** The Luhn check of a card number (13 to 19 digits). */
    private static function isCard(string $digits): bool
    {
        if (strlen($digits) < 13 || trim($digits, '0') === '') {
            return false;
        }

        $sum = 0;

        foreach (str_split(strrev($digits)) as $place => $digit) {
            $value = (int) $digit * ($place % 2 === 1 ? 2 : 1);
            $sum += $value > 9 ? $value - 9 : $value;
        }

        return $sum % 10 === 0;
    }

    /** The two check digits of a T.C. kimlik numarası (11 digits, never starting with 0). */
    private static function isIdentity(string $digits): bool
    {
        if (strlen($digits) !== 11 || $digits[0] === '0') {
            return false;
        }

        $d = array_map(intval(...), str_split($digits));
        $tenth = (($d[0] + $d[2] + $d[4] + $d[6] + $d[8]) * 7 - ($d[1] + $d[3] + $d[5] + $d[7])) % 10;

        return ($tenth + 10) % 10 === $d[9] && array_sum(array_slice($d, 0, 10)) % 10 === $d[10];
    }
}
