<?php

namespace App\Console\Commands;

use App\Support\Localization\Locales;
use App\Support\RoutePlan;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Writes the service worker and the web app manifests into public/ after
 * `vite build` (design-system README › Laravel TALL): the precache list
 * holds the hashed storefront CSS and JS from the Vite manifest, the
 * network-only pattern comes from the private routes, VERSION changes
 * whenever the worker or a precached file does.
 */
#[Signature('pwa:build')]
#[Description('Write public/sw.js and the web app manifests from the Vite manifest and the route plan')]
class BuildPwa extends Command
{
    public function handle(): int
    {
        $manifestPath = public_path('build/manifest.json');

        if (! File::exists($manifestPath)) {
            $this->error('public/build/manifest.json is missing: run `vite build` first.');

            return self::FAILURE;
        }

        $vite = json_decode(File::get($manifestPath), true, flags: JSON_THROW_ON_ERROR);
        $asset = function (string $entry) use ($vite): string {
            $file = $vite[$entry]['file'] ?? throw new RuntimeException("{$entry} is not in the Vite manifest.");

            return '/build/'.$file;
        };

        /* One offline page and one manifest per language that is on; a language that is off leaves nothing behind. */
        $offline = (string) parse_url(route('offline'), PHP_URL_PATH);
        $offlineByLanguage = [];

        foreach (Locales::others() as $code) {
            $offlineByLanguage[$code] = (string) parse_url(Locales::in($code, fn (): string => route('offline')), PHP_URL_PATH);
        }

        $manifests = ['/manifest.webmanifest', ...array_map(fn (string $code): string => "/manifest.{$code}.webmanifest", array_keys($offlineByLanguage))];
        $precache = [
            $offline,
            ...array_values($offlineByLanguage),
            $asset('resources/css/storefront.css'),
            $asset('resources/js/storefront.js'),
            '/js/offline.js',
            '/assets/icons.svg',
            '/assets/flags.svg',
            '/assets/icons/icon.svg',
            '/assets/icons/icon-192.png',
            ...$manifests,
        ];

        $template = File::get(resource_path('pwa/sw.js'));
        $fingerprint = $template;

        foreach ($precache as $url) {
            $file = public_path(ltrim($url, '/'));
            $fingerprint .= File::isFile($file) ? File::get($file) : $url;
        }

        $worker = strtr($template, [
            '__VERSION__' => substr(sha1($fingerprint), 0, 10),
            '__OFFLINE_URL__' => $offline,
            '__OFFLINE_URLS__' => json_encode($offlineByLanguage === [] ? new \stdClass : $offlineByLanguage, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            '__PRECACHE_URLS__' => "[\n".collect($precache)->map(fn (string $url): string => "  '{$url}',")->implode("\n")."\n]",
            '__NETWORK_ONLY__' => RoutePlan::networkOnlyPattern(),
        ]);

        File::put(public_path('sw.js'), $worker);
        File::copy(resource_path('pwa/manifest.webmanifest'), public_path('manifest.webmanifest'));

        /* The English manifest is the template of the other languages: its address and language code are swapped. */
        $template = File::get(resource_path('pwa/manifest.en.webmanifest'));

        foreach ($offlineByLanguage as $code => $unused) {
            File::put(public_path("manifest.{$code}.webmanifest"), str_replace(['/en/', '"lang": "en"'], ["/{$code}/", '"lang": "'.$code.'"'], $template));
        }

        foreach (File::glob(public_path('manifest.*.webmanifest')) ?: [] as $stale) {
            if (! array_key_exists(substr(basename($stale, '.webmanifest'), strlen('manifest.')), $offlineByLanguage)) {
                File::delete($stale);
            }
        }

        $this->info('public/sw.js and the manifests are written for: '.implode(', ', Locales::all()).'.');

        return self::SUCCESS;
    }
}
