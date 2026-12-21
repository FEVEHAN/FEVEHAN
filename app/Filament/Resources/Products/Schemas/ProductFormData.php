<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Filament\Support\Fields;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Subscription;
use Illuminate\Validation\ValidationException;

/**
 * What the product form does around the save: the page sections
 * ("details") tidied per language, the note pyramid written to the pivot,
 * one default size, and the checks the fields alone cannot make.
 */
final class ProductFormData
{
    public const TIERS = ['top', 'heart', 'base'];

    /**
     * @param  array<string, mixed>  $data  the dehydrated state
     * @param  array<string, mixed>  $raw  the form's raw state (the note pyramid is not dehydrated)
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public static function prepare(array $data, array $raw, ?Product $product = null): array
    {
        self::assertNotesOnce($raw);
        self::assertOneDefault($raw);

        if ($product !== null) {
            self::assertRemovableVariants($product, $raw);
        }

        if (array_key_exists('details', $data)) {
            $data['details'] = self::details(is_array($data['details']) ? $data['details'] : null);
        }

        return $data;
    }

    /** After the product and its sizes are saved. */
    public static function afterSave(Product $product, array $raw): void
    {
        self::syncNotes($product, $raw);
        self::ensureDefaultVariant($product);
    }

    /**
     * The page sections of each language, empty lines and fields left
     * out; a note row is labelled with its tier in that language; a gift
     * set's contents are the same in both languages.
     *
     * @param  array<string, mixed>|null  $details
     * @return array<string, mixed>|null
     */
    public static function details(?array $details): ?array
    {
        if ($details === null) {
            return null;
        }

        $setItems = array_values(array_filter((array) ($details['tr']['set_items'] ?? []), 'filled'));
        $clean = [];

        foreach (Fields::locales() as $locale) {
            $section = is_array($details[$locale] ?? null) ? $details[$locale] : [];

            $section['specs'] = array_values(array_filter(
                array_map(fn (mixed $row): array => [
                    'icon' => (string) data_get($row, 'icon', 'box'),
                    'label' => trim((string) data_get($row, 'label', '')),
                    'value' => trim((string) data_get($row, 'value', '')),
                ], (array) ($section['specs'] ?? [])),
                fn (array $row): bool => $row['label'] !== '' && $row['value'] !== '',
            ));

            $section['care'] = array_values(array_filter(
                array_map(fn (mixed $line): string => trim((string) $line), (array) ($section['care'] ?? [])),
                fn (string $line): bool => $line !== '',
            ));

            $section['notes'] = array_values(array_filter(
                array_map(fn (mixed $row): array => [
                    'tier' => (string) self::scalar(data_get($row, 'tier')),
                    'label' => __(ProductForm::TIER_LABELS[(string) self::scalar(data_get($row, 'tier'))] ?? '', [], $locale),
                    'value' => trim((string) data_get($row, 'value', '')),
                ], (array) ($section['notes'] ?? [])),
                fn (array $row): bool => in_array($row['tier'], self::TIERS, true) && $row['value'] !== '',
            ));

            foreach (['warning', 'allergens', 'allergens_note', 'rooms_text', 'safety'] as $key) {
                $value = trim((string) self::scalar($section[$key] ?? ''));
                $section[$key] = $value !== '' ? $value : null;
            }

            $section['set_items'] = $setItems;
            $section = array_filter($section, fn (mixed $value): bool => filled($value));

            if ($section !== []) {
                $clean[$locale] = $section;
            }
        }

        return $clean === [] ? null : $clean;
    }

    /**
     * The note pyramid from the form: tier => note ids in order.
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, list<int>>
     */
    public static function notes(array $raw): array
    {
        $notes = [];

        foreach (self::TIERS as $tier) {
            $ids = array_map(
                fn (mixed $item): mixed => is_array($item) ? ($item['scent_note_id'] ?? null) : $item,
                (array) ($raw["notes_{$tier}"] ?? []),
            );

            $notes[$tier] = array_values(array_map('intval', array_filter($ids, 'filled')));
        }

        return $notes;
    }

    /** Writes the pyramid to product_scent_note: tier and one running order. */
    public static function syncNotes(Product $product, array $raw): void
    {
        $sync = [];
        $sort = 0;

        foreach (self::notes($raw) as $tier => $ids) {
            foreach ($ids as $id) {
                $sync[$id] = ['tier' => $tier, 'sort' => $sort++];
            }
        }

        $product->notes()->sync($sync);
    }

    /** Exactly one default size: the one chosen, else the first. */
    public static function ensureDefaultVariant(Product $product): void
    {
        $variants = $product->variants()->get(['id', 'product_id', 'is_default', 'sort']);
        $keep = $variants->firstWhere('is_default', true) ?? $variants->first();

        if ($keep === null) {
            return;
        }

        ProductVariant::query()
            ->where('product_id', $product->getKey())
            ->whereKeyNot($keep->getKey())
            ->where('is_default', true)
            ->update(['is_default' => false]);

        if (! $keep->is_default) {
            ProductVariant::query()->whereKey($keep->getKey())->update(['is_default' => true]);
        }
    }

    /**
     * A product whose sizes are subscribed to cannot be deleted (the
     * subscription would lose its size); archive it instead.
     */
    public static function deletionBlocker(Product $product): ?string
    {
        $subscribed = Subscription::query()
            ->whereIn('product_variant_id', $product->variants()->select('id'))
            ->exists();

        return $subscribed
            ? __('“:name” boylarından birine abonelik var; ürün silinemez. Ürünü arşivleyin.', ['name' => $product->translate('name', 'tr')])
            : null;
    }

    /** @param  array<string, mixed>  $raw */
    private static function assertNotesOnce(array $raw): void
    {
        $seen = [];

        foreach (self::notes($raw) as $tier => $ids) {
            foreach ($ids as $id) {
                if (isset($seen[$id])) {
                    throw ValidationException::withMessages([
                        "data.notes_{$tier}" => __('Bir nota yalnız bir katmanda yer alabilir.'),
                    ]);
                }

                $seen[$id] = true;
            }
        }
    }

    /** @param  array<string, mixed>  $raw */
    private static function assertOneDefault(array $raw): void
    {
        $defaults = collect((array) ($raw['variants'] ?? []))->filter(fn (mixed $row): bool => (bool) data_get($row, 'is_default'))->count();

        if ($defaults > 1) {
            throw ValidationException::withMessages([
                'data.variants' => __('Yalnız bir boy varsayılan olabilir.'),
            ]);
        }
    }

    /**
     * A size removed from the form must not be subscribed to.
     *
     * @param  array<string, mixed>  $raw
     */
    private static function assertRemovableVariants(Product $product, array $raw): void
    {
        $kept = collect(array_keys((array) ($raw['variants'] ?? [])))
            ->filter(fn (int|string $key): bool => str_starts_with((string) $key, 'record-'))
            ->map(fn (string $key): int => (int) substr($key, 7));

        $removed = $product->variants()->whereKeyNot($kept->all())->get(['id', 'product_id', 'name']);

        $subscribed = $removed->first(fn (ProductVariant $variant): bool => Subscription::query()->where('product_variant_id', $variant->getKey())->exists());

        if ($subscribed !== null) {
            throw ValidationException::withMessages([
                'data.variants' => __('“:size” boyuna abonelik var; boy silinemez. Stokunu sıfırlayabilirsiniz.', ['size' => $subscribed->translate('name', 'tr')]),
            ]);
        }
    }

    private static function scalar(mixed $value): mixed
    {
        return $value instanceof \BackedEnum ? $value->value : $value;
    }
}
