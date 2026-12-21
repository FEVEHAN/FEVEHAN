<?php

namespace App\Filament\Pages;

use App\Domain\Content\CompanyAddress;
use App\Domain\Settings\ShopSettings;
use App\Filament\Support\Fields;
use App\Support\Localization\Locales;
use BackedEnum;
use Closure;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Ayarlar › Şirket Bilgileri (docs/40-blueprints/settings.md): the
 * settings "company" and "banks" over config/shop.php
 * (App\Domain\Settings\ShopSettings). Every page, e-mail, label and
 * structured data block reads these values. The phone's international
 * form and the WhatsApp link are written from the numbers typed here.
 */
class SettingsCompany extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'company';

    /** The department addresses of config/shop.php › company. */
    private const EMAILS = ['accessibility', 'recall', 'careers', 'wholesale', 'corporate', 'press'];

    public static function getNavigationLabel(): string
    {
        return __('Şirket Bilgileri');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Şirket Bilgileri');
    }

    protected function settingKeys(): array
    {
        return [ShopSettings::COMPANY, ShopSettings::BANKS];
    }

    protected function components(): array
    {
        return [
            Section::make(__('Kimlik ve Sicil'))
                ->description(__('Sayfa altında, Bilgi Toplumu Hizmetleri sayfasında, yasal metinlerde, faturada ve e-postalarda görünür; değişince hepsinde kendiliğinden yenilenir.'))
                ->columns(['default' => 1, 'md' => 2])
                ->columnSpanFull()
                ->schema([
                    TextInput::make('company.legal')->label(__('Ticaret Unvanı'))->required()->maxLength(200),
                    TextInput::make('company.mersis')
                        ->label(__('MERSİS Numarası'))
                        ->required()
                        ->regex('/^\d{16}$/')
                        ->validationMessages(['regex' => __('MERSİS numarası 16 rakamdan oluşur.')]),
                    TextInput::make('company.kep')->label(__('KEP Adresi'))->required()->email()->maxLength(120),
                    TextInput::make('company.vat_id')->label(__('KDV Numarası (uluslararası)'))->maxLength(20)->regex('/^[A-Z]{2}[0-9A-Z]{2,13}$/'),
                    Fields::translatableText('company.tax', __('Vergi Dairesi ve Numarası'), 120, required: true),
                    Fields::translatableText('company.registry', __('Ticaret Sicili'), 160, required: true),
                    Fields::translatableText('company.etbis', __('ETBİS Kaydı'), 120, required: true),
                    Fields::translatableText('company.capital', __('Sermaye'), 120),
                    Fields::translatableText('company.board', __('Yönetim'), 200),
                    TextInput::make('company.founded')->label(__('Kuruluş Yılı'))->integer()->minValue(1900)->maxValue((int) now()->year),
                ]),
            Section::make(__('İletişim'))
                ->description(__('İletişim sayfası, sayfa altı, yasal metinler, e-postalar ve arama motorlarına verilen bilgiler buradan gelir. Formdaki konular Ayarlar › Sayfa Listeleri’ndedir.'))
                ->columns(['default' => 1, 'md' => 2])
                ->columnSpanFull()
                ->schema([
                    TextInput::make('company.address')
                        ->label(__('Merkez Adresi'))
                        ->required()
                        ->maxLength(255)
                        ->regex(CompanyAddress::FORMAT)
                        ->validationMessages(['regex' => __('Adresi “Moda Cad. No.: 1, Kadıköy / İstanbul” biçiminde yazın.')])
                        ->helperText(__('Sokak ve numara, sonra virgül, ilçe / il: “Moda Cad. No.: 1, Kadıköy / İstanbul”.'))
                        ->columnSpanFull(),
                    TextInput::make('company.email')->label(__('E-posta'))->required()->email()->maxLength(120),
                    TextInput::make('company.phone')
                        ->label(__('Telefon'))
                        ->required()
                        ->maxLength(20)
                        ->mutateStateForValidationUsing(fn (?string $state): string => self::e164($state))
                        ->regex('/^\+\d{10,15}$/')
                        ->validationMessages(['regex' => __('Geçerli bir telefon numarası girin.')]),
                    TextInput::make('company.whatsapp')
                        ->label(__('WhatsApp Numarası'))
                        ->required()
                        ->maxLength(20)
                        ->mutateStateForValidationUsing(fn (?string $state): string => self::e164($state))
                        ->regex('/^\+\d{10,15}$/')
                        ->validationMessages(['regex' => __('Geçerli bir telefon numarası girin.')]),
                    self::hours('company.hours', __('Çalışma Saatleri (hafta içi)')),
                    self::hours('company.live_hours', __('Canlı Destek Saatleri (hafta içi)')),
                ]),
            Section::make(__('Bölüm E-postaları'))
                ->columns(['default' => 1, 'md' => 2])
                ->columnSpanFull()
                ->collapsible()
                ->schema([
                    TextInput::make('company.corporate')->label(__('Kurumsal Hediye'))->required()->email()->maxLength(120),
                    TextInput::make('company.wholesale')->label(__('Toptan Satış'))->required()->email()->maxLength(120),
                    TextInput::make('company.careers')->label(__('Kariyer'))->required()->email()->maxLength(120),
                    TextInput::make('company.press')->label(__('Basın'))->required()->email()->maxLength(120),
                    TextInput::make('company.recall')->label(__('Ürün Güvenliği'))->required()->email()->maxLength(120),
                    TextInput::make('company.accessibility')->label(__('Erişilebilirlik'))->required()->email()->maxLength(120),
                ]),
            Section::make(__('Ürün Beyanları'))
                ->description(__('Yalnız bütün ürünler için geçerli ve tedarikçi belgesi elinizde olan beyanı işaretleyin; Malzemelerimiz ve Güvenlik sayfasında görünür.'))
                ->columnSpanFull()
                ->collapsible()
                ->schema([
                    CheckboxList::make('company.claims')
                        ->hiddenLabel()
                        ->options(['vegan' => __('Vegan'), 'phthalate_free' => __('Ftalatsız')]),
                ]),
            Section::make(__('Banka Hesapları'))
                ->description(__('Havale ile ödeyen müşteriye bu hesaplar gösterilir.'))
                ->columnSpanFull()
                ->schema([
                    Repeater::make('banks')
                        ->hiddenLabel()
                        ->schema([
                            TextInput::make('name')->label(__('Banka'))->required()->maxLength(60),
                            TextInput::make('holder')->label(__('Hesap Sahibi'))->required()->maxLength(120),
                            TextInput::make('iban')
                                ->label(__('IBAN'))
                                ->required()
                                ->maxLength(34)
                                ->mask('TR99 9999 9999 9999 9999 9999 99')
                                ->mutateStateForValidationUsing(fn (?string $state): string => self::iban($state))
                                ->regex('/^TR\d{24}$/')
                                ->validationMessages(['regex' => __('IBAN TR ve 24 rakamdan oluşmalı.')]),
                        ])
                        ->table([
                            TableColumn::make(__('Banka'))->markAsRequired(),
                            TableColumn::make(__('Hesap Sahibi'))->markAsRequired(),
                            TableColumn::make(__('IBAN'))->markAsRequired(),
                        ])
                        ->compact()
                        ->minItems(1)
                        ->reorderable()
                        ->addActionLabel(__('Hesap Ekle')),
                ]),
        ];
    }

    protected function toForm(string $key, mixed $value): mixed
    {
        if ($key === ShopSettings::BANKS) {
            return array_values((array) config('shop.banks'));
        }

        $company = (array) config('shop.company');

        foreach (ShopSettings::COMPANY_TEXTS as $field) {
            $turkish = (string) ($company[$field] ?? '');
            $company[$field] = ['tr' => $turkish];

            foreach (Locales::known() as $code) {
                if ($code === Locales::DEFAULT) {
                    continue;
                }

                $default = __($turkish, [], $code);
                $company[$field][$code] = data_get($company, "{$code}.{$field}") ?? ($default !== $turkish ? $default : null);
            }
        }

        $company['whatsapp'] = '+'.preg_replace('/\D+/', '', (string) ($company['whatsapp'] ?? ''));
        unset($company['phone_e164']);

        foreach (Locales::known() as $code) {
            unset($company[$code]);
        }

        return $company;
    }

    protected function toSetting(string $key, mixed $state): mixed
    {
        $state = (array) $state;

        if ($key === ShopSettings::BANKS) {
            return array_values(array_map(fn (array $bank): array => [
                'name' => trim($bank['name']),
                'holder' => trim($bank['holder']),
                'iban' => trim(chunk_split(self::iban($bank['iban']), 4, ' ')),
            ], $state));
        }

        $company = [
            'legal' => trim((string) $state['legal']),
            'mersis' => (string) $state['mersis'],
            'kep' => trim((string) $state['kep']),
            'vat_id' => (string) ($state['vat_id'] ?? ''),
            'founded' => filled($state['founded'] ?? null) ? (int) $state['founded'] : null,
            'address' => trim((string) $state['address']),
            'email' => trim((string) $state['email']),
            'phone' => trim((string) $state['phone']),
            'phone_e164' => self::e164($state['phone']),
            'whatsapp' => 'https://wa.me/'.ltrim(self::e164($state['whatsapp']), '+'),
            'hours' => self::span($state['hours']),
            'live_hours' => self::span($state['live_hours']),
            'claims' => array_values((array) ($state['claims'] ?? [])),
        ];

        foreach (Locales::known() as $code) {
            if ($code !== Locales::DEFAULT) {
                $company[$code] = [];
            }
        }

        foreach (self::EMAILS as $field) {
            $company[$field] = trim((string) $state[$field]);
        }

        foreach (ShopSettings::COMPANY_TEXTS as $field) {
            $company[$field] = trim((string) data_get($state, "{$field}.tr"));

            foreach (Locales::known() as $code) {
                if ($code !== Locales::DEFAULT) {
                    $company[$code][$field] = trim((string) data_get($state, "{$field}.{$code}"));
                }
            }
        }

        foreach (Locales::known() as $code) {
            if ($code !== Locales::DEFAULT) {
                $company[$code] = array_filter($company[$code], fn (string $text): bool => $text !== '');
            }
        }

        return $company;
    }

    /** Applied at once, so the page that shows the saved values reads them. */
    protected function afterSave(): void
    {
        ShopSettings::apply();
    }

    private static function hours(string $name, string $label): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->required()
            ->maxLength(20)
            ->placeholder('09:00–18:00')
            ->regex('/^([01]\d|2[0-3])[.:][0-5]\d\s*[–-]\s*([01]\d|2[0-3])[.:][0-5]\d$/u')
            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                $times = explode('–', self::span((string) $value));

                if (count($times) === 2 && $times[1] <= $times[0]) {
                    $fail(__('Bitiş saati başlangıçtan sonra olmalı.'));
                }
            })
            ->validationMessages(['regex' => __('Saatleri “09:00–18:00” biçiminde yazın.')]);
    }

    /** "09.00 - 18.00" → "09:00–18:00", the shop's way of writing it. */
    private static function span(?string $hours): string
    {
        return (string) preg_replace('/\s*[–-]\s*/u', '–', str_replace('.', ':', trim((string) $hours)));
    }

    /** "0850 000 00 00" → "+908500000000"; a number that starts with + keeps its country. */
    private static function e164(?string $phone): string
    {
        $digits = (string) preg_replace('/\D+/', '', (string) $phone);

        return match (true) {
            str_starts_with(trim((string) $phone), '+') => '+'.$digits,
            str_starts_with($digits, '00') => '+'.substr($digits, 2),
            str_starts_with($digits, '0') => '+90'.substr($digits, 1),
            strlen($digits) === 10 => '+90'.$digits,
            default => '+'.$digits,
        };
    }

    /** "tr00 0000 …" → "TR000000…". */
    private static function iban(?string $iban): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', (string) $iban));
    }
}
