<?php

namespace App\Filament\Pages;

use App\Domain\Media\ImageVariants;
use App\Domain\Settings\ShopSettings;
use App\Filament\Support\Fields;
use BackedEnum;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Ayarlar › Marka ve Bölge: the settings "identity" and "regional" over
 * config/shop.php (App\Domain\Settings\ShopSettings). The shop's name and
 * logo (decision 0123: the name in type until a logo is uploaded), the
 * currencies shown approximately and the phone countries of the forms.
 * Logo files are stored on the public disk; the setting keeps their
 * address. An empty field returns the default.
 */
class SettingsBrand extends SettingsPage
{
    /** The logo's address fields, in the order the page shows them. */
    private const LOGO_FILES = ['src', 'inverse', 'email', 'email_inverse'];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'brand';

    public static function getNavigationLabel(): string
    {
        return __('Marka ve Bölge');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Marka ve Bölge Ayarları');
    }

    protected function settingKeys(): array
    {
        return [ShopSettings::IDENTITY, ShopSettings::REGIONAL];
    }

    private static function logoFile(string $name, string $label, string $help, bool $png = false): FileUpload
    {
        return FileUpload::make($name)
            ->label($label)
            ->disk(ImageVariants::DISK)
            ->directory('brand')
            ->acceptedFileTypes($png ? ['image/png'] : ['image/svg+xml', 'image/png', 'image/webp'])
            ->maxSize(2048)
            ->preventFilePathTampering(allowFilePathUsing: Fields::savedInSetting('identity'))
            ->helperText($help);
    }

    /** @return list<TextInput> */
    private static function dialFields(): array
    {
        return [
            TextInput::make('country')->label(__('Ülke Kodu'))->required()->length(2)->regex('/^[A-Z]{2}$/')->distinct(),
            TextInput::make('dial')->label(__('Arama Kodu'))->required()->regex('/^\+\d{1,4}$/')->maxLength(5),
        ];
    }

