<?php

namespace App\Models\Concerns;

use App\Support\Localization\Locales;

/**
 * Translatable columns (docs/20-architecture/40-urls-and-i18n.md): a JSON
 * column holds one value per language, {"tr": "Amber ve Sedir", "en":
 * "Amber and Cedar"}. Reading the attribute ($product->name) gives the
 * page's language, falling back to Turkish (the source language); the whole
 * map is getTranslations('name'). The admin panel edits the map directly
 * (TextInput::make('name.tr'), TextInput::make('name.en')): forms fill from
 * attributesToArray(), which keeps the array.
 *
 * A model lists its columns in $translatable and casts them to 'array'.
 *
 * @property array<int, string> $translatable
 */
trait HasTranslations
{
    public function initializeHasTranslations(): void
    {
        $this->mergeCasts(array_fill_keys($this->getTranslatableAttributes(), 'array'));
    }

    /** @return array<int, string> */
    public function getTranslatableAttributes(): array
    {
        return property_exists($this, 'translatable') ? $this->translatable : [];
    }

    public function isTranslatableAttribute(string $key): bool
    {
        return in_array($key, $this->getTranslatableAttributes(), true);
    }

    public function getAttributeValue($key): mixed
    {
        if (! $this->isTranslatableAttribute($key)) {
            return parent::getAttributeValue($key);
        }

        return $this->translate($key);
    }

    /**
     * A form shows the languages that are on, so what it sends back has no
     * entry for a language that is off. That language's text is not erased:
     * a saved map keeps the stored value of every language that is off
     * (Ayarlar › Diller) and was left out. A language that is on and sent
     * empty is still cleared. The same holds when the form sends nothing at
     * all (every shown language emptied: null).
     */
    public function setAttribute($key, $value)
    {
        if (is_string($key) && $this->isTranslatableAttribute($key) && (is_array($value) || $value === null) && $this->exists) {
            foreach ($this->getTranslations($key) as $locale => $stored) {
                if (! array_key_exists($locale, $value ?? []) && ! Locales::isActive((string) $locale) && filled($stored)) {
                    $value[$locale] = $stored;
                }
            }
        }

        return parent::setAttribute($key, $value);
    }

    /** The value in a language (default: the page's), falling back to Turkish. */
    public function translate(string $key, ?string $locale = null, bool $fallback = true): mixed
    {
        $values = $this->getTranslations($key);
        $locale ??= app()->getLocale();

        $value = $values[$locale] ?? null;

        if (($value === null || $value === '' || $value === []) && $fallback) {
            $value = $values[config('app.fallback_locale', 'tr')] ?? null;
        }

        return $value;
    }

    /** @return array<string, mixed> */
    public function getTranslations(string $key): array
    {
        $values = parent::getAttributeValue($key);

        if (is_string($values)) {
            $decoded = json_decode($values, true);
            $values = is_array($decoded) ? $decoded : ['tr' => $values];
        }

        return is_array($values) ? $values : [];
    }

    public function setTranslation(string $key, string $locale, mixed $value): static
    {
        $values = $this->getTranslations($key);
        $values[$locale] = $value;
        $this->setAttribute($key, $values);

        return $this;
    }

    /** @param  array<string, mixed>  $values */
    public function setTranslations(string $key, array $values): static
    {
        $this->setAttribute($key, $values);

        return $this;
    }
}
