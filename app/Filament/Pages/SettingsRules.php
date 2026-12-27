<?php

namespace App\Filament\Pages;

use App\Domain\Settings\ShopSettings;
use App\Filament\Support\Fields;
use BackedEnum;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Ayarlar › Satış Kuralları: the settings "rules" and "channels" over
 * config/shop.php (App\Domain\Settings\ShopSettings). VAT, return and
 * review windows, gift card, wrapping, label, subscription, box set,
 * discovery set, corporate and instalment tables, social and app links,
 * the newsletter sender and team addresses. Amounts are typed in lira and
 * stored in kuruş; an empty field returns the default of config/shop.php.
 */
class SettingsRules extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'rules';

    public static function getNavigationLabel(): string
    {
        return __('Satış Kuralları');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Satış Kuralları Ayarları');
    }

    protected function settingKeys(): array
    {
        return [ShopSettings::RULES, ShopSettings::CHANNELS];
    }

    private static function days(string $name, string $label): TextInput
    {
        return TextInput::make($name)->label($label)->integer()->minValue(1)->maxValue(365)->required();
    }

    private static function count(string $name, string $label, int $max = 1000): TextInput
    {
        return TextInput::make($name)->label($label)->integer()->minValue(1)->maxValue($max)->required();
    }

    private static function percent(string $name, string $label): TextInput
    {
        return TextInput::make($name)->label($label)->numeric()->minValue(0)->maxValue(100)->required();
    }

    protected function components(): array
    {
        return [
            Section::make(__('Vergi, İade ve Değerlendirme'))
                ->description(__('KDV oranı, iade süreleri ve değerlendirme penceresi.'))
                ->columns(['default' => 1, 'md' => 2])
                ->columnSpanFull()
                ->schema([
                    self::percent('rules.vat_rate', __('KDV Oranı (%)')),
                    TimePicker::make('rules.pickup_hour')->label(__('Kargonun Paketleri Aldığı Saat'))->helperText(__('Sipariş iptal sayfası son saat olarak bunu yazar.'))->seconds(false)->required(),
                    self::days('rules.return_days', __('İade Süresi (gün)')),
                    self::days('rules.return_code_days', __('İade Kodu Geçerlilik Süresi (gün)')),
                    self::days('rules.review_days', __('Teslimden Sonra Değerlendirme Süresi (gün)')),
                ]),
            Section::make(__('Hediye Kartı ve Paketleme'))
                ->description(__('Hediye kartı tutarları ile hediye paketi ve kişisel etiket.'))
                ->columns(['default' => 1, 'md' => 3])
                ->columnSpanFull()
                ->schema([
                    Fields::money('rules.gift_card.min', __('Hediye Kartı En Az'))->required(),
                    Fields::money('rules.gift_card.max', __('Hediye Kartı En Çok'))->required(),
                    self::count('rules.gift_card.years', __('Hediye Kartı Geçerlilik (yıl)'), 10),
                    Fields::money('rules.gift_wrap.box_price', __('Hediye Kutusu Ücreti'))->required(),
                    self::count('rules.gift_wrap.note_chars', __('Hediye Notu Karakter Sınırı'), 1000),
                    self::days('rules.gift_wrap.exchange_days', __('Hediye Değişim Süresi (gün)')),
                    Fields::money('rules.label.price', __('Kişisel Etiket Ücreti'))->required(),
                    self::days('rules.label.days', __('Kişisel Etiket Ek Hazırlık (gün)')),
                    self::count('rules.label.chars', __('Etiket Karakter Sınırı'), 200),
                ]),
            Section::make(__('Abonelik, Set ve Keşif'))
                ->description(__('Abonelik indirimi ve aralıkları, kendi setinizi oluşturun indirimi, keşif seti kodu.'))
                ->columns(['default' => 1, 'md' => 3])
                ->columnSpanFull()
                ->schema([
                    self::percent('rules.subscription.discount', __('Abonelik İndirimi (%)')),
                    TagsInput::make('rules.subscription.intervals')
                        ->label(__('Abonelik Aralıkları (ay)'))
                        ->nestedRecursiveRules(['integer', 'min:1', 'max:12'])
                        ->required(),
                    TextInput::make('rules.subscription.default')->label(__('Varsayılan Aralık (ay)'))->integer()->minValue(1)->maxValue(12)->required(),
                    self::count('rules.box_set.size', __('Set İçin Ürün Sayısı'), 12),
                    self::percent('rules.box_set.discount', __('Set İndirimi (%)')),
                    Fields::money('rules.discovery.off', __('Keşif Kodu İndirimi (220 g)'))->required(),
                    Fields::money('rules.discovery.off_large', __('Keşif Kodu İndirimi (450 g)'))->required(),
                    self::days('rules.discovery.days', __('Keşif Kodu Süresi (gün)')),
                ]),
            Section::make(__('Kurumsal Fiyat Listesi'))
                ->description(__('Adet aralığına göre indirim ve hazırlık süresi. Son satırın üst sınırı boş kalabilir.'))
                ->columnSpanFull()
                ->schema([
                    Repeater::make('rules.corporate_tiers')
                        ->hiddenLabel()
                        ->schema([
                            TextInput::make('min')->label(__('En Az'))->integer()->minValue(1)->required(),
                            TextInput::make('max')->label(__('En Çok'))->integer()->minValue(1),
                            self::percent('discount', __('İndirim (%)')),
                            self::days('days', __('Hazırlık (iş günü)')),
                        ])
                        ->table([
                            TableColumn::make(__('En Az'))->markAsRequired(),
                            TableColumn::make(__('En Çok')),
                            TableColumn::make(__('İndirim (%)'))->markAsRequired(),
                            TableColumn::make(__('Hazırlık (iş günü)'))->markAsRequired(),
                        ])
                        ->compact()
                        ->minItems(1)
                        ->addActionLabel(__('Aralık Ekle')),
                ]),
            Section::make(__('Taksit Sayfası'))
                ->description(__('Sayfadaki örnek tutar ve kart programlarının taksit seçenekleri.'))
                ->columnSpanFull()
                ->schema([
                    Fields::money('rules.installments.example', __('Örnek Tutar'))->required(),
                    Repeater::make('rules.installments.programs')
                        ->label(__('Kart Programları'))
                        ->schema([
                            TextInput::make('name')->label(__('Program'))->required()->maxLength(40),
                            TagsInput::make('free')->label(__('Faizsiz Taksit'))->nestedRecursiveRules(['integer', 'min:2', 'max:12']),
                            TagsInput::make('extra')->label(__('Ek Taksit'))->nestedRecursiveRules(['integer', 'min:2', 'max:12']),
                        ])
                        ->table([
                            TableColumn::make(__('Program'))->markAsRequired(),
                            TableColumn::make(__('Faizsiz Taksit')),
                            TableColumn::make(__('Ek Taksit')),
                        ])
                        ->compact()
                        ->addActionLabel(__('Program Ekle')),
                ]),
            Section::make(__('Bağlantılar ve E-posta'))
                ->description(__('Sosyal medya ve uygulama mağazası bağlantıları, bülten gönderen adresi, güvenlik iletişimi ve ekip adresleri. Boş bırakılan alan varsayılana döner.'))
                ->columns(['default' => 1, 'md' => 2])
                ->columnSpanFull()
                ->schema([
                    TextInput::make('channels.apps.ios')->label(__('App Store Bağlantısı'))->url()->maxLength(255),
                    TextInput::make('channels.apps.android')->label(__('Google Play Bağlantısı'))->url()->maxLength(255),
                    TextInput::make('channels.newsletter_from')->label(__('Bülten Gönderen Adresi'))->email()->maxLength(255),
                    TextInput::make('channels.security_contact')->label(__('Güvenlik İletişimi'))->email()->maxLength(255),
                    TagsInput::make('channels.team_emails')
                        ->label(__('Ekip E-postaları'))
                        ->helperText(__('Stok özeti ve yeni form bildirimleri bu adreslere gider.'))
                        ->nestedRecursiveRules(['email'])
                        ->columnSpanFull(),
                    Repeater::make('channels.social')
                        ->label(__('Sosyal Medya'))
                        ->helperText(__('Sosyal medya hesapları kodda sabittir; buradan değiştirilemez.'))
                        ->disabled()
                        ->dehydrated()
                        ->schema([
                            TextInput::make('name')->label(__('Ad'))->required()->maxLength(40),
                            TextInput::make('url')->label(__('Bağlantı'))->url()->required()->maxLength(255),
                        ])
                        ->table([
                            TableColumn::make(__('Ad'))->width('12rem')->markAsRequired(),
                            TableColumn::make(__('Bağlantı'))->markAsRequired(),
                        ])
                        ->compact()
                        ->reorderable()
                        ->addActionLabel(__('Hesap Ekle'))
                        ->columnSpanFull(),
                ]),
        ];
    }

    protected function toForm(string $key, mixed $value): mixed
    {
        $values = [];

        foreach (ShopSettings::SHOP_KEYS[$key] as $field) {
            $values[$field] = config("shop.{$field}");
        }

        if ($key === ShopSettings::RULES) {
            $values['subscription']['intervals'] = array_map('strval', (array) ($values['subscription']['intervals'] ?? []));
            $values['installments']['programs'] = collect((array) ($values['installments']['programs'] ?? []))
                ->map(fn (array $program): array => [
                    'name' => $program['name'],
                    'free' => array_map('strval', (array) ($program['free'] ?? [])),
                    'extra' => array_map('strval', (array) ($program['extra'] ?? [])),
                ])
                ->all();
        }

        if ($key === ShopSettings::CHANNELS) {
            $values['social'] = collect((array) $values['social'])
                ->map(fn (mixed $url, string $name): array => ['name' => $name, 'url' => (string) $url])
                ->values()
                ->all();
            $values['team_emails'] = array_values((array) $values['team_emails']);
        }

        return $values;
    }

    protected function toSetting(string $key, mixed $state): mixed
    {
        $state = (array) $state;

        if ($key === ShopSettings::RULES) {
            $state['vat_rate'] += 0;
            $state['return_days'] = (int) $state['return_days'];
            $state['return_code_days'] = (int) $state['return_code_days'];
            $state['review_days'] = (int) $state['review_days'];
            $state['pickup_hour'] = substr((string) $state['pickup_hour'], 0, 5);
            $state['gift_card'] = array_map(intval(...), $state['gift_card']);
            $state['gift_wrap'] = array_map(intval(...), $state['gift_wrap']);
            $state['label'] = array_map(intval(...), $state['label']);
            $state['box_set'] = ['size' => (int) $state['box_set']['size'], 'discount' => $state['box_set']['discount'] + 0];
            $state['discovery'] = array_map(intval(...), $state['discovery']);
            $state['subscription'] = [
                'discount' => $state['subscription']['discount'] + 0,
                'intervals' => array_values(array_unique(array_map(intval(...), (array) $state['subscription']['intervals']))),
                'default' => (int) $state['subscription']['default'],
            ];
            $state['corporate_tiers'] = collect((array) $state['corporate_tiers'])
                ->map(fn (array $tier): array => [
                    'min' => (int) $tier['min'],
                    'max' => filled($tier['max'] ?? null) ? (int) $tier['max'] : null,
                    'discount' => $tier['discount'] + 0,
                    'days' => (int) $tier['days'],
                ])
                ->sortBy('min')
                ->values()
                ->all();
            $state['installments'] = [
                'example' => (int) $state['installments']['example'],
                'programs' => collect((array) ($state['installments']['programs'] ?? []))
                    ->map(fn (array $program): array => [
                        'name' => trim($program['name']),
                        'free' => array_values(array_map(intval(...), (array) ($program['free'] ?? []))),
                        'extra' => array_values(array_map(intval(...), (array) ($program['extra'] ?? []))),
                    ])
                    ->all(),
            ];

            return $state;
        }

        $apps = array_filter(array_map(fn (mixed $url): string => trim((string) $url), (array) ($state['apps'] ?? [])));

        return array_filter([
            'social' => collect((array) ($state['social'] ?? []))->mapWithKeys(fn (array $link): array => [trim($link['name']) => trim($link['url'])])->all(),
            'apps' => $apps === [] ? null : [...['ios' => '', 'android' => ''], ...$apps],
            'newsletter_from' => filled($state['newsletter_from'] ?? null) ? trim($state['newsletter_from']) : null,
            'security_contact' => filled($state['security_contact'] ?? null) ? trim($state['security_contact']) : null,
            'team_emails' => array_values(array_filter((array) ($state['team_emails'] ?? []))),
        ], fn (mixed $value): bool => $value !== null && $value !== []);
    }
}
