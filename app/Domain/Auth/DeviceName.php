<?php

namespace App\Domain\Auth;

/**
 * The name a device goes by on the security page and in the new-device
 * e-mail: the system and the browser, as the customer knows them
 * ("Mac · Safari", "iPhone · Chrome", "Windows · Edge"). Read from the
 * user agent; null when neither is recognised. Brand names are not
 * translated.
 */
final class DeviceName
{
    /** @var array<int, array{0: string, 1: string}> system patterns, the more specific first */
    private const SYSTEMS = [
        ['/iPhone/i', 'iPhone'],
        ['/iPad/i', 'iPad'],
        ['/Android/i', 'Android'],
        ['/CrOS/i', 'ChromeOS'],
        ['/Macintosh|Mac OS X/i', 'Mac'],
        ['/Windows/i', 'Windows'],
        ['/Linux|X11/i', 'Linux'],
    ];

    /** @var array<int, array{0: string, 1: string}> browser patterns, the more specific first */
    private const BROWSERS = [
        ['/Edg(e|A|iOS)?\//i', 'Edge'],
        ['/OPR\/|Opera/i', 'Opera'],
        ['/SamsungBrowser\//i', 'Samsung Internet'],
        ['/YaBrowser\//i', 'Yandex'],
        ['/Firefox\/|FxiOS\//i', 'Firefox'],
        ['/Chrome\/|CriOS\//i', 'Chrome'],
        ['/Safari\//i', 'Safari'],
    ];

    public static function fromUserAgent(?string $userAgent): ?string
    {
        if (blank($userAgent)) {
            return null;
        }

        $parts = array_filter([self::match($userAgent, self::SYSTEMS), self::match($userAgent, self::BROWSERS)]);

        return $parts === [] ? null : implode(' · ', $parts);
    }

    /** @param  array<int, array{0: string, 1: string}>  $patterns */
    private static function match(string $userAgent, array $patterns): ?string
    {
        foreach ($patterns as [$pattern, $name]) {
            if (preg_match($pattern, $userAgent) === 1) {
                return $name;
            }
        }

        return null;
    }
}
