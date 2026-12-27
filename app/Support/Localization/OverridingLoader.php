<?php

namespace App\Support\Localization;

use App\Domain\Content\TextOverrides;
use Illuminate\Contracts\Translation\Loader;

/**
 * The translator's loader with the panel's page texts laid over the JSON
 * strings (lang/en.json and the Turkish sentences themselves):
 * TextOverrides holds what Ayarlar › Sayfa Metinleri saved.
 */
final class OverridingLoader implements Loader
{
    public function __construct(private readonly Loader $inner) {}

    /** @return array<string, mixed> */
    public function load($locale, $group, $namespace = null): array
    {
        $lines = $this->inner->load($locale, $group, $namespace);

        if ($group === '*' && ($namespace === '*' || $namespace === null)) {
            /* A sentence the language has no line for shows in Turkish: in the Turkish the panel wrote, when it rewrote that sentence. */
            $turkish = $locale === Locales::DEFAULT ? [] : TextOverrides::for(Locales::DEFAULT);

            return [...$turkish, ...$lines, ...TextOverrides::for($locale)];
        }

        return $lines;
    }

    public function addNamespace($namespace, $hint): void
    {
        $this->inner->addNamespace($namespace, $hint);
    }

    public function addJsonPath($path): void
    {
        $this->inner->addJsonPath($path);
    }

    /** @return array<string, string> */
    public function namespaces(): array
    {
        return $this->inner->namespaces();
    }
}
