<?php

namespace App\Filament\Pages;

use App\Support\Localization\Locales;
use BackedEnum;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Artisan;
use Throwable;

/**
 * Ayarlar › Diller: the languages of the shop (setting "languages" over
 * config/shop.php › languages). A language that is on has its whole site
 * (pages, sitemap, hreflang, feeds, llms.txt, robots.txt, the language
 * menu, the panel's fields); a language that is off leaves no trace and
 * its addresses answer 404, while its texts stay stored. A new language
 * is a row with its two-letter code: its addresses are /<kod>/…, and what
 * is not translated yet shows in Turkish (Ayarlar › Çeviriler).
 * Turkish is the source language and is always on.
 */
class SettingsLanguages extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLanguage;

    protected static ?int $navigationSort = 11;

    protected static ?string $slug = 'languages';

    public static function getNavigationLabel(): string
    {
        return __('Diller');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Dil Ayarları');
    }

    protected function settingKeys(): array
    {
        return ['languages'];
    }

    protected function components(): array
    {
        return [
            Section::make(__('Diller'))
                ->description(__('Açık dilin sayfaları, site haritası, akışları ve yönetim alanları Türkçe gibi çalışır. Kapattığınız dilden hiçbir iz kalmaz; adresleri bulunamadı yanıtı verir, yazdığınız çeviriler saklanır. Türkçe kaynak dildir ve her zaman açıktır.'))
                ->columnSpanFull()
                ->schema([
                    Repeater::make('languages')
                        ->hiddenLabel()
                        ->schema([
                            TextInput::make('code')
                                ->label(__('Kod'))
                                ->required()
                                ->regex('/^[a-z]{2,3}$/')
                                ->validationMessages(['regex' => __('Dil kodu iki ya da üç küçük harftir; örneğin de, fr, ar.')])
                                ->distinct()
                                ->disabled(fn (?string $state): bool => filled($state) && in_array($state, self::savedCodes(), true))
                                ->dehydrated(),
                            TextInput::make('name')->label(__('Dilin Adı'))->required()->maxLength(40)->helperText(__('Kendi dilinde yazılır; örneğin Deutsch.')),
                            TextInput::make('region')->label(__('Bölge'))->maxLength(60),
                            Toggle::make('active')
                                ->label(__('Açık'))
                                ->default(false)
                                ->inline(false)
                                ->disabled(fn (Get $get): bool => $get('code') === Locales::DEFAULT)
                                ->dehydrated(),
                        ])
                        ->table([
                            TableColumn::make(__('Kod'))->width('8rem')->markAsRequired(),
                            TableColumn::make(__('Dilin Adı'))->markAsRequired(),
                            TableColumn::make(__('Bölge')),
                            TableColumn::make(__('Açık'))->width('6rem'),
                        ])
                        ->compact()
                        ->deletable(false)
                        ->reorderable(false)
                        ->addActionLabel(__('Dil Ekle'))
                        ->defaultItems(0),
                ]),
        ];
    }

    /** @return list<string> */
    private static function savedCodes(): array
    {
        return array_keys(Locales::registry());
    }

    protected function toForm(string $key, mixed $value): mixed
    {
        return collect(Locales::registry())
            ->map(fn (array $language, string $code): array => ['code' => $code, ...$language])
            ->values()
            ->all();
    }

    protected function toSetting(string $key, mixed $state): mixed
    {
        $languages = [];

        foreach ((array) $state as $row) {
            $code = (string) ($row['code'] ?? '');

            if ($code === '') {
                continue;
            }

            $languages[$code] = [
                'name' => trim((string) $row['name']),
                'region' => trim((string) ($row['region'] ?? '')),
                'active' => $code === Locales::DEFAULT || (bool) ($row['active'] ?? false),
            ];
        }

        $languages[Locales::DEFAULT]['active'] = true;

        return $languages;
    }

    /**
     * A new language needs its routes: the route cache is rebuilt so the
     * addresses exist (they answer 404 until the language is on).
     */
    protected function afterSave(): void
    {
        Locales::refresh();

        try {
            $cached = app()->routesAreCached();
            Artisan::call('route:clear');

            if ($cached) {
                Artisan::call('route:cache');
            }

            /* The service worker, the offline pages and the manifests follow the languages that are on. */
            if (! app()->runningUnitTests() && is_file(public_path('build/manifest.json'))) {
                Artisan::call('pwa:build');
            }
        } catch (Throwable $exception) {
            report($exception);

            Notification::make()->warning()->title(__('Yeni dilin adresleri için sunucuda “php artisan route:clear” çalıştırın.'))->send();
        }
    }
}
