<?php

namespace App\Filament\Pages;

use App\Domain\Settings\ShopSettings;
use App\Filament\Support\Fields;
use BackedEnum;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Ayarlar › Puan Programı (docs/40-blueprints/settings.md): the setting
 * "loyalty" over config/loyalty.php (docs/30-operations/50-loyalty.md),
 * key by key; amounts in lira, stored in kuruş.
 */
class SettingsLoyalty extends SettingsPage
{
    /** Whole-number keys: label, lowest, highest. */
    private const NUMBERS = [
        'earning' => [
            'welcome' => ['İlk sipariş hoş geldin puanı', 0, 100000],
            'referral' => ['Davet puanı', 0, 100000],
            'referral_yearly_cap' => ['Yılda en çok ödüllendirilen davet', 0, 1000],
            'container' => ['Geri gönderilen her boş kap için puan', 0, 100000],
            'review_points' => ['Değerlendirme puanı', 0, 100000],
            'review_photo_points' => ['Fotoğraflı değerlendirme puanı', 0, 100000],
            'review_monthly_cap' => ['Ayda en çok ödüllendirilen değerlendirme', 0, 100],
            'review_coupon_percent' => ['Değerlendirme kuponu (%)', 0, 100],
            'review_coupon_days' => ['Değerlendirme kuponunun süresi (gün)', 1, 365],
        ],
        'spending' => [
            'min_redeem' => ['Bir siparişte en az kullanılacak puan', 0, 1000000],
            'reservation_minutes' => ['Sepette ayrılan puanın süresi (dakika)', 1, 1440],
        ],
        'periods' => [
            'expiry_months' => ['Puanın geçerlilik süresi (ay)', 1, 120],
            'expiry_notice_days' => ['Süre dolmadan bildirim (gün önce)', 1, 365],
            'return_window_days' => ['Siparişin kesinleşmesi (teslimden gün sonra)', 0, 90],
            'guest_claim_days' => ['Hesapsız siparişi sahiplenme süresi (gün)', 0, 365],
            'refund_grace_days' => ['İadede geri dönen puana ek süre (gün)', 0, 365],
            'tier_window_months' => ['Seviye harcaması (son kaç ay)', 1, 36],
            'early_access_hours' => ['Altın seviyede erken erişim (saat)', 0, 720],
        ],
    ];

    /** Amounts in kuruş: label. */
    private const AMOUNTS = [
        'point_value' => 'Bir puanın değeri',
        'referral_friend_discount' => 'Davet edilen arkadaşa indirim',
        'review_coupon_min' => 'Değerlendirme kuponunun en düşük sepeti',
    ];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'loyalty';

    public static function getNavigationLabel(): string
    {
        return __('Puan Programı');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Puan Programı Ayarları');
    }

    protected function settingKeys(): array
    {
        return [ShopSettings::LOYALTY];
    }

    protected function components(): array
    {
        $numbers = fn (string $group): array => array_map(
            fn (string $key, array $field): TextInput => TextInput::make("loyalty.{$key}")
                ->label(__($field[0]))
                ->integer()
                ->minValue($field[1])
                ->maxValue($field[2])
                ->required(),
            array_keys(self::NUMBERS[$group]),
            self::NUMBERS[$group],
        );

        return [
            Section::make(__('Puan ve Kullanım'))
                ->description(__('Kurallar değişince önce docs/30-operations/50-loyalty.md güncellenir; sayfalardaki sayılar buradan okunur.'))
                ->columns(['default' => 1, 'md' => 3])
                ->columnSpanFull()
                ->schema([
                    Fields::money('loyalty.point_value', __(self::AMOUNTS['point_value']))->required(),
                    TextInput::make('loyalty.max_redeem_share')
                        ->label(__('Puanla ödenebilecek en çok pay (%)'))
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(100)
                        ->required(),
                    ...$numbers('spending'),
                ]),
            Section::make(__('Kazanım'))
                ->columns(['default' => 1, 'md' => 3])
                ->columnSpanFull()
                ->schema([
                    ...$numbers('earning'),
                    Fields::money('loyalty.referral_friend_discount', __(self::AMOUNTS['referral_friend_discount']))->required(),
                    Fields::money('loyalty.review_coupon_min', __(self::AMOUNTS['review_coupon_min']))->required(),
                ]),
            Section::make(__('Süreler'))
                ->columns(['default' => 1, 'md' => 3])
                ->columnSpanFull()
                ->schema($numbers('periods')),
            Section::make(__('Seviyeler'))
                ->columnSpanFull()
                ->schema([
                    Repeater::make('loyalty.tiers')
                        ->hiddenLabel()
                        ->schema([
                            Hidden::make('key'),
                            TextInput::make('name')->label(__('Seviye Adı'))->required()->maxLength(30),
                            Fields::money('threshold', __('Son dönem harcaması (en az)'))->required(),
                            TextInput::make('rate')->label(__('Her 10 TL’ye puan'))->numeric()->minValue(0)->maxValue(10)->required(),
                            TextInput::make('birthday')->label(__('Doğum günü puanı'))->integer()->minValue(0)->maxValue(100000)->required(),
                            Toggle::make('free_shipping')->label(__('Her siparişte ücretsiz kargo'))->inline(false),
                            Textarea::make('benefits')
                                ->label(__('Ayrıcalıklar'))
                                ->helperText(__('Her satıra bir ayrıcalık.'))
                                ->rows(3)
                                ->columnSpanFull(),
                        ])
                        ->columns(['default' => 1, 'md' => 5])
                        ->itemLabel(fn (array $state): ?string => $state['name'] ?? null)
                        ->addable(false)
                        ->deletable(false)
                        ->reorderable(false),
                ]),
        ];
    }

    protected function toForm(string $key, mixed $value): mixed
    {
        $loyalty = (array) config('loyalty');
        $loyalty['max_redeem_share'] = round(((float) $loyalty['max_redeem_share']) * 100, 2);
        $loyalty['tiers'] = collect((array) $loyalty['tiers'])
            ->map(fn (array $tier, string $tierKey): array => [
                ...$tier,
                'key' => $tierKey,
                'benefits' => implode("\n", (array) ($tier['benefits'] ?? [])),
            ])
            ->values()
            ->all();

        return $loyalty;
    }

    protected function toSetting(string $key, mixed $state): mixed
    {
        $state = (array) $state;
        $values = [];

        foreach (self::NUMBERS as $fields) {
            foreach (array_keys($fields) as $field) {
                $values[$field] = (int) $state[$field];
            }
        }

        foreach (array_keys(self::AMOUNTS) as $field) {
            $values[$field] = (int) $state[$field];
        }

        $values['max_redeem_share'] = round(((float) $state['max_redeem_share']) / 100, 4);
        $values['tiers'] = collect((array) $state['tiers'])
            ->filter(fn (array $tier): bool => array_key_exists((string) ($tier['key'] ?? ''), (array) ShopSettings::default('loyalty.tiers')))
            ->mapWithKeys(fn (array $tier): array => [$tier['key'] => [
                'name' => trim((string) $tier['name']),
                'threshold' => (int) $tier['threshold'],
                'rate' => (float) $tier['rate'],
                'birthday' => (int) $tier['birthday'],
                'free_shipping' => (bool) $tier['free_shipping'],
                'benefits' => array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $tier['benefits']) ?: []), 'strlen')),
            ]])
            ->all();

        return $values;
    }
}
