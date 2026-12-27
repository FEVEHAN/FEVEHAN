<?php

namespace App\Domain\Content;

use App\Models\Concerns\HasTranslations;
use App\Models\Setting;
use App\Support\Localization\Locales;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Finder\SplFileInfo;

/**
 * The ready translations of the shop's stored content for a language
 * (database/data/languages/<code>.json): pages, legal texts, categories,
 * products, campaigns, coupons, occasions, the author, blog posts and the
 * per-language texts of the settings. The interface has its sentences in
 * lang/<code>.json; this is the content the panel holds, which a database
 * does not carry from one installation to the next.
 *
 * A pack knows a text by its Turkish: an entry is "table.column" and the
 * fingerprint of the Turkish value, so a translation is never put beside a
 * Turkish text it was not written for, whatever the record's id is. The
 * import fills only what is empty: a field that already has the language
 * is left as it is, and a record whose Turkish text the pack does not know
 * stays for the panel (it reads in Turkish until then).
 */
final class LanguagePack
{
    /** Columns outside $translatable that hold per-language texts in depth. @var array<string, list<string>> */
    private const DEEP = ['pages' => ['history']];

    /** Whether the repository has a pack for the language. */
    public static function exists(string $code): bool
    {
        return preg_match('/^[a-z]{2,3}$/', $code) === 1 && File::exists(self::path($code));
    }

    /** @return list<string> the registered languages that have a pack */
    public static function available(): array
    {
        return array_values(array_filter(Locales::known(), fn (string $code): bool => $code !== Locales::DEFAULT && self::exists($code)));
    }

    /** The pack's file; the folder may be set elsewhere (config shop.language_packs), as the seed data's. */
    public static function path(string $code): string
    {
        return rtrim((string) (config('shop.language_packs') ?? database_path('data/languages')), '/')."/{$code}.json";
    }

    /**
     * The fingerprint of a Turkish value: its texts in order, spaces
     * evened out, so the same text is known wherever it is stored.
     */
    public static function fingerprint(mixed $value): string
    {
        $leaves = [];
        $wrapped = [$value];

        array_walk_recursive($wrapped, function (mixed $leaf) use (&$leaves): void {
            if (is_string($leaf)) {
                $leaves[] = trim((string) preg_replace('/[ \t\r\n]+/', ' ', $leaf), " \t\r\n");
            }
        });

        return sha1(implode("\x1f", $leaves));
    }

    /**
     * Fills the language's empty fields from its pack.
     *
     * @return array{filled: int, kept: int, unknown: int, failed: list<string>} fields written, fields that
     *                                                                           already had the language, Turkish texts the pack does not know, records that could not be saved
     */
    public static function import(string $code, bool $dryRun = false): array
    {
        $entries = self::entries($code);
        $result = ['filled' => 0, 'kept' => 0, 'unknown' => 0, 'failed' => []];

        foreach (self::models() as $class) {
            /** @var Model&HasTranslations $blank */
            $blank = new $class;
            $table = $blank->getTable();
            $columns = array_values(array_filter(
                $blank->getTranslatableAttributes(),
                fn (string $column): bool => isset($entries[$table.'.'.$column]),
            ));
            $deep = array_values(array_filter(self::DEEP[$table] ?? [], fn (string $column): bool => isset($entries[$table.'.'.$column])));

            if ($columns === [] && $deep === []) {
                continue;
            }

            foreach ($class::query()->get() as $model) {
                self::fillRecord($model, $code, $columns, $deep, $entries, $result, $dryRun);
            }
        }

        foreach (Setting::query()->get() as $setting) {
            $value = $setting->value;
            $before = $result['filled'];

            if (is_array($value)) {
                $value = self::fillDeep($value, $code, $entries['settings'] ?? [], $result, true);
            }

            if ($result['filled'] > $before && ! $dryRun) {
                Setting::put($setting->key, $value);
            }
        }

        return $result;
    }

