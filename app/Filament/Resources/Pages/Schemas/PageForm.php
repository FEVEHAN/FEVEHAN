<?php

namespace App\Filament\Resources\Pages\Schemas;

use App\Filament\Support\ContentFields;
use App\Filament\Support\Fields;
use App\Filament\Support\RichText;
use App\Models\Page;
use App\Support\Localization\Locales;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

class PageForm
{
    public static function configure(Schema $schema, bool $legal = false): Schema
    {
        return $schema
            ->components([
                Section::make($legal ? __('Politika ya da Sözleşme') : __('Sayfa'))
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        Select::make('key')
                            ->label($legal ? __('Metin Anahtarı') : __('Sayfa Anahtarı'))
                            ->options(fn (?Model $record): array => self::keyOptions($record, $legal))
                            ->searchable()
                            ->required()
                            ->unique(Page::class, 'key', ignoreRecord: true)
                            ->disabledOn('edit')
                            ->helperText(__('Mağazadaki sayfanın rota adı; kaydedildikten sonra değişmez.')),
                        Toggle::make('is_published')->label(__('Yayında'))->default(true)->inline(false),
                        Fields::translatableText('title', __('Başlık'), 120, required: true),
                        Fields::translatableText('description', __('Meta Açıklama'), 160),
                        Fields::translatableTextarea('lead', __('Giriş'), 600, 2),
                    ])
                    ->columnSpanFull(),
                Section::make(__('Kısaca'))
                    ->schema(Fields::localeSections(fn (string $locale): array => [
                        ContentFields::iconRows("summary.{$locale}", Fields::localeLabel($locale), 8),
                    ]))
                    ->columnSpanFull(),
                Section::make(__('Metin'))
                    ->description(__('Başlıklar, listeler, tablolar ve bağlantılar. Kaydederken temizlenir; betik, stil ve dış içerik kalkar, başlıklara çapa verilir.'))
                    ->schema(Fields::localeSections(fn (string $locale): array => [
                        ContentFields::body("body.{$locale}", fn (?Model $record): bool => $locale === 'tr' && self::hasText($record)),
                    ]))
                    ->columnSpanFull(),
                Section::make(__('Sürüm'))
                    ->description(__('Sürüm değişince yeni sürüm, tarih ve değişiklik notuyla sürüm geçmişine yazılır.'))
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        TextInput::make('version')
                            ->label(__('Sürüm'))
                            ->required(fn (?Model $record): bool => self::hasText($record))
                            ->default('1.0')
                            ->maxLength(20)
                            ->regex('/^\d+(\.\d+)*$/')
                            ->live(onBlur: true),
                        DatePicker::make('effective_at')
                            ->label(__('Yürürlük Tarihi'))
                            ->native(false)
                            ->displayFormat('d.m.Y')
                            ->default(now()),
                        Fields::translatableText('updated_label', __('Güncelleme Etiketi'), 60),
                        Fields::translatableText('change_note', __('Değişiklik Notu'), 200, required: true)
                            ->visible(fn (Get $get, ?Model $record): bool => $record !== null && (string) $get('version') !== (string) $record->version),
                    ])
                    ->columnSpanFull(),
            ]);
    }

    /**
     * The KVKK application page is a form: it has a title and an introduction
     * but no text and no version, so neither is asked for when it is saved.
     */
    private static function hasText(?Model $record): bool
    {
        return $record?->getAttribute('key') !== 'kvkk-request';
    }

    /**
     * Storefront routes a page text can belong to (Turkish route names of
     * the content controllers), without those that already have one: the
     * legal texts' routes for the policies, the others for the pages (not the
     * service pages, which have their own list).
     *
     * @return array<string, string>
     */
    public static function keyOptions(?Model $record = null, ?bool $legal = null): array
    {
        // A trashed page keeps its key (the unique rule counts it): restore it instead.
        $taken = Page::withTrashed()->pluck('key')->all();
        $options = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            /** @var RoutingRoute $route */
            $name = $route->getName();

            if ($name === null || str_starts_with($name, 'en.') || str_contains($name, '.') || ! str_starts_with($route->getActionName(), 'App\Http\Controllers\Content\\')) {
                continue;
            }

            if (in_array($name, $taken, true) && $name !== $record?->getAttribute('key')) {
                continue;
            }

            if (in_array($name, Page::serviceKeys(), true)) {
                continue;
            }

            if ($legal !== null && in_array($name, Page::legalKeys(), true) !== $legal) {
                continue;
            }

            $options[$name] = $name.': /'.ltrim($route->uri(), '/');
        }

        if ($record !== null) {
            $options[$record->getAttribute('key')] ??= (string) $record->getAttribute('key');
        }

        ksort($options);

        return $options;
    }

    /**
     * The body cleaned per language, the summary without empty rows, the
     * update label written out from the date when left empty, and a new
     * version entered into the history.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function prepare(array $data, ?Page $page = null): array
    {
        if (array_key_exists('body', $data)) {
            $data['body'] = RichText::cleanTranslations((array) $data['body']);
        }

        if (array_key_exists('summary', $data)) {
            $summary = [];

            foreach ((array) $data['summary'] as $locale => $rows) {
                $summary[$locale] = ContentFields::cleanIconRows($rows);
            }

            $data['summary'] = ContentFields::prune($summary);
        }

        $effective = filled($data['effective_at'] ?? null) ? CarbonImmutable::parse($data['effective_at']) : null;
        $dates = $effective !== null ? Locales::each(fn (string $locale): string => date_text($effective, 'long', $locale)) : null;

        if ($dates !== null && ContentFields::blank($data['updated_label'] ?? null)) {
            $data['updated_label'] = $dates;
        }

        $note = ContentFields::prune(array_map(fn (mixed $text): string => trim((string) $text), (array) ($data['change_note'] ?? [])));
        unset($data['change_note']);

        $version = trim((string) ($data['version'] ?? ''));

        if ($version !== '' && ($page === null || $version !== (string) $page->version)) {
            $history = array_values(array_filter(
                (array) ($page?->history ?? []),
                fn (mixed $entry): bool => (string) data_get($entry, 'version') !== $version,
            ));

            $history[] = array_filter([
                'version' => $version,
                'date' => $dates ?? Locales::each(fn (string $locale): string => date_text(now(), 'long', $locale)),
                'note' => $note ?? Locales::each(fn (string $locale): string => $page === null ? __('İlk yayın', [], $locale) : __('Güncellendi', [], $locale)),
            ]);

            $data['history'] = $history;
        }

        return $data;
    }

    /** The anchors of a body's headings, for the "İçindekiler" preview. */
    public static function anchors(?string $html): string
    {
        preg_match_all('/<h([23])[^>]*\sid="([^"]+)"[^>]*>(.*?)<\/h\1>/is', (string) $html, $matches, PREG_SET_ORDER);

        return collect($matches)
            ->map(fn (array $match): string => '#'.$match[2].': '.Str::limit(trim(strip_tags($match[3])), 60))
            ->implode("\n");
    }
}
