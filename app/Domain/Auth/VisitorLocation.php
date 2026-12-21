<?php

namespace App\Domain\Auth;

use Illuminate\Http\Request;
use Locale;

/**
 * Where a sign-in came from, roughly (“Konum IP adresinden yaklaşık
 * bulunur”): the city and the country the edge network adds to the
 * request (Cloudflare's visitor location headers, CloudFront's viewer
 * headers). Stored as "TR|Istanbul"; null when the edge says nothing.
 * Shown as "Istanbul, Türkiye" (sessions) or, at home, the city alone
 * (sign-in history), the country named in the page's language.
 */
final class VisitorLocation
{
    /** The shop's own country: the history names only the city there. */
    public const HOME = 'TR';

    public static function fromRequest(Request $request): ?string
    {
        $country = strtoupper(trim((string) ($request->header('CF-IPCountry') ?? $request->header('CloudFront-Viewer-Country') ?? '')));
        $city = trim(rawurldecode((string) ($request->header('CF-IPCity') ?? $request->header('CloudFront-Viewer-City') ?? '')));

        $country = preg_match('/^[A-Z]{2}$/', $country) === 1 && ! in_array($country, ['XX', 'T1'], true) ? $country : '';
        $city = mb_substr(preg_replace('/[^\p{L}\p{M}\s.\'-]/u', '', $city) ?? '', 0, 80);

        if ($country === '' && $city === '') {
            return null;
        }

        return $country.'|'.$city;
    }

    /**
     * "Istanbul, Türkiye"; short: the city alone at home ("Istanbul"),
     * "Amsterdam, Hollanda" abroad. Null when unknown.
     */
    public static function label(?string $stored, bool $short = false): ?string
    {
        if (blank($stored) || ! str_contains($stored, '|')) {
            return null;
        }

        [$country, $city] = explode('|', $stored, 2);
        $countryName = $country !== '' ? self::countryName($country) : null;

        if ($short && $country === self::HOME && $city !== '') {
            return $city;
        }

        $label = implode(', ', array_filter([$city, $countryName]));

        return $label === '' ? null : $label;
    }

    private static function countryName(string $code): string
    {
        if (! class_exists(Locale::class)) {
            return $code;
        }

        $name = Locale::getDisplayRegion('-'.$code, app()->getLocale());

        return $name !== '' && $name !== $code ? $name : $code;
    }
}
