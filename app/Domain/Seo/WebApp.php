<?php

namespace App\Domain\Seo;

use App\Support\Localization\Locales;
use App\Support\RoutePlan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * The web app's generated files (docs/10-design-system/70-pwa.md): the
 * service worker (/sw.js) and the manifest of each language that is on
 * (/manifest.webmanifest, /manifest.en.webmanifest), built from
 * resources/pwa when they are asked for. The worker's precache list holds
 * the hashed storefront CSS and JS of the Vite manifest, the offline page
 * and the manifest of each language; its network-only pattern comes from
 * the private routes; VERSION changes whenever the worker or a precached
 * file does.
 *
 * Nothing is written into public/: the files follow the build and the
 * languages by themselves, and turning a language on in the panel leaves
 * the checked-out code as it was. A host that updates the site with
 * "git pull --ff-only" (cPanel) refuses to update over a file it finds
 * changed.
 */
final class WebApp
{
    /** The service worker; null when the storefront is not built (no Vite manifest). */
    public function worker(): ?string
    {
        $manifestPath = public_path('build/manifest.json');

        if (! File::exists($manifestPath)) {
            return null;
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

        $manifests = [];

        foreach ([Locales::DEFAULT, ...array_keys($offlineByLanguage)] as $code) {
            $manifests[self::manifestPath($code)] = (string) $this->manifest($code);
        }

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
            ...array_keys($manifests),
        ];

        $template = File::get(resource_path('pwa/sw.js'));
        $fingerprint = $template;

        foreach ($precache as $url) {
            $file = public_path(ltrim($url, '/'));
            $fingerprint .= $manifests[$url] ?? (File::isFile($file) ? File::get($file) : $url);
        }

        return strtr($template, [
            '__VERSION__' => substr(sha1($fingerprint), 0, 10),
            '__OFFLINE_URL__' => $offline,
            '__OFFLINE_URLS__' => json_encode($offlineByLanguage === [] ? new \stdClass : $offlineByLanguage, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            '__PRECACHE_URLS__' => "[\n".collect($precache)->map(fn (string $url): string => "  '{$url}',")->implode("\n")."\n]",
            '__NETWORK_ONLY__' => RoutePlan::networkOnlyPattern(),
        ]);
    }

    /**
     * A language's manifest; null for a language that is off or unknown.
     * Turkish and English have their own file. Another language takes the
     * English file as its frame: the words come from its translation file
     * (the Turkish manifest holds the source sentences) and every address
     * is the language's own ("/de/warenkorb/").
     */
    public function manifest(string $locale): ?string
    {
        if (! Locales::isActive($locale)) {
            return null;
        }

        if ($locale === Locales::DEFAULT) {
            return File::get(resource_path('pwa/manifest.webmanifest'));
        }

        $english = File::get(resource_path('pwa/manifest.en.webmanifest'));

        if ($locale === 'en') {
            return $english;
        }

        $source = (array) json_decode(File::get(resource_path('pwa/manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);
        $manifest = (array) json_decode($english, true, flags: JSON_THROW_ON_ERROR);
        $said = fn (mixed $text): string => (string) app('translator')->get((string) $text, [], $locale);
        $home = $this->address('/', $locale);

        $manifest['id'] = $home;
        $manifest['lang'] = $locale;
        $manifest['start_url'] = $home.'?source=pwa';
        $manifest['description'] = $said($source['description'] ?? '');

        foreach ((array) ($manifest['screenshots'] ?? []) as $index => $screenshot) {
            $manifest['screenshots'][$index]['label'] = $said($source['screenshots'][$index]['label'] ?? $screenshot['label']);
        }

        foreach ((array) ($manifest['shortcuts'] ?? []) as $index => $shortcut) {
            $own = (array) ($source['shortcuts'][$index] ?? []);
            $manifest['shortcuts'][$index]['name'] = $said($own['name'] ?? $shortcut['name']);
            $manifest['shortcuts'][$index]['short_name'] = $said($own['short_name'] ?? $shortcut['short_name']);
            $manifest['shortcuts'][$index]['url'] = $this->address((string) strtok((string) ($own['url'] ?? '/'), '?'), $locale).'?source=shortcut';
        }

        return json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
    }

    /** A Turkish address ("/sepet/") as the same page's address in another language ("/de/warenkorb/"). */
    private function address(string $turkish, string $locale): string
    {
        try {
            $name = Route::getRoutes()->match(Request::create($turkish))->getName();
        } catch (HttpExceptionInterface) {
            $name = null;
        }

        if ($name === null) {
            return '/'.Locales::prefix($locale).ltrim($turkish, '/');
        }

        return (string) parse_url(Locales::in($locale, fn (): string => route($name)), PHP_URL_PATH);
    }

    /** "/manifest.webmanifest" for Turkish, "/manifest.en.webmanifest" for English. */
    public static function manifestPath(string $locale): string
    {
        return $locale === Locales::DEFAULT ? '/manifest.webmanifest' : "/manifest.{$locale}.webmanifest";
    }
}
