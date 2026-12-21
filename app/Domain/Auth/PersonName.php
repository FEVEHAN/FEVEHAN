<?php

namespace App\Domain\Auth;

/**
 * Ad Soyad is one field (pages_account.register, profile): people write
 * their name as they use it. Invoices and the courier need it split: the
 * last word is the surname, the rest the first name (component API ›
 * Auth). The form asks for at least two words (RULE).
 */
final class PersonName
{
    /** At least two words. */
    public const RULE = 'regex:/\S+\s+\S+/u';

    /** @return array{first_name: string, last_name: string} */
    public static function split(string $name): array
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));
        $space = mb_strrpos($name, ' ');

        if ($space === false) {
            return ['first_name' => $name, 'last_name' => ''];
        }

        return ['first_name' => mb_substr($name, 0, $space), 'last_name' => mb_substr($name, $space + 1)];
    }
}