    protected function components(): array
    {
        return [
            Section::make(__('Marka'))
                ->description(__('Başlıkta, altbilgide, e-postalarda ve yönetim panelinde görünen ad. Logo yüklenene kadar ad yazı olarak gösterilir.'))
                ->columns(['default' => 1, 'md' => 2])
                ->columnSpanFull()
                ->schema([
                    TextInput::make('identity.brand')->label(__('Marka Adı'))->helperText(__('Marka adı kodda sabittir: FEVEHAN.'))->disabled()->dehydrated()->required()->maxLength(60)->columnSpanFull(),
                    self::logoFile('identity.logo.src', __('Logo'), __('SVG ya da PNG; açık zemin için.')),
                    self::logoFile('identity.logo.inverse', __('Açık Renkli Logo'), __('Koyu zemin için; boşsa logo kullanılır.')),
                    TextInput::make('identity.logo.width')->label(__('Logo Genişliği (px)'))->integer()->minValue(16)->maxValue(600),
                    TextInput::make('identity.logo.height')->label(__('Logo Yüksekliği (px)'))->integer()->minValue(8)->maxValue(300),
                    self::logoFile('identity.logo.email', __('E-posta Logosu'), __('PNG; e-posta uygulamaları SVG göstermez.'), true),
                    self::logoFile('identity.logo.email_inverse', __('E-posta Açık Renkli Logo'), __('PNG; hediye kartı e-postası için.'), true),
                ]),
            Section::make(__('Para Birimleri'))
                ->description(__('Yaklaşık gösterilen para birimleri. Kapattığınız para birimi dil ve para birimi penceresinden kalkar. Ödeme her zaman Türk lirasıyla alınır; Türk lirası listede kalmalı ve açık olmalıdır.'))
                ->columnSpanFull()
                ->schema([
                    Repeater::make('regional.currencies')
                        ->hiddenLabel()
                        ->schema([
                            TextInput::make('code')->label(__('Kod'))->required()->length(3)->regex('/^[A-Z]{3}$/')->distinct(),
                            TextInput::make('label')->label(__('Görünen'))->required()->maxLength(20),
                            TextInput::make('name')->label(__('Ad'))->required()->maxLength(40),
                            Toggle::make('active')->label(__('Açık'))->default(true)->inline(false),
                        ])
                        ->table([
                            TableColumn::make(__('Kod'))->width('8rem')->markAsRequired(),
                            TableColumn::make(__('Görünen'))->markAsRequired(),
                            TableColumn::make(__('Ad'))->markAsRequired(),
                            TableColumn::make(__('Açık'))->width('6rem'),
                        ])
                        ->compact()
                        ->minItems(1)
                        ->rule(fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                            if (! in_array('TRY', array_column((array) $value, 'code'), true)) {
                                $fail(__('Türk lirası (TRY) listede olmalıdır.'));
                            }
                        })
                        ->reorderable()
                        ->addActionLabel(__('Para Birimi Ekle')),
                ]),
            Section::make(__('Telefon Ülkeleri'))
                ->description(__('Telefon alanlarında bayrakla seçilen ülkeler. Öne çıkanlar listenin başında, diğerleri altında gösterilir.'))
                ->columnSpanFull()
                ->schema([
                    Repeater::make('regional.phone_countries')
                        ->label(__('Öne Çıkanlar'))
                        ->schema(self::dialFields())
                        ->table([TableColumn::make(__('Ülke Kodu'))->markAsRequired(), TableColumn::make(__('Arama Kodu'))->markAsRequired()])
                        ->compact()
                        ->minItems(1)
                        ->reorderable()
                        ->addActionLabel(__('Ülke Ekle')),
                    Repeater::make('regional.phone_countries_more')
                        ->label(__('Diğer Ülkeler'))
                        ->schema(self::dialFields())
                        ->table([TableColumn::make(__('Ülke Kodu'))->markAsRequired(), TableColumn::make(__('Arama Kodu'))->markAsRequired()])
                        ->compact()
                        ->reorderable()
                        ->addActionLabel(__('Ülke Ekle')),
                ]),
        ];
    }

    protected function toForm(string $key, mixed $value): mixed
    {
        if ($key === ShopSettings::IDENTITY) {
            $logo = (array) config('shop.logo');

            return [
                'brand' => (string) config('shop.brand'),
                'logo' => [
                    ...array_map(fn (string $name): ?string => self::pathOf($logo[$name] ?? null), array_combine(self::LOGO_FILES, self::LOGO_FILES)),
                    'width' => $logo['width'] ?? null,
                    'height' => $logo['height'] ?? null,
                ],
            ];
        }

        $rows = fn (mixed $dials): array => collect((array) $dials)
            ->map(fn (mixed $dial, string $country): array => ['country' => $country, 'dial' => (string) $dial])
            ->values()
            ->all();

        return [
            'currencies' => collect(ShopSettings::allCurrencies())
                ->map(fn (array $currency, string $code): array => ['code' => $code, 'label' => (string) $currency['label'], 'name' => (string) $currency['name'], 'active' => $code === 'TRY' || ($currency['active'] ?? true) !== false])
                ->values()
                ->all(),
            'phone_countries' => $rows(config('shop.phone_countries')),
            'phone_countries_more' => $rows(config('shop.phone_countries_more')),
        ];
    }

    protected function toSetting(string $key, mixed $state): mixed
    {
        $state = (array) $state;

        if ($key === ShopSettings::IDENTITY) {
            $logo = (array) ($state['logo'] ?? []);
            $files = array_filter(array_map(fn (string $name): ?string => self::urlOf($logo[$name] ?? null), array_combine(self::LOGO_FILES, self::LOGO_FILES)));

            return array_filter([
                'brand' => trim((string) $state['brand']),
                'logo' => isset($files['src']) ? [
                    ...$files,
                    'inverse' => $files['inverse'] ?? $files['src'],
                    'width' => (int) ($logo['width'] ?: 120),
                    'height' => (int) ($logo['height'] ?: 32),
                ] : null,
            ], fn (mixed $value): bool => $value !== null && $value !== '');
        }

        $dials = fn (mixed $rows): array => collect((array) $rows)
            ->mapWithKeys(fn (array $row): array => [(string) $row['country'] => (string) $row['dial']])
            ->all();

        return [
            'currencies' => collect((array) $state['currencies'])
                ->mapWithKeys(fn (array $currency): array => [(string) $currency['code'] => ['label' => trim($currency['label']), 'name' => trim($currency['name']), 'active' => $currency['code'] === 'TRY' || (bool) ($currency['active'] ?? true)]])
                ->all(),
            'phone_countries' => $dials($state['phone_countries'] ?? []),
            'phone_countries_more' => $dials($state['phone_countries_more'] ?? []),
        ];
    }

    /** A stored address as the upload's path on the disk; null for a file the page did not store. */
    private static function pathOf(mixed $url): ?string
    {
        $prefix = parse_url(Storage::disk(ImageVariants::DISK)->url(''), PHP_URL_PATH) ?: '/storage/';

        return is_string($url) && Str::startsWith($url, $prefix) ? Str::after($url, $prefix) : null;
    }

    /** An upload's path as the address the pages use. */
    private static function urlOf(mixed $path): ?string
    {
        return is_string($path) && $path !== '' ? Storage::disk(ImageVariants::DISK)->url($path) : null;
    }
}
