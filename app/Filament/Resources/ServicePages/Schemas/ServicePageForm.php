<?php

namespace App\Filament\Resources\ServicePages\Schemas;

use App\Domain\Content\LinkTargets;
use App\Domain\Content\ServicePages\ServicePage;
use App\Domain\Content\ServicePages\ServicePageTexts;
use App\Filament\Resources\ServicePages\ServicePageSettings;
use App\Filament\Support\ContentFields;
use App\Filament\Support\Fields;
use App\Filament\Support\Options;
use App\Filament\Support\RichText;
use App\Models\Page;
use App\Support\Localization\Locales;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\UnorderedList;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Str;
use Illuminate\Translation\MessageSelector;

/**
 * The form of a service page, built from its definition (ServicePageTexts).
 * It opens with the texts the page shows now; saving keeps only what
 * differs from the page's own words, so an untouched text follows them.
 */
class ServicePageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components(function (?Page $record): array {
                $page = $record !== null ? ServicePageTexts::of($record->key) : null;

                return $page === null ? [] : self::components($page);
            });
    }

    /**
     * @param  array<string, mixed>  $page
     * @return array<int, Component>
     */
    private static function components(array $page): array
    {
        $settings = array_map(ServicePageSettings::component(...), $page['settings'] ?? []);
        $components = [
            Section::make(__('Sayfa'))
                ->description(__('Boş bıraktığınız başlık ve açıklama, sayfanın kendi metnine döner.'))
                ->schema([
                    Fields::translatableText('title', __('Başlık'), 120),
                    Fields::translatableTextarea('description', __('Meta Açıklama'), 200, 2),
                    Fields::translatableTextarea('lead', __('Giriş'), 600, 2),
                ]),
        ];

        $tokens = [];

        if ($page['tokens'] !== []) {
            $tokens[] = Section::make(__('Yer Tutucular'))
                ->description(__('Metinlerde bunların yerine mağazanın güncel değeri yazılır; olduğu gibi bırakın.'))
                ->collapsed()
                ->schema([UnorderedList::make(array_map(
                    fn (string $token, string $meaning): Text => Text::make((str_starts_with($token, '<') ? $token : ':'.$token).'  '.__($meaning)),
                    array_keys($page['tokens']),
                    $page['tokens'],
                ))]);
        }

        /* Without tabs the lists stand between the placeholders and the texts. */
        if (! isset($page['tab'])) {
            array_push($components, ...$tokens, ...$settings);
        }

        foreach ($page['sections'] as $key => $section) {
            $components[] = self::section($key, $section);
        }

        $components[] = Section::make(__('Ek Metin'))
            ->description(__('İsteğe bağlı. Yazılırsa sayfanın sonuna doğru görünür; soru bölümü olan sayfalarda soruların üstünde.'))
            ->collapsed()
            ->schema(Fields::localeSections(fn (string $locale): array => [ContentFields::body("body.{$locale}")]));

        if (! isset($page['tab'])) {
            return $components;
        }

        /* A page whose list is the daily work: the list and the page's words apart. */
        return [
            Tabs::make('page')->contained(false)->persistTabInQueryString('sekme')->tabs([
                Tab::make(__($page['tab']))->schema($settings),
                Tab::make(__('Sayfa Yazıları'))->schema([...$components, ...$tokens]),
            ]),
        ];
    }

    /** @param  array<string, mixed>  $section */
    private static function section(string $key, array $section): Section
    {
        $path = "sections.{$key}";
        $names = $section['names'] ?? [];
        $fields = [];

        if (! ($section['always'] ?? false)) {
            $fields[] = Toggle::make("{$path}.hidden")->label(__('Bu bölümü sayfada gizle.'));
        }

        if (isset($section['heading'])) {
            $fields[] = Fields::translatableText("{$path}.heading", __($names['heading'] ?? 'Başlık'), 160);
        }

        if (isset($section['intro'])) {
            $fields[] = Fields::translatableTextarea("{$path}.intro", __($names['intro'] ?? 'Açıklama'), 800, 2);
        }

        if (isset($section['button'])) {
            $fields[] = Fields::translatableText("{$path}.button", __($names['button'] ?? 'Düğme Yazısı'), isset($names['button']) ? 120 : 60);
        }

        if (isset($section['rows'])) {
            $fields[] = Repeater::make("{$path}.rows")
                ->label(__('Satırlar'))
                ->schema(array_map(fn (string $field): Component => self::field($field, $names, $section), $section['fields']))
                ->columns(['default' => 1, 'md' => 2])
                ->itemLabel(fn (array $state): ?string => filled(data_get($state, 'title.tr')) ? Str::limit((string) data_get($state, 'title.tr'), 80) : null)
                ->collapsed()
                ->cloneable()
                ->reorderableWithButtons()
                ->defaultItems(0)
                ->maxItems(20)
                ->addActionLabel(__('Satır Ekle'));
        }

        return Section::make(__($section['label']))->description(isset($section['help']) ? __($section['help']) : null)->key("section-{$key}")->collapsed()->schema($fields);
    }

    /**
     * @param  array<string, string>  $names
     * @param  array<string, mixed>  $section
     */
    private static function field(string $field, array $names, array $section): Component
    {
        return match ($field) {
            'icon' => ContentFields::icon()->required(),
            'title' => Fields::translatable('title', __($names['title'] ?? 'Başlık'), fn (string $path): Field => TextInput::make($path)->maxLength(200), required: true),
            'text' => Fields::translatableTextarea('text', __($names['text'] ?? 'Metin'), 1000, 2, required: ! in_array('text', $section['optional'] ?? [], true)),
            'extra', 'note' => Fields::translatableText($field, __($names[$field] ?? 'Ek Bilgi'), 200, required: in_array($field, $section['required'] ?? [], true)),
            'state' => Select::make('state')->label(__('Durum'))->options(['complete' => __('Tamamlandı'), 'current' => __('Sürüyor')])->placeholder(__('Bekliyor')),
            'link' => Select::make('link')->label(__('Bağlantı'))->options(fn (): array => LinkTargets::options())->searchable()->columnSpanFull(),
            'product' => Select::make('product')->label(__($names['product'] ?? 'Ürün'))->searchable()->columnSpanFull()
                /* A slug that is not on sale stays chosen: the page leaves its link out. */
                ->options(function (?string $state): array {
                    $options = Options::productSlugs();

                    return filled($state) && ! isset($options[$state]) ? [...$options, $state => $state.' ('.__('satışta değil').')'] : $options;
                }),
            'level' => Select::make('level')->label(__('Yoğunluk'))->options([1 => '1', 2 => '2', 3 => '3', 4 => '4', 5 => '5'])->required(),
            'unit' => TextInput::make('unit')->label(__($names['unit'] ?? 'Birim'))->maxLength(40),
            'shape' => Fields::shape(),
            'tone' => Fields::tone(),
        };
    }

    /**
     * The form's state: the record's texts over the page's own.
     *
     * @return array<string, mixed>
     */
    public static function state(Page $record): array
    {
        $page = ServicePageTexts::of($record->key);

        if ($page === null) {
            return [];
        }

        $state = ['body' => $record->getTranslations('body')];

        foreach (['title', 'description', 'lead'] as $attribute) {
            $state[$attribute] = self::shown($record->getTranslations($attribute) ?: $page[$attribute]);
        }

        foreach ($page['sections'] as $key => $section) {
            $stored = (array) ($record->sections[$key] ?? []);
            $state['sections'][$key]['hidden'] = (bool) ($stored['hidden'] ?? false);

            foreach (['heading', 'intro', 'button'] as $part) {
                if (isset($section[$part])) {
                    $state['sections'][$key][$part] = self::shown($stored[$part] ?? $section[$part]);
                }
            }

            if (isset($section['rows'])) {
                $state['sections'][$key]['rows'] = array_map(
                    fn (array $row): array => collect($row)->map(fn (mixed $value, string $field): mixed => in_array($field, ServicePage::TEXTS, true) ? self::shown($value) : $value)->all(),
                    is_array($stored['rows'] ?? null) ? $stored['rows'] : self::ownRows($section),
                );
            }
        }

        foreach ($page['settings'] ?? [] as $setting) {
            $state['settings'][$setting] = ServicePageSettings::state($setting);
        }

        return $state;
    }

    /**
     * What is stored of the form's state: only what differs from the page's
     * own words.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function prepare(array $data, Page $record): array
    {
        $page = ServicePageTexts::of($record->key) ?? [];
        $sections = [];

        foreach (['title', 'description', 'lead'] as $attribute) {
            $data[$attribute] = self::changed($data[$attribute] ?? null, $page[$attribute]);
        }

        foreach ($page['sections'] as $key => $section) {
            $state = (array) ($data['sections'][$key] ?? []);
            $stored = (array) ($record->sections[$key] ?? []);
            $changed = ($state['hidden'] ?? false) ? ['hidden' => true] : [];

            foreach (['heading', 'intro', 'button'] as $part) {
                if (isset($section[$part]) && ($text = self::changed($state[$part] ?? null, $section[$part], (array) ($stored[$part] ?? []), emptied: $part === 'intro')) !== null) {
                    $changed[$part] = $text;
                }
            }

            if (isset($section['rows'])) {
                $rows = self::rows((array) ($state['rows'] ?? []), $section['fields'], (array) ($stored['rows'] ?? []));

                if ($rows !== self::rows(self::ownRows($section), $section['fields'])) {
                    $changed['rows'] = $rows;
                }
            }

            if ($changed !== []) {
                $sections[$key] = $changed;
            }
        }

        $data['sections'] = $sections === [] ? null : $sections;
        $data['body'] = RichText::cleanTranslations((array) ($data['body'] ?? []));

        return $data;
    }

    /**
     * A text in every language the shop has: the panel's own, else the
     * page's translation; null where there is none.
     *
     * @return array<string, ?string>
     */
    private static function shown(mixed $text): array
    {
        $texts = is_array($text) ? $text : [Locales::DEFAULT => (string) ($text ?? '')];
        $source = (string) ($texts[Locales::DEFAULT] ?? '');
        $shown = [];

        foreach (Locales::known() as $locale) {
            $shown[$locale] = is_array($text) && filled($texts[$locale] ?? null) ? $texts[$locale] : self::translation($source, $locale);
        }

        return $shown;
    }

    private static function translation(string $source, string $locale): ?string
    {
        if ($source === '') {
            return null;
        }

        $line = App::make('translator')->get($source, [], $locale);

        // A plural line ("one|many") is shown as its plural form; the page itself picks by the number.
        if ($locale !== Locales::DEFAULT && is_string($line) && str_contains($line, '|')) {
            $line = (new MessageSelector)->choose($line, 2, $locale);
        }

        return is_string($line) && ($locale === Locales::DEFAULT || $line !== $source) ? $line : null;
    }

    /**
     * The typed text, or null when it is the page's own. A language that is
     * off has no field: its stored text stays.
     *
     * @param  array<string, ?string>  $stored
     * @return array<string, string>|null
     */
    private static function changed(mixed $typed, string $own, array $stored = [], bool $emptied = false): ?array
    {
        $text = self::typed($typed, $stored);
        $source = $text[Locales::DEFAULT];
        unset($text[Locales::DEFAULT]);

        if ($source === '' && ! $emptied) {
            $source = (string) self::translation($own, Locales::DEFAULT);
        }

        return $text === [] && $source === (string) self::translation($own, Locales::DEFAULT) ? null : [Locales::DEFAULT => $source, ...$text];
    }

    /**
     * The Turkish text and the languages whose text is not simply its
     * translation.
     *
     * @param  array<string, ?string>  $stored
     * @return array<string, string>
     */
    private static function typed(mixed $typed, array $stored = []): array
    {
        $typed = array_map(fn (mixed $value): string => trim((string) $value), is_array($typed) ? $typed : [Locales::DEFAULT => $typed]);
        $source = $typed[Locales::DEFAULT] ?? '';
        $text = [Locales::DEFAULT => $source];

        foreach (Locales::others() as $locale) {
            if (($typed[$locale] ?? '') !== '' && $typed[$locale] !== self::translation($source, $locale)) {
                $text[$locale] = $typed[$locale];
            }
        }

        foreach ($stored as $locale => $value) {
            if (filled($value) && ! Locales::isActive((string) $locale)) {
                $text[$locale] = $value;
            }
        }

        return $text;
    }

    /**
     * @param  array<int|string, mixed>  $rows
     * @param  list<string>  $fields
     * @param  array<int, mixed>  $stored
     * @return list<array<string, mixed>>
     */
    private static function rows(array $rows, array $fields, array $stored = []): array
    {
        $clean = [];

        foreach ($rows as $row) {
            $line = [];

            foreach ($fields as $field) {
                $value = data_get($row, $field);

                if (! in_array($field, ServicePage::TEXTS, true)) {
                    $line[$field] = (string) $value;

                    continue;
                }

                $source = trim((string) (is_array($value) ? ($value[Locales::DEFAULT] ?? '') : $value));
                $before = collect($stored)->first(fn (mixed $old): bool => $source !== '' && data_get($old, $field.'.'.Locales::DEFAULT) === $source);
                $line[$field] = self::typed($value, (array) data_get($before, $field, []));
            }

            if (($line['title'][Locales::DEFAULT] ?? '') !== '') {
                $clean[] = $line;
            }
        }

        return $clean;
    }

    /**
     * The page's own rows, with their fields named.
     *
     * @param  array<string, mixed>  $section
     * @return list<array<string, ?string>>
     */
    private static function ownRows(array $section): array
    {
        return array_map(function (array $row) use ($section): array {
            $line = [];

            foreach ($section['fields'] as $position => $field) {
                $value = (string) ($row[$position] ?? '');
                $line[$field] = in_array($field, ServicePage::TEXTS, true) ? (string) self::translation($value, Locales::DEFAULT) : $value;
            }

            return $line;
        }, $section['rows']);
    }
}
