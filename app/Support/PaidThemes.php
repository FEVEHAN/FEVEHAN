<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * The paid panel themes may not be readable in the public repository, so they
 * travel as one file encrypted with APP_KEY (bootstrap/themes.enc) and are
 * written into vendor/ the first time the panel boots on a server.
 */
final class PaidThemes
{
    private const PACKAGES = ['vendor/filament/sharp-theme', 'vendor/filament/compact-theme'];

    private const CIPHER = 'aes-256-gcm';

    private const FILE = 'bootstrap/themes.enc';

    /** Writes the themes that are missing; with another key or no bundle the panel runs without them. */
    public static function unpack(): void
    {
        if (is_file(base_path(self::PACKAGES[0].'/composer.json')) || ! is_file(base_path(self::FILE))) {
            return;
        }

        $data = (string) file_get_contents(base_path(self::FILE));
        $plain = openssl_decrypt(substr($data, 28), self::CIPHER, self::key(), OPENSSL_RAW_DATA, substr($data, 0, 12), substr($data, 12, 16));

        if ($plain === false) {
            report(new RuntimeException('The theme bundle was encrypted with another APP_KEY.'));

            return;
        }

        /** @var array<string, string> $files */
        $files = unserialize((string) gzdecode($plain), ['allowed_classes' => false]);

        /* composer.json marks a finished unpack, so it is written last. */
        uksort($files, fn (string $a, string $b): int => str_ends_with($a, 'composer.json') <=> str_ends_with($b, 'composer.json'));

        rescue(function () use ($files): void {
            foreach ($files as $path => $content) {
                File::ensureDirectoryExists(dirname(base_path($path)));
                File::replace(base_path($path), base64_decode($content));
            }
        });
    }

    /** Builds the bundle from the installed themes (run locally after a theme update, then commit it). */
    public static function pack(): int
    {
        $files = [];

        foreach (self::PACKAGES as $package) {
            foreach (File::allFiles(base_path($package), true) as $file) {
                $files[$package.'/'.$file->getRelativePathname()] = base64_encode($file->getContents());
            }
        }

        $iv = random_bytes(12);
        $encrypted = openssl_encrypt((string) gzencode(serialize($files), 9), self::CIPHER, self::key(), OPENSSL_RAW_DATA, $iv, $tag);

        file_put_contents(base_path(self::FILE), $iv.$tag.$encrypted);

        return count($files);
    }

    private static function key(): string
    {
        return (string) base64_decode(substr((string) config('app.key'), strlen('base64:')));
    }
}
