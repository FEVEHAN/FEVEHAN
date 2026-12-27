<?php

namespace App\Filament\Pages;

use App\Domain\Content\Blog\TopicGuides;
use App\Domain\Content\ContactTopics;
use App\Domain\Content\LinkTargets;
use App\Filament\Support\Fields;
use App\Models\BlogCategory;
use App\Support\Localization\Locales;
use BackedEnum;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Ayarlar › Sayfa Listeleri: the lists no single page owns — the contact
 * form's topics and the guide a blog topic links to. Until saved, the pages
 * show the built-in lists, so every form starts from them in both
 * languages; a list saved empty returns to the built-in one.
 */
class SettingsPageLists extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static ?int $navigationSort = 8;

    protected static ?string $slug = 'page-lists';

    public static function getNavigationLabel(): string
    {
        return __('Sayfa Listeleri');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Sayfa Listeleri Ayarları');
    }

    protected function settingKeys(): array
    {
        return [
            ContactTopics::SETTING,
            TopicGuides::SETTING,
        ];
    }

    /** @return list<mixed> */
    private static function linkFields(): array
    {
        return [
            Select::make('route')->label(__('Sayfa'))->options(fn (): array => LinkTargets::options())->searchable()->required()->native(false),
            TextInput::make('anchor')->label(__('Bölüm (#)'))->maxLength(60)->regex('/^[A-Za-z0-9_-]*$/')->helperText(__('Sayfadaki bölümün adı, örneğin sr-ship.')),
        ];
    }

    protected function components(): array
    {
        return [
            Group::make()->columnSpanFull()->schema([
                Section::make(__('İletişim Konuları'))
                    ->description(__('İletişim formundaki konu listesi. Kod, başka sayfaların bağlantısında kullanılır (/iletisim/?topic=return); “other” kodlu konu her zaman en sonda kalır.'))
                    ->columnSpanFull()
                    ->schema([
                        Repeater::make(ContactTopics::SETTING)
                            ->hiddenLabel()
                            ->schema([
                                TextInput::make('code')->label(__('Kod'))->required()->maxLength(30)->regex('/^[a-z0-9_-]+$/')->distinct(),
                                Fields::translatableText('title', __('Konu'), 80, required: true),
                            ])
                            ->itemLabel(fn (array $state): ?string => data_get($state, 'title.tr'))
                            ->reorderable()
                            ->collapsible()
                            ->collapsed()
                            ->defaultItems(0)
                            ->addActionLabel(__('Konu Ekle')),
                    ]),
                Section::make(__('Konu Rehberleri'))
                    ->description(__('Bir blog konusunun yazılarının altında, konunun tamamını anlatan sayfaya verilen bağlantı. Cümledeki <0>…</0> bağlantı olacak metni sarar.'))
                    ->columnSpanFull()
                    ->schema([
                        Repeater::make(TopicGuides::SETTING)
                            ->hiddenLabel()
                            ->schema([
                                TextInput::make('slug')
                                    ->label(__('Blog Kategorisi'))
                                    ->datalist(fn (): array => BlogCategory::query()->get()
                                        ->map(fn (BlogCategory $category): string => (string) $category->translate('slug', 'tr'))
                                        ->all())
                                    ->helperText(__('Konunun Türkçe adres adı, örneğin bakim.'))
                                    ->required()
                                    ->maxLength(80)
                                    ->regex('/^[a-z0-9-]+$/'),
                                ...self::linkFields(),
                                Fields::translatableText('line', __('Cümle'), 200, required: true),
                            ])
                            ->columns(['default' => 1, 'md' => 3])
                            ->itemLabel(fn (array $state): ?string => data_get($state, 'slug'))
                            ->collapsible()
                            ->defaultItems(0)
                            ->addActionLabel(__('Rehber Ekle')),
                    ]),
            ]),
        ];
    }

    /**
     * A Turkish text with its translation in every known language, from the translation files.
     *
     * @param  array<string, mixed>  $replace
     * @return array<string, string>
     */
    private static function both(string $text, array $replace = []): array
    {
        return Locales::each(fn (string $locale): string => __($text, $replace, $locale));
    }

    protected function toForm(string $key, mixed $value): mixed
    {
        $filled = is_array($value) && $value !== [];

        switch ($key) {
            case ContactTopics::SETTING:
                return $filled
                    ? array_map(fn (array $topic): array => ['code' => $topic['code'] ?? '', 'title' => self::textForm($topic['title'] ?? null)], array_values(array_filter($value, 'is_array')))
                    : array_values(array_map(fn (string $title, string $code): array => ['code' => $code, 'title' => self::both($title)], ContactTopics::TOPICS, array_keys(ContactTopics::TOPICS)));

            case TopicGuides::SETTING:
                return $filled
                    ? array_map(fn (array $guide): array => [
                        'slug' => $guide['slug'] ?? null,
                        'route' => $guide['route'] ?? null,
                        'anchor' => $guide['anchor'] ?? null,
                        'line' => self::textForm($guide['line'] ?? null),
                    ], array_values(array_filter($value, 'is_array')))
                    : array_values(array_map(fn (array $guide, string $slug): array => ['slug' => $slug, 'route' => $guide['route'], 'anchor' => null, 'line' => self::both($guide['line'])], TopicGuides::GUIDES, array_keys(TopicGuides::GUIDES)));

        }

        return $value;
    }

    protected function toSetting(string $key, mixed $state): mixed
    {
        $rows = fn (mixed $items): array => array_values(array_filter((array) $items, 'is_array'));

        switch ($key) {
            case ContactTopics::SETTING:
                return array_map(fn (array $topic): array => ['code' => (string) $topic['code'], 'title' => self::text($topic['title'] ?? null)], $rows($state));

            case TopicGuides::SETTING:
                return array_map(fn (array $guide): array => array_filter([
                    'slug' => (string) $guide['slug'],
                    'route' => (string) $guide['route'],
                    'anchor' => trim((string) ($guide['anchor'] ?? '')) ?: null,
                    'line' => self::text($guide['line'] ?? null),
                ], fn (mixed $item): bool => $item !== null), $rows($state));

        }

        return $state;
    }
}
