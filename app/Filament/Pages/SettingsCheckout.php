<?php

namespace App\Filament\Pages;

use App\Domain\Settings\ShopSettings;
use App\Filament\Support\Fields;
use App\Models\City;
use BackedEnum;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Ayarlar › Teslimat ve Taksit: the setting "checkout" over
 * config/payments.php (App\Domain\Settings\ShopSettings::PAYMENTS_KEYS).
 * The smallest instalment, the plans and their interest, the delivery day
 * picker, the carriers' transit days and surcharge, the provinces with
 * extra days, the pick-up points and the wallet buttons. The provider keys
 * and the gateway stay in the environment. Amounts are typed in lira and
 * stored in kuruş; an empty section returns the defaults.
 */
class SettingsCheckout extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'checkout';

    public static function getNavigationLabel(): string
    {
        return __('Teslimat ve Taksit');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Teslimat ve Taksit Ayarları');
    }

    protected function settingKeys(): array
    {
        return [ShopSettings::CHECKOUT];
    }

    protected function components(): array
    {
        return [
            Section::make(__('Taksit'))
                ->description(__('Kartla ödemede sunulan taksit sayıları ve faiz oranları. Bir taksit, tutarın taksit sayısına bölümü en az aşağıdaki tutar olduğunda sunulur.'))
                ->columnSpanFull()
                ->schema([
                    Fields::money('checkout.min_instalment', __('Taksit Başına En Az Tutar'))->required(),
                    Repeater::make('checkout.installments')
                        ->label(__('Taksit Planları'))
                        ->schema([
                            TextInput::make('count')->label(__('Taksit Sayısı'))->integer()->minValue(1)->maxValue(24)->required()->distinct(),
                            TextInput::make('rate')->label(__('Faiz (%)'))->numeric()->minValue(0)->maxValue(100)->required(),
                        ])
                        ->table([
                            TableColumn::make(__('Taksit Sayısı'))->markAsRequired(),
                            TableColumn::make(__('Faiz (%)'))->markAsRequired(),
                        ])
                        ->compact()
                        ->minItems(1)
                        ->addActionLabel(__('Plan Ekle')),
                ]),
            Section::make(__('Teslimat Günü ve Ödeme Bağlantısı'))
                ->columns(['default' => 1, 'md' => 2])
                ->columnSpanFull()
                ->schema([
                    TextInput::make('checkout.delivery_days')
                        ->label(__('Hediye Teslim Günü Seçeneği'))
                        ->helperText(__('Gün seçicide kaç gün listelenir; sonrası “Başka Gün” ile seçilir.'))
                        ->integer()->minValue(1)->maxValue(30)->required(),
                    TextInput::make('checkout.link_days')
                        ->label(__('Ödeme Bağlantısı Geçerlilik (gün)'))
                        ->integer()->minValue(1)->maxValue(30)->required(),
                ]),
            Section::make(__('Kargo Süreleri'))
                ->description(__('Kargo firmalarının teslim süresi (iş günü), cumartesi teslimi ve ertesi gün hizmeti ek ücreti. Firma anahtarı Kargo ve Ödeme sayfasındakiyle aynı olmalıdır.'))
                ->columnSpanFull()
                ->schema([
                    Repeater::make('checkout.carriers')
                        ->hiddenLabel()
                        ->schema([
                            TextInput::make('key')->label(__('Anahtar'))->required()->maxLength(30)->regex('/^[a-z0-9_-]+$/')->distinct(),
                            TextInput::make('from')->label(__('En Az (gün)'))->integer()->minValue(0)->maxValue(30)->required(),
                            TextInput::make('to')->label(__('En Çok (gün)'))->integer()->minValue(0)->maxValue(30)->required()->gte('from'),
                            Toggle::make('saturday')->label(__('Cumartesi Teslim')),
                            Fields::money('surcharge', __('Ek Ücret'))->required(),
                        ])
                        ->table([
                            TableColumn::make(__('Anahtar'))->markAsRequired(),
                            TableColumn::make(__('En Az (gün)'))->markAsRequired(),
                            TableColumn::make(__('En Çok (gün)'))->markAsRequired(),
                            TableColumn::make(__('Cumartesi Teslim')),
                            TableColumn::make(__('Ek Ücret'))->markAsRequired(),
                        ])
                        ->compact()
                        ->minItems(1)
                        ->reorderable()
                        ->addActionLabel(__('Firma Ekle')),
                ]),
            Section::make(__('Bölgeye Göre Ek Süre'))
                ->description(__('Seçilen illere kargo firmasının süresine eklenen gün sayısı.'))
                ->columnSpanFull()
                ->schema([
                    Repeater::make('checkout.regions')
                        ->hiddenLabel()
                        ->schema([
                            TextInput::make('days')->label(__('Ek Gün'))->integer()->minValue(1)->maxValue(10)->required()->distinct(),
                            Select::make('cities')
                                ->label(__('İller'))
                                ->options(fn (): array => City::query()->orderBy('name')->pluck('name', 'id')->all())
                                ->multiple()
                                ->searchable()
                                ->required(),
                        ])
                        ->columns(1)
                        ->addActionLabel(__('Bölge Ekle')),
                ]),
            Section::make(__('Teslimat Noktaları'))
                ->description(__('Kargomat ve şubeler. Liste boşken “Teslimat Noktası” seçeneği sunulmaz.'))
                ->columns(['default' => 1, 'md' => 2])
                ->columnSpanFull()
                ->schema([
                    TextInput::make('checkout.pickup.carrier')->label(__('Kargo Firması Anahtarı'))->required()->maxLength(30),
                    TextInput::make('checkout.pickup.hold_days')->label(__('Bekleme Süresi (gün)'))->integer()->minValue(1)->maxValue(30)->required(),
                    Repeater::make('checkout.pickup.points')
                        ->label(__('Noktalar'))
                        ->schema([
                            TextInput::make('code')->label(__('Kod'))->required()->maxLength(40)->distinct(),
                            TextInput::make('label')->label(__('Ad ve Adres'))->required()->maxLength(160),
                        ])
                        ->table([
                            TableColumn::make(__('Kod'))->width('12rem')->markAsRequired(),
                            TableColumn::make(__('Ad ve Adres'))->markAsRequired(),
                        ])
                        ->compact()
                        ->addActionLabel(__('Nokta Ekle'))
                        ->columnSpanFull(),
                ]),
            Section::make(__('Hızlı Ödeme Düğmeleri'))
                ->description(__('Sepet ve ödeme sayfasındaki cüzdan düğmeleri. Apple Pay ve Google Pay yalnızca sağlayıcıda açıldıktan sonra seçilmelidir.'))
                ->columns(['default' => 1, 'md' => 2])
                ->columnSpanFull()
                ->schema([
                    CheckboxList::make('checkout.wallets.express')
                        ->label(__('Her Cihazda'))
                        ->options(['masterpass' => 'Masterpass', 'bkm' => 'BKM Express', 'iyzico' => 'iyzico']),
                    CheckboxList::make('checkout.wallets.device')
                        ->label(__('Yalnızca Destekleyen Cihazda'))
                        ->options(['applepay' => 'Apple Pay', 'googlepay' => 'Google Pay']),
                ]),
        ];
    }

    protected function toForm(string $key, mixed $value): mixed
    {
        $values = [];

        foreach (ShopSettings::PAYMENTS_KEYS as $field) {
            $values[$field] = config("payments.{$field}");
        }

        $values['installments'] = collect((array) $values['installments'])
            ->map(fn (mixed $rate, int|string $count): array => ['count' => (int) $count, 'rate' => (string) $rate])
            ->values()
            ->all();

        $values['carriers'] = collect((array) $values['carriers'])
            ->map(fn (array $carrier, string $code): array => [
                'key' => $code,
                'from' => (int) ($carrier['days'][0] ?? 1),
                'to' => (int) ($carrier['days'][1] ?? 2),
                'saturday' => (bool) ($carrier['saturday'] ?? false),
                'surcharge' => (int) ($carrier['surcharge'] ?? 0),
            ])
            ->values()
            ->all();

        $values['regions'] = collect((array) data_get($values['regions'], 'extra_days', []))
            ->map(fn (mixed $cities, int|string $days): array => ['days' => (int) $days, 'cities' => array_map('intval', (array) $cities)])
            ->values()
            ->all();

        $values['pickup'] = [
            'carrier' => (string) data_get($values['pickup'], 'carrier', 'yurtici'),
            'hold_days' => (int) data_get($values['pickup'], 'hold_days', 7),
            'points' => collect((array) data_get($values['pickup'], 'points', []))
                ->map(fn (mixed $label, int|string $code): array => ['code' => (string) $code, 'label' => (string) $label])
                ->values()
                ->all(),
        ];

        $values['wallets'] = [
            'express' => array_values((array) data_get($values['wallets'], 'express', [])),
            'device' => array_values((array) data_get($values['wallets'], 'device', [])),
        ];

        return $values;
    }

    protected function toSetting(string $key, mixed $state): mixed
    {
        $state = (array) $state;

        return [
            'min_instalment' => (int) $state['min_instalment'],
            'link_days' => (int) $state['link_days'],
            'delivery_days' => (int) $state['delivery_days'],
            'installments' => collect((array) $state['installments'])
                ->mapWithKeys(fn (array $plan): array => [(int) $plan['count'] => (string) ($plan['rate'] + 0)])
                ->sortKeys()
                ->all(),
            'carriers' => collect((array) $state['carriers'])
                ->mapWithKeys(fn (array $carrier): array => [$carrier['key'] => [
                    'days' => [(int) $carrier['from'], (int) $carrier['to']],
                    'saturday' => (bool) ($carrier['saturday'] ?? false),
                    'surcharge' => (int) $carrier['surcharge'],
                ]])
                ->all(),
            'regions' => [
                'extra_days' => collect((array) $state['regions'])
                    ->mapWithKeys(fn (array $region): array => [(int) $region['days'] => array_values(array_map('intval', (array) $region['cities']))])
                    ->all(),
            ],
            'pickup' => [
                'carrier' => trim((string) data_get($state, 'pickup.carrier')),
                'hold_days' => (int) data_get($state, 'pickup.hold_days'),
                'points' => collect((array) data_get($state, 'pickup.points', []))
                    ->mapWithKeys(fn (array $point): array => [(string) $point['code'] => trim((string) $point['label'])])
                    ->all(),
            ],
            'wallets' => [
                'express' => array_values((array) data_get($state, 'wallets.express', [])),
                'device' => array_values((array) data_get($state, 'wallets.device', [])),
            ],
        ];
    }
}
