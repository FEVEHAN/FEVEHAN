<?php

namespace App\Filament\Support;

use App\Models\Setting;
use App\Support\Localization\Locales;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Carbon\CarbonInterface;
use Closure;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Form fields the catalog and content resources share: a translatable value
 * as its Turkish and English fields side by side ("name.tr", "name.en"),
 * language tabs for long content, slugs checked with the model's own rule,
 * amounts typed in lira and stored in kuruş, the mock-up shape and tone of
 * the design system (sg_imagery.py › SHAPES, TONES) and the SEO section.
 */
final class Fields
{
    /**
     * The languages a translatable value is edited in: the ones that are on
     * (Ayarlar › Diller), the source first. A language that is off has no
     * field; its stored text is kept (HasTranslations).
     *
     * @return array<int, string>
     */
    public static function locales(): array
    {
        return Locales::all();
    }

    /** The name of a language in the panel's words: Türkçe, İngilizce, Almanca …; a language the panel has no word for keeps its own name. */
    public static function localeLabel(string $locale): string
    {
        return __(Locales::turkishName($locale));
    }

    /**
     * The languages as select options in the panel's words: every known one
     * (records keep a language that has been turned off), or only those on.
     *
     * @return array<string, string>
     */
    public static function localeOptions(bool $onlyActive = false): array
    {
        $codes = $onlyActive ? Locales::all() : Locales::known();

        return array_combine($codes, array_map(fn (string $code): string => self::localeLabel($code), $codes));
    }

    /**
     * Read-only entries for a translatable value in every language that is
     * on except Turkish ("Ad (İngilizce)"), for the view pages.
     *
     * @return array<int, TextEntry>
     */
    public static function otherLanguageEntries(string $attribute, string $label): array
    {
        return array_map(
            fn (string $locale): TextEntry => TextEntry::make("{$attribute}_{$locale}")
                ->label(__(':field (:language)', ['field' => $label, 'language' => self::localeLabel($locale)]))
                ->state(fn (Model $record): ?string => $record->getTranslations($attribute)[$locale] ?? null)
                ->placeholder(__('Yok')),
            Locales::others(),
        );
    }

    /**
     * A translatable value: the Turkish field (required when asked) and the
     * English one beside it.
     *
     * @param  (Closure(string): Field)|null  $make  builds the field for a state path
     */
    public static function translatable(string $name, string $label, ?Closure $make = null, bool $required = false): Grid
    {
        $make ??= fn (string $path): Field => TextInput::make($path);

        return Grid::make(['default' => 1, 'md' => 2])
            ->schema(array_map(
                fn (string $locale): Field => $make("{$name}.{$locale}")
                    ->label(__(':field (:language)', ['field' => $label, 'language' => self::localeLabel($locale)]))
                    ->required($required && $locale === 'tr'),
                self::locales(),
            ))
            ->columnSpanFull();
    }

    /**
     * For preventFilePathTampering on a file kept in a setting: there is no
     * record to compare with, so a file is allowed when the setting holds it.
     */
    public static function savedInSetting(string $key): Closure
    {
        return fn (string $file): bool => in_array($file, Arr::dot([Setting::get($key)]), true);
    }

    /**
     * For dehydrateStateUsing on a minute-precision date picker: when the
     * picked minute is the one stored, the stored seconds stay, so saving an
     * untouched form changes no time (nor the order of things published in
     * the same minute). With $dayEnd a newly picked 23:59 keeps its last second.
     */
    public static function keepsSeconds(string $attribute, bool $dayEnd = false): Closure
    {
        return function (?string $state, ?Model $record) use ($attribute, $dayEnd): ?string {
            if (blank($state)) {
                return $state;
            }

            $stored = $record?->getAttribute($attribute);

            if ($stored instanceof CarbonInterface && $stored->format('Y-m-d H:i') === substr($state, 0, 16)) {
                return $stored->format('Y-m-d H:i:s');
            }

            return $dayEnd && str_contains($state, ' 23:59') ? substr($state, 0, 16).':59' : $state;
        };
    }

