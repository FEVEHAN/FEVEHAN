<?php

namespace App\Filament\Support;

use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Pages\EditRecord;

/**
 * Create and edit pages of the catalog and content resources: the page's
 * own preparation (prepareFormData) runs first, then every translatable
 * value drops its empty languages ({"tr": "Mum", "en": null} → {"tr":
 * "Mum"}; nothing at all → null), so a missing translation falls back to
 * Turkish instead of showing an empty text.
 *
 * @mixin CreateRecord
 * @mixin EditRecord
 */
trait CleansFormData
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $this->cleanFormData($data);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $this->cleanFormData($data);
    }

    /**
     * The page's own changes to the data before it is saved.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function prepareFormData(array $data): array
    {
        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function cleanFormData(array $data): array
    {
        $data = $this->prepareFormData($data);
        $model = app(static::getResource()::getModel());

        if (! method_exists($model, 'getTranslatableAttributes')) {
            return $data;
        }

        foreach ($model->getTranslatableAttributes() as $attribute) {
            if (array_key_exists($attribute, $data)) {
                $data[$attribute] = self::compactTranslations($data[$attribute]);
            }
        }

        return $data;
    }

    /**
     * {"tr": " Mum ", "en": ""} → {"tr": "Mum"}; all empty → null.
     *
     * @return array<string, mixed>|null
     */
    public static function compactTranslations(mixed $values): ?array
    {
        if (! is_array($values)) {
            return is_string($values) && trim($values) !== '' ? ['tr' => trim($values)] : null;
        }

        $clean = [];

        foreach ($values as $locale => $value) {
            $value = is_string($value) ? trim($value) : $value;

            if (filled($value)) {
                $clean[$locale] = $value;
            }
        }

        return $clean === [] ? null : $clean;
    }
}