    /**
     * @param  list<string>  $columns
     * @param  list<string>  $deep
     * @param  array<string, array<string, mixed>>  $entries
     * @param  array{filled: int, kept: int, unknown: int, failed: list<string>}  $result
     */
    private static function fillRecord(Model $model, string $code, array $columns, array $deep, array $entries, array &$result, bool $dryRun): void
    {
        /** @var Model&HasTranslations $model */
        $table = $model->getTable();
        $counted = $result;
        $slugFilled = false;

        foreach ($columns as $column) {
            $values = $model->getTranslations($column);
            $turkish = $values[Locales::DEFAULT] ?? null;

            if (blank($turkish)) {
                continue;
            }

            if (filled($values[$code] ?? null)) {
                $result['kept']++;

                continue;
            }

            $translation = $entries[$table.'.'.$column][self::fingerprint($turkish)] ?? null;

            if ($translation === null) {
                $result['unknown']++;

                continue;
            }

            if ($column === 'slug') {
                $slugFilled = true;
            }

            $values[$code] = $translation;
            $model->setAttribute($column, $values);
            $result['filled']++;
        }

        foreach ($deep as $column) {
            $value = $model->getAttribute($column);

            if (is_array($value)) {
                $model->setAttribute($column, self::fillDeep($value, $code, $entries[$table.'.'.$column], $result, false));
            }
        }

        if ($dryRun || ! $model->isDirty()) {
            return;
        }

        /* A translation is not a new version of the record: its dates stay. */
        $model->timestamps = false;

        try {
            $model->save();
        } catch (ValidationException $exception) {
            /* The address is taken or reserved here: the texts are still written, the address is left for the panel. */
            $failed = self::label($model).': '.implode(' ', $exception->validator->errors()->all());

            if (! $slugFilled) {
                $result = [...$counted, 'failed' => [...$result['failed'], $failed]];

                return;
            }

            $model->setRawAttributes([...$model->getAttributes(), 'slug' => $model->getRawOriginal('slug')]);
            $result['filled']--;
            $result['failed'][] = $failed;

            try {
                $model->save();
            } catch (ValidationException) {
                $result = [...$counted, 'failed' => $result['failed']];
            }
        }
    }

    /**
     * Walks a stored value and fills the language into every per-language
     * text inside it ({"tr": …, "en": …}, texts only).
     *
     * @param  array<array-key, mixed>  $value
     * @param  array<string, mixed>  $entries
     * @param  array{filled: int, kept: int, unknown: int, failed: list<string>}  $result
     * @param  bool  $sentences  whether a Turkish text that is a sentence of the interface takes its line of the language
     * @return array<array-key, mixed>
     */
    private static function fillDeep(array $value, string $code, array $entries, array &$result, bool $sentences): array
    {
        if (self::isTextMap($value)) {
            $turkish = trim((string) ($value[Locales::DEFAULT] ?? ''));

            if ($turkish === '') {
                return $value;
            }

            if (filled($value[$code] ?? null)) {
                $result['kept']++;

                return $value;
            }

            $translation = $entries[self::fingerprint($turkish)] ?? null;

            if ($translation === null && $sentences && Lang::hasForLocale($turkish, $code)) {
                $translation = Lang::get($turkish, [], $code);
            }

            if (! is_string($translation) || $translation === '') {
                $result['unknown']++;

                return $value;
            }

            $value[$code] = $translation;
            $result['filled']++;

            return $value;
        }

        foreach ($value as $key => $inner) {
            if (is_array($inner)) {
                $value[$key] = self::fillDeep($inner, $code, $entries, $result, $sentences);
            }
        }

        return $value;
    }

    /** {"tr": "…", "en": "…"}: keyed by the shop's languages, texts only. */
    private static function isTextMap(array $value): bool
    {
        if (! array_key_exists(Locales::DEFAULT, $value)) {
            return false;
        }

        foreach ($value as $key => $text) {
            if (! is_string($key) || ! Locales::isKnown($key) || ! (is_string($text) || $text === null)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string, array<string, mixed>> "table.column" => fingerprint => translation
     */
    private static function entries(string $code): array
    {
        if (! self::exists($code)) {
            return [];
        }

        $pack = json_decode(File::get(self::path($code)), true);

        return is_array($pack) && ($pack['language'] ?? null) === $code && is_array($pack['entries'] ?? null) ? $pack['entries'] : [];
    }

    /**
     * @return list<class-string<Model>> the models with translatable columns
     */
    private static function models(): array
    {
        $models = [];

        /** @var SplFileInfo $file */
        foreach (File::files(app_path('Models')) as $file) {
            $class = 'App\\Models\\'.$file->getFilenameWithoutExtension();

            if (class_exists($class) && is_subclass_of($class, Model::class) && in_array(HasTranslations::class, class_uses_recursive($class), true)) {
                $models[] = $class;
            }
        }

        return $models;
    }

    private static function label(Model $model): string
    {
        return class_basename($model).' #'.$model->getKey();
    }
}
