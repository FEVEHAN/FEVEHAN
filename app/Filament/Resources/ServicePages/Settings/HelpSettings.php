<?php

namespace App\Filament\Resources\ServicePages\Settings;

use App\Domain\Content\HelpLists;
use App\Domain\Content\LinkTargets;
use App\Domain\Content\Pages\HelpPage;
use App\Filament\Pages\SettingsPage;
use App\Filament\Support\Fields;
use App\Support\Localization\Locales;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;

/**
 * İçerik › Yardım Merkezi: the frequent searches, quick cards and topic
 * links (setting "help_center"). Until saved, the page shows HelpLists.
 */
final class HelpSettings
{
    private const ICONS = ['truck', 'return', 'wallet', 'message', 'card', 'user', 'gift', 'refresh', 'flame', 'shield', 'help', 'leaf', 'award', 'device'];

    public static function component(): Section
    {
        return Section::make(__('Yardım Merkezi'))
            ->description(__('Yardım merkezindeki sık aramalar, hızlı kartlar ve konu bağlantıları. İade kartının metnindeki gün sayısı kaydettiğiniz anda yazılır; sonradan değişirse metni de güncelleyin.'))
            ->columnSpanFull()
            ->schema([
                Repeater::make(HelpPage::SETTING.'.searches')
                    ->label(__('Sık Aramalar'))
                    ->schema([Fields::translatableText('text', __('Arama'), 40, required: true)])
                    ->itemLabel(fn (array $state): ?string => data_get($state, 'text.tr'))
                    ->reorderable()
                    ->collapsible()
                    ->defaultItems(0)
                    ->addActionLabel(__('Arama Ekle')),
                Repeater::make(HelpPage::SETTING.'.quick')
                    ->label(__('Hızlı Kartlar'))
                    ->schema([
                        Select::make('icon')->label(__('Simge'))->options(array_combine(self::ICONS, self::ICONS))->required()->native(false),
                        ...self::linkFields(),
                        Fields::translatableText('title', __('Başlık'), 60, required: true),
                        Fields::translatableText('text', __('Açıklama'), 120, required: true),
                    ])
                    ->columns(['default' => 1, 'md' => 3])
                    ->itemLabel(fn (array $state): ?string => data_get($state, 'title.tr'))
                    ->reorderable()
                    ->collapsible()
                    ->collapsed()
                    ->defaultItems(0)
                    ->addActionLabel(__('Kart Ekle')),
                Repeater::make(HelpPage::SETTING.'.topics')
                    ->label(__('Konular'))
                    ->schema([
                        Select::make('icon')->label(__('Simge'))->options(array_combine(self::ICONS, self::ICONS))->required()->native(false),
                        Fields::translatableText('title', __('Konu'), 60, required: true),
                        Repeater::make('links')
                            ->label(__('Bağlantılar'))
                            ->schema([
                                ...self::linkFields(),
                                Fields::translatableText('title', __('Bağlantı Metni'), 80, required: true),
                            ])
                            ->columns(['default' => 1, 'md' => 3])
                            ->itemLabel(fn (array $state): ?string => data_get($state, 'title.tr'))
                            ->reorderable()
                            ->collapsible()
                            ->collapsed()
                            ->minItems(1)
                            ->addActionLabel(__('Bağlantı Ekle'))
                            ->columnSpanFull(),
                    ])
                    ->columns(['default' => 1, 'md' => 2])
                    ->itemLabel(fn (array $state): ?string => data_get($state, 'title.tr'))
                    ->reorderable()
                    ->collapsible()
                    ->collapsed()
                    ->defaultItems(0)
                    ->addActionLabel(__('Konu Ekle')),
            ]);
    }

