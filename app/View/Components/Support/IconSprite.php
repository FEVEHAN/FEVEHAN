<?php

namespace App\View\Components\Support;

use InvalidArgumentException;

/**
 * The names in public/assets/icons.svg. An icon that is not in the sprite
 * stops the page outside production (35-component-api.md › Icon: “olmayan ad
 * derlemeyi durdurur”), so a typo fails the tests instead of drawing nothing.
 */
final class IconSprite
{
    /** @var array<string, true>|null */
    private static ?array $names = null;

    public static function has(string $name): bool
    {
        return isset(self::names()[$name]);
    }

    /**
     * @throws InvalidArgumentException
     */
    public static function assertExists(string $name): void
    {
        if (app()->isProduction() || self::has($name)) {
            return;
        }

        throw new InvalidArgumentException("Icon [{$name}] is not in public/assets/icons.svg.");
    }

    /**
     * @return array<string, true>
     */
    private static function names(): array
    {
        if (self::$names === null) {
            $path = public_path('assets/icons.svg');
            $sprite = is_file($path) ? (string) file_get_contents($path) : '';
            preg_match_all('/<symbol\b[^>]*\bid="([^"]+)"/', $sprite, $found);
            self::$names = array_fill_keys($found[1], true);
        }

        return self::$names;
    }
}
