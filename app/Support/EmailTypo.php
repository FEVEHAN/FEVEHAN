<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * "Bunu mu demek istediniz: ad@gmail.com" under an e-mail field whose domain is a
 * common misspelling (design system › Laravel › data-fill / data-value). Only a
 * suggestion: the customer picks it with one tap, nothing is changed silently.
 */
final class EmailTypo
{
    /** @var array<string, string> */
    private const DOMAINS = [
        'gmial.com' => 'gmail.com',
        'gmai.com' => 'gmail.com',
        'gmail.con' => 'gmail.com',
        'gmail.co' => 'gmail.com',
        'gamil.com' => 'gmail.com',
        'gnail.com' => 'gmail.com',
        'hotmial.com' => 'hotmail.com',
        'hotmai.com' => 'hotmail.com',
        'hotmail.con' => 'hotmail.com',
        'outlok.com' => 'outlook.com',
        'outlook.con' => 'outlook.com',
        'yahooo.com' => 'yahoo.com',
        'yaho.com' => 'yahoo.com',
        'yahoo.con' => 'yahoo.com',
        'icloud.con' => 'icloud.com',
        'iclod.com' => 'icloud.com',
    ];

    public static function correction(?string $email): ?string
    {
        if (blank($email) || substr_count($email, '@') !== 1) {
            return null;
        }

        [$local, $domain] = explode('@', trim($email));
        $fixed = self::DOMAINS[strtolower($domain)] ?? null;

        return $local !== '' && $fixed ? $local.'@'.$fixed : null;
    }

    /** The field's suggestion line: a button that writes the corrected address into the field. */
    public static function suggestion(?string $email, string $fieldId): ?HtmlString
    {
        $fixed = self::correction($email);

        if ($fixed === null) {
            return null;
        }

        return new HtmlString(
            e(__('Bunu mu demek istediniz:')).' <button class="button button--tertiary button--sm js-only" type="button" data-fill="'
            .e($fieldId).'" data-value="'.e($fixed).'">'.e($fixed).'</button>'
        );
    }
}