    /** A translatable single line, at most $max characters. */
    public static function translatableText(string $name, string $label, int $max = 255, bool $required = false): Grid
    {
        return self::translatable($name, $label, fn (string $path): Field => TextInput::make($path)->maxLength($max), $required);
    }

    /** A translatable paragraph, at most $max characters. */
    public static function translatableTextarea(string $name, string $label, int $max = 2000, int $rows = 3, bool $required = false): Grid
    {
        return self::translatable($name, $label, fn (string $path): Field => Textarea::make($path)->rows($rows)->maxLength($max)->autosize(), $required);
    }

    /** A translatable short rich text, at most $max characters of words. */
    public static function translatableRichText(string $name, string $label, int $max = 2000, bool $required = false): Grid
    {
        return self::translatable($name, $label, fn (string $path): Field => ContentFields::richText($path, $label)->maxLength($max), $required);
    }

    /**
     * Turkish and English one under the other (no tabs), each in a bordered
     * group named after its language, with the schema the closure builds for it.
     *
     * @param  Closure(string): array<int, mixed>  $schema
     */
    public static function localeTabs(string $key, Closure $schema): Grid
    {
        return Grid::make(1)
            ->key($key)
            ->schema(array_map(
                fn (string $locale): Fieldset => Fieldset::make(self::localeLabel($locale))->key("{$key}-{$locale}")->columns(1)->schema($schema($locale)),
                self::locales(),
            ))
            ->columnSpanFull();
    }

    /**
     * The same fields per language, one under the other (no tabs), each in a
     * section named after its language.
     *
     * @return array<int, Section>
     */
    public static function localeSections(Closure $schema): array
    {
        return array_map(
            fn (string $locale): Section => Section::make(self::localeLabel($locale))->schema($schema($locale))->columnSpanFull(),
            self::locales(),
        );
    }

    /**
     * The name and its slug: the Turkish name is required, and on a new
     * record a name fills the empty slug of its language.
     *
     * @param  class-string<Model>  $model
     */
    public static function nameAndSlug(string $model, string $label, int $max = 120, string $source = 'name'): Grid
    {
        $names = self::translatable($source, $label, fn (string $path): Field => TextInput::make($path)
            ->maxLength($max)
            ->live(onBlur: true)
            ->afterStateUpdated(function (Get $get, Set $set, ?string $state, string $operation) use ($path): void {
                $locale = Str::afterLast($path, '.');

                if ($operation === 'create' && blank($get("slug.{$locale}")) && filled($state)) {
                    $set("slug.{$locale}", Str::slug($state, '-', $locale));
                }
            }), required: true);

        return Grid::make(1)->schema([$names, self::slug($model)])->columnSpanFull();
    }

    /**
     * The address in both languages, checked as the model checks it when it
     * saves (pattern, reserved words, a slug another record holds), so the
     * message appears under the field.
     *
     * @param  class-string<Model>  $model
     */
    public static function slug(string $model): Grid
    {
        return self::translatable('slug', __('Adres'), fn (string $path): Field => TextInput::make($path)
            ->maxLength(120)
            ->prefix('/')
            ->helperText($path === 'slug.tr' ? __('Küçük harf, rakam ve tire: amber-ve-sedir.') : null)
            ->rules([
                fn (?Model $record, Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record, $get, $model, $path): void {
                    $message = self::slugError($model, $record, collect(Locales::known())->mapWithKeys(fn (string $code): array => [$code => $get('slug.'.$code)])->all(), Str::afterLast($path, '.'));

                    if ($message !== null) {
                        $fail($message);
                    }
                },
            ]), required: true);
    }

