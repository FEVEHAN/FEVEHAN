<?php

namespace App\Filament\Pages;

use App\Domain\Settings\ShopSettings;
use App\Filament\Support\Fields;
use App\Models\City;
use BackedEnum;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Ayarlar › Kargo ve Ödeme (docs/40-blueprints/settings.md): the
 * settings "shipping" and "payment" over config/shop.php
 * (App\Domain\Settings\ShopSettings). Amounts are entered in lira and
 * stored in kuruş.
 */
class SettingsShippingPayment extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'shipping-payment';

    public static function getNavigationLabel(): string
    {
        return __('Kargo ve Ödeme');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Kargo ve Ödeme Ayarları');
    }

    protected function settingKeys(): array
    {
        return [ShopSettings::SHIPPING, ShopSettings::PAYMENT];
    }

    protected function components(): array
    {
        return [
            Section::make(__('Kargo'))
                ->columns(['default' => 1, 'md' => 3])
                ->columnSpanFull()
                ->schema([
                    Fields::money('shipping.free_shipping', __('Ücretsiz Kargo Sınırı'))->required(),
                    Fields::money('shipping.shipping_fee', __('Kargo Ücreti'))->required(),
                    TimePicker::make('shipping.cutoff_hour')
                        ->label(__('Aynı Gün Kargo İçin Son Saat'))
                        ->seconds(false)
                        ->required(),
                    Repeater::make('shipping.carriers')
                        ->label(__('Kargo Firmaları'))
                        ->helperText(__('Firma adı başka dilde farklı yazılacaksa karşılığı Ayarlar › Çeviriler’de yazılır.'))
                        ->schema([
                            TextInput::make('key')->label(__('Anahtar'))->required()->maxLength(30)->regex('/^[a-z0-9_-]+$/')->distinct(),
                            TextInput::make('name')->label(__('Ad'))->required()->maxLength(60),
                            TextInput::make('url')->label(__('Takip Sitesi'))->url()->maxLength(255),
                        ])
                        ->table([
                            TableColumn::make(__('Anahtar'))->width('12rem')->markAsRequired(),
                            TableColumn::make(__('Ad'))->markAsRequired(),
                            TableColumn::make(__('Takip Sitesi')),
                        ])
                        ->compact()
                        ->minItems(1)
                        ->reorderable()
                        ->addActionLabel(__('Firma Ekle'))
                        ->columnSpanFull(),
                    Select::make('shipping.closed_cities')
                        ->label(__('Teslimat Yapılmayan İller'))
                        ->options(fn (): array => City::query()->orderBy('name')->pluck('name', 'id')->all())
                        ->multiple()
                        ->searchable()
                        ->helperText(__('Adres formunda “teslimat yok” ile kapalı görünür; kayıtlı adresi bu ilde olan müşteri ödemede başka adres ya da mağazadan teslim seçer.'))
                        ->columnSpanFull(),
                ]),
            Section::make(__('Ödeme'))
                ->columns(['default' => 1, 'md' => 2])
                ->columnSpanFull()
                ->schema([
                    TextInput::make('payment.transfer_rate')
                        ->label(__('Havale İndirimi (%)'))
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(50)
                        ->required(),
                    TextInput::make('payment.transfer_days')
                        ->label(__('Havale İçin Süre (gün)'))
                        ->integer()
                        ->minValue(1)
                        ->maxValue(30)
                        ->required(),
                    Fields::money('payment.cod_fee', __('Kapıda Ödeme Ücreti'))->required(),
                    Fields::money('payment.cod_limit', __('Kapıda Ödeme Üst Sınırı'))->required(),
                ]),
        ];
    }

    protected function toForm(string $key, mixed $value): mixed
    {
        $values = [];

        foreach (ShopSettings::SHOP_KEYS[$key] as $field) {
            $values[$field] = config("shop.{$field}");
        }

        if ($key === ShopSettings::SHIPPING) {
            $values['carriers'] = collect((array) $values['carriers'])
                ->map(fn (mixed $name, string $carrier): array => ['key' => $carrier, 'name' => (string) $name, 'url' => config("shop.carrier_urls.{$carrier}")])
                ->values()
                ->all();
        }

        return $values;
    }

    protected function toSetting(string $key, mixed $state): mixed
    {
        $state = (array) $state;

        if ($key === ShopSettings::SHIPPING) {
            return [
                'free_shipping' => (int) $state['free_shipping'],
                'shipping_fee' => (int) $state['shipping_fee'],
                'cutoff_hour' => substr((string) $state['cutoff_hour'], 0, 5),
                'carriers' => collect((array) $state['carriers'])
                    ->mapWithKeys(fn (array $carrier): array => [$carrier['key'] => trim($carrier['name'])])
                    ->all(),
                'carrier_urls' => collect((array) $state['carriers'])
                    ->filter(fn (array $carrier): bool => filled($carrier['url'] ?? null))
                    ->mapWithKeys(fn (array $carrier): array => [$carrier['key'] => trim($carrier['url'])])
                    ->all(),
                'closed_cities' => array_values(array_map(intval(...), (array) ($state['closed_cities'] ?? []))),
            ];
        }

        return [
            'transfer_rate' => $state['transfer_rate'] + 0,
            'transfer_days' => (int) $state['transfer_days'],
            'cod_fee' => (int) $state['cod_fee'],
            'cod_limit' => (int) $state['cod_limit'],
        ];
    }
}