    /** @return array<string, list<array<string, mixed>>> */
    public static function form(mixed $value): array
    {
        $stored = is_array($value) ? $value : [];
        $days = (int) config('shop.return_days');
        $quick = fn (array $card): array => ['icon' => $card[0], 'title' => self::both($card[1]), 'text' => self::both($card[2], ['days' => $days]), 'route' => $card[3], 'anchor' => null];

        return [
            'searches' => filled($stored['searches'] ?? null)
                ? array_map(fn (array $search): array => ['text' => SettingsPage::textForm($search['text'] ?? null)], array_values(array_filter($stored['searches'], 'is_array')))
                : array_map(fn (string $text): array => ['text' => self::both($text)], HelpLists::searches()),
            'quick' => filled($stored['quick'] ?? null)
                ? array_map(fn (array $card): array => [
                    'icon' => $card['icon'] ?? 'message',
                    'route' => $card['route'] ?? null,
                    'anchor' => $card['anchor'] ?? null,
                    'title' => SettingsPage::textForm($card['title'] ?? null),
                    'text' => SettingsPage::textForm($card['text'] ?? null),
                ], array_values(array_filter($stored['quick'], 'is_array')))
                : array_map($quick, HelpLists::quick()),
            'topics' => filled($stored['topics'] ?? null)
                ? array_map(fn (array $topic): array => [
                    'icon' => $topic['icon'] ?? 'help',
                    'title' => SettingsPage::textForm($topic['title'] ?? null),
                    'links' => array_map(fn (array $link): array => [
                        'route' => $link['route'] ?? null,
                        'anchor' => $link['anchor'] ?? null,
                        'title' => SettingsPage::textForm($link['title'] ?? null),
                    ], array_values(array_filter((array) ($topic['links'] ?? []), 'is_array'))),
                ], array_values(array_filter($stored['topics'], 'is_array')))
                : self::builtInTopics(),
        ];
    }

    /** @return array<string, list<array<string, mixed>>> */
    public static function setting(mixed $state): array
    {
        $rows = fn (mixed $items): array => array_values(array_filter((array) $items, 'is_array'));

        $state = (array) $state;
        $link = fn (array $item): array => ['route' => (string) $item['route'], 'anchor' => trim((string) ($item['anchor'] ?? '')) ?: null];

        return array_filter([
            'searches' => array_map(fn (array $search): array => ['text' => SettingsPage::text($search['text'] ?? null)], $rows($state['searches'] ?? [])),
            'quick' => array_map(fn (array $card): array => array_filter([
                'icon' => (string) $card['icon'],
                ...$link($card),
                'title' => SettingsPage::text($card['title'] ?? null),
                'text' => SettingsPage::text($card['text'] ?? null),
            ], fn (mixed $item): bool => $item !== null), $rows($state['quick'] ?? [])),
            'topics' => array_map(fn (array $topic): array => [
                'icon' => (string) $topic['icon'],
                'title' => SettingsPage::text($topic['title'] ?? null),
                'links' => array_map(fn (array $item): array => array_filter([
                    ...$link($item),
                    'title' => SettingsPage::text($item['title'] ?? null),
                ], fn (mixed $part): bool => $part !== null), $rows($topic['links'] ?? [])),
            ], $rows($state['topics'] ?? [])),
        ], fn (array $list): bool => $list !== []);
    }

    /** @return list<mixed> */
    private static function linkFields(): array
    {
        return [
            Select::make('route')->label(__('Sayfa'))->options(fn (): array => LinkTargets::options())->searchable()->required()->native(false),
            TextInput::make('anchor')->label(__('Bölüm (#)'))->maxLength(60)->regex('/^[A-Za-z0-9_-]*$/')->helperText(__('Sayfadaki bölümün adı, örneğin sr-ship.')),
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

    /** @return list<array<string, mixed>> */
    private static function builtInTopics(): array
    {
        return array_map(fn (array $topic): array => [
            'icon' => $topic[0],
            'title' => self::both($topic[1]),
            'links' => array_map(fn (array $link): array => ['title' => self::both($link[0]), 'route' => $link[1], 'anchor' => $link[2] ?? ''], $topic[2]),
        ], HelpLists::topics());
    }
}
