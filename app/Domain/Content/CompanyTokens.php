<?php

namespace App\Domain\Content;

use App\Domain\Settings\ShopSettings;

/**
 * The company details inside a page body ([[company.legal]], [[company.address]]
 * …) are written once, in Ayarlar › Şirket (config/shop.php › company), and
 * filled in when the page is shown: a legal text never carries its own copy.
 */
class CompanyTokens
{
    /** @var list<string> */
    public const TOKENS = [
        'legal', 'address', 'mersis', 'email', 'kep', 'phone', 'phone_nbsp', 'phone_e164', 'recall', 'accessibility',
        ...ShopSettings::COMPANY_TEXTS,
    ];

    public static function fill(string $html): string
    {
        if (! str_contains($html, '[[company.')) {
            return $html;
        }

        $values = [];

        foreach (self::TOKENS as $token) {
            $values["[[company.{$token}]]"] = e(self::value($token));
        }

        return strtr($html, $values);
    }

    private static function value(string $token): string
    {
        return match (true) {
            in_array($token, ShopSettings::COMPANY_TEXTS, true) => ShopSettings::companyText($token),
            $token === 'phone_nbsp' => str_replace(' ', "\u{00A0}", (string) config('shop.company.phone')),
            default => (string) config("shop.company.{$token}"),
        };
    }
}
