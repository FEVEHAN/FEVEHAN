<?php

namespace App\Filament\Pages;

use App\Domain\Content\LanguagePack;
use App\Support\Format;
use App\Support\Localization\Locales;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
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

    /**
     * “Hazır Çevirileri Yükle”: the ready translations of the stored content
     * (App\Domain\Content\LanguagePack) for the languages that have a pack.
     * Only empty fields are written, so it may be run again after new
     * content arrives; what the staff wrote in a language is never touched.
     *
     * @return list<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('importPacks')
                ->label(__('Hazır Çevirileri Yükle'))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->visible(fn (): bool => LanguagePack::available() !== [])
                ->schema([
                    CheckboxList::make('codes')
                        ->label(__('Diller'))
                        ->options(fn (): array => collect(LanguagePack::available())->mapWithKeys(fn (string $code): array => [$code => Locales::turkishName($code)])->all())
                        ->default(fn (): array => LanguagePack::available())
                        ->required(),
                ])
                ->modalHeading(__('Hazır Çevirileri Yükle'))
                ->modalDescription(__('Sayfaların, yasal metinlerin, kategorilerin, ürünlerin ve kampanyaların hazır çevirileri seçtiğiniz dillerin boş alanlarına yazılır. Dolu alanlara dokunulmaz; Türkçesi sonradan değişmiş bir metin atlanır, onu kaydın kendi formundan çevirirsiniz.'))
                ->modalSubmitActionLabel(__('Yükle'))
                ->action(function (array $data): void {
                    abort_unless(static::canAccess(), 403);

                    $lines = [];
                    $failed = [];

                    foreach (array_intersect((array) ($data['codes'] ?? []), LanguagePack::available()) as $code) {
                        $result = LanguagePack::import($code);
                        $lines[] = __(':language: :filled alan yazıldı, :kept alan zaten doluydu.', [
                            'language' => Locales::turkishName($code),
                            'filled' => Format::number($result['filled']),
                            'kept' => Format::number($result['kept']),
                        ]);
                        $failed = [...$failed, ...$result['failed']];
                    }

                    Notification::make()->success()->title(__('Hazır Çeviriler Yüklendi'))->body(implode(' ', $lines))->send();

                    if ($failed !== []) {
                        Notification::make()->warning()->persistent()->title(__('Yazılamayan Kayıtlar'))->body(implode(' ', array_slice($failed, 0, 5)))->send();
                    }
                }),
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
     * addresses exist (they answer 404 until the language is on). The
     * service worker and the manifests follow the languages by themselves
     * (App\Domain\Seo\WebApp): no file of the site is rewritten here.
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
        } catch (Throwable $exception) {
            report($exception);

            Notification::make()->warning()->title(__('Yeni dilin adresleri için sunucuda “php artisan route:clear” çalıştırın.'))->send();
        }
    }
}