    /**
     * The model's own complaint about a slug in one language, or null.
     *
     * @param  class-string<Model>  $model
     * @param  array<string, mixed>  $slugs
     */
    public static function slugError(string $model, ?Model $record, array $slugs, string $locale): ?string
    {
        $candidate = $record instanceof Model ? clone $record : new $model;
        $candidate->setTranslations('slug', array_filter(
            array_map(fn (mixed $slug): string => is_string($slug) ? trim($slug) : '', $slugs),
            fn (string $slug): bool => $slug !== '',
        ));

        try {
            method_exists($candidate, 'validateRootSlugs') ? $candidate->validateRootSlugs() : $candidate->validateSectionSlugs();
        } catch (ValidationException $exception) {
            return $exception->errors()["slug.{$locale}"][0] ?? null;
        }

        return null;
    }

    /** An amount typed in lira ("1250" or "1250,50") and stored in kuruş. */
    public static function money(string $name, string $label): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->suffix('TL')
            ->inputMode('decimal')
            ->formatStateUsing(fn (mixed $state): ?string => is_numeric($state) ? number_format(((int) $state) / 100, 2, ',', '') : null)
            ->dehydrateStateUsing(fn (mixed $state): ?int => self::toKurus($state))
            ->rule('regex:/^\d{1,7}([.,]\d{1,2})?$/')
            ->validationMessages(['regex' => __('Tutarı 1250 ya da 1250,50 biçiminde yazın.')]);
    }

    /** "1250,50" → 125050; empty or malformed → null. */
    public static function toKurus(mixed $lira): ?int
    {
        if ($lira === null || $lira === '') {
            return null;
        }

        try {
            return BigDecimal::of(str_replace(',', '.', trim((string) $lira)))
                ->multipliedBy(100)
                ->toScale(0, RoundingMode::HalfUp)
                ->toInt();
        } catch (MathException) {
            return null;
        }
    }

    /**
     * The mock-up drawn where a record has no photograph yet.
     *
     * @return array<string, string>
     */
    public static function shapeOptions(): array
    {
        return [
            'jar' => __('Kavanoz Mum'),
            'lit' => __('Yanan Mum'),
            'bottle' => __('Oda Spreyi'),
            'sticks' => __('Tütsü'),
            'diffuser' => __('Bambu Çubuklu Koku'),
            'box' => __('Set, Kutu'),
            'card' => __('Hediye Kartı'),
            'refill' => __('Dolum'),
        ];
    }

    /** @return array<string, string> */
    public static function toneOptions(): array
    {
        return [
            'wax' => __('Mum Beyazı'),
            'sage' => __('Ada Çayı'),
            'clay' => __('Kil'),
            'stone' => __('Taş'),
            'ink' => __('Mürekkep'),
            'glass' => __('Cam'),
        ];
    }

    public static function shape(string $name = 'shape'): Select
    {
        return Select::make($name)->label(__('Maket Biçimi'))->options(self::shapeOptions())->native(false);
    }

    public static function tone(string $name = 'tone', ?string $label = null): Select
    {
        return Select::make($name)->label($label ?? __('Maket Tonu'))->options(self::toneOptions())->native(false);
    }

    /** SEO title (≤ 60) and description (≤ 160) in both languages; empty ones use the page's title and summary. */
    public static function seo(): Section
    {
        return Section::make(__('SEO'))
            ->description(__('Boş bırakılırsa sayfanın başlığı ve özeti kullanılır.'))
            ->schema([
                self::translatable('seo_title', __('SEO Başlığı'), fn (string $path): Field => TextInput::make($path)->maxLength(60)->live(onBlur: true)->hint(fn (?string $state): string => mb_strlen((string) $state).' / 60')),
                self::translatable('seo_description', __('SEO Açıklaması'), fn (string $path): Field => Textarea::make($path)->rows(2)->maxLength(160)->autosize()->live(onBlur: true)->hint(fn (?string $state): string => mb_strlen((string) $state).' / 160')),
            ])
            ->collapsible()
            ->columnSpanFull();
    }
}
