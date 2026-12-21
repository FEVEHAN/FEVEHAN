<?php

namespace App\Filament\Resources\ServicePages\Settings;

use App\Domain\Content\Pages\StockistsPage;
use App\Filament\Pages\SettingsPage;
use App\Filament\Support\Fields;
use App\Models\Slug;
use App\Rules\ReservedSlug;
use Closure;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Str;

/**
 * The shops of İçerik › Satış Noktaları (setting "stockists"): cities, each
 * with its shops. The panel asks only what the page shows; a city's address
 * word (key) comes from its Turkish name once and then stays, and the number
 * to dial comes from the telephone as it is written.
 */
final class StockistsSettings
{
    public static function component(): Section
    {
        return Section::make(__('Mağazalar'))
            ->description(__('Sitede şehirlere göre ve buradaki sırayla listelenir. Bilgilerini görmek ya da değiştirmek için mağazanın adına tıklayın.'))
            ->columnSpanFull()
            ->key('stockists-tab')
            ->schema([
                Repeater::make('stockists')
                    ->hiddenLabel()
                    ->schema([
                        Hidden::make('key'),
                        Fields::translatableText('name', __('Şehir'), 60, required: true),
                        Repeater::make('shops')
                            ->label(__('Bu Şehirdeki Mağazalar'))
                            ->schema([
                                Fields::translatableText('name', __('Mağaza Adı'), 80, required: true)->columnSpanFull(),
                                TextInput::make('address')
                                    ->label(__('Adres'))
                                    ->placeholder(__('Mahalle, cadde ve numara, ilçe'))
                                    ->required()
                                    ->maxLength(200)
                                    ->columnSpanFull(),
                                Fields::translatableText('hours', __('Çalışma Saatleri'), 80)->columnSpan(1),
                                TextInput::make('phone_text')
                                    ->label(__('Telefon'))
                                    ->tel()
                                    ->maxLength(20)
                                    ->regex('/^\+?[\d\s()\-]{7,20}$/')
                                    ->placeholder('0216 000 00 00'),
                                Toggle::make('pickup')
                                    ->label(__('Siparişler bu mağazadan teslim alınabilir'))
                                    ->helperText(__('Açıkken müşteri ödemede “Mağazadan Teslim” ile bu mağazayı seçebilir.'))
                                    ->columnSpanFull(),
                            ])
                            ->columns(['default' => 1, 'md' => 2])
                            ->itemLabel(fn (array $state): string => implode('  ·  ', array_filter([
                                data_get($state, 'name.tr') ?: __('Yeni Mağaza'),
                                $state['address'] ?? null,
                                ($state['pickup'] ?? false) ? __('Teslim noktası') : null,
                            ])))
                            ->collapsed()
                            ->reorderableWithButtons()
                            ->defaultItems(1)
                            ->addActionLabel(__('Bu Şehre Mağaza Ekle'))
                            ->columnSpanFull(),
                    ])
                    ->itemLabel(fn (array $state): string => (data_get($state, 'name.tr') ?: __('Yeni Şehir')).'  ·  '.__(':count mağaza', ['count' => count((array) ($state['shops'] ?? []))]))
                    ->collapsible()
                    ->reorderableWithButtons()
                    ->defaultItems(0)
                    ->addActionLabel(__('Yeni Şehir Ekle'))
                    ->rule(fn (): Closure => self::addressesAreFree(...)),
            ]);
    }

    /**
     * Every shop's page is /<city>-<name>/ in the root namespace: it may not
     * be a page's, a product's or another shop's address.
     */
    private static function addressesAreFree(string $attribute, mixed $value, Closure $fail): void
    {
        $seen = [];

        foreach ((array) $value as $city) {
            $cityKey = ($city['key'] ?? null) ?: Str::slug((string) data_get($city, 'name.tr'), '-', 'tr');

            foreach ((array) ($city['shops'] ?? []) as $shop) {
                $key = StockistsPage::shopKey((string) $cityKey, (string) data_get($shop, 'name.tr'));
                $taken = in_array($key, $seen, true)
                    || in_array($key, ReservedSlug::RESERVED, true)
                    || in_array($key, ReservedSlug::routeSegments(), true)
                    || Slug::query()->where('slug', $key)->exists();

                if ($taken) {
                    $fail(__('“:slug” adresi zaten kullanılıyor; mağaza adını değiştirin.', ['slug' => $key]));

                    return;
                }

                $seen[] = $key;
            }
        }
    }

    /** @return list<array<string, mixed>> */
    public static function form(mixed $value): array
    {
        return array_map(fn (array $city): array => [
            'key' => $city['key'] ?? Str::slug((string) data_get($city, 'name.tr')),
            'name' => SettingsPage::textForm($city['name'] ?? null),
            'shops' => array_map(fn (array $shop): array => [
                'name' => SettingsPage::textForm($shop['name'] ?? null),
                'address' => $shop['address'] ?? null,
                'hours' => SettingsPage::textForm($shop['hours'] ?? null),
                'phone_text' => ($shop['phone_text'] ?? null) ?: ($shop['phone'] ?? null),
                'pickup' => (bool) ($shop['pickup'] ?? false),
            ], array_values(array_filter((array) ($city['shops'] ?? []), 'is_array'))),
        ], array_values(array_filter((array) $value, 'is_array')));
    }

    /** @return list<array<string, mixed>> */
    public static function setting(mixed $state): array
    {
        $taken = [];

        return array_values(array_map(function (array $city) use (&$taken): array {
            $name = SettingsPage::text($city['name'] ?? null);
            $base = ($city['key'] ?? null) ?: (Str::slug((string) data_get($city, 'name.tr'), '-', 'tr') ?: 'sehir');
            $key = $base;

            for ($i = 2; in_array($key, $taken, true); $i++) {
                $key = $base.'-'.$i;
            }

            $taken[] = $key;

            return [
                'key' => $key,
                'name' => $name,
                'shops' => array_values(array_map(fn (array $shop): array => array_filter([
                    'name' => SettingsPage::text($shop['name'] ?? null),
                    'address' => trim((string) ($shop['address'] ?? '')),
                    'hours' => SettingsPage::text($shop['hours'] ?? null),
                    'phone' => self::dial((string) ($shop['phone_text'] ?? '')),
                    'phone_text' => trim((string) ($shop['phone_text'] ?? '')),
                    'pickup' => ($shop['pickup'] ?? false) ? true : null,
                ], fn (mixed $value): bool => filled($value)), (array) ($city['shops'] ?? []))),
            ];
        }, (array) $state));
    }

    /** “0216 000 00 00” => “+902160000000”; a short number (444 …) stays as it is. */
    private static function dial(string $written): string
    {
        $written = trim($written);
        $digits = (string) preg_replace('/\D/', '', $written);

        return match (true) {
            $digits === '' => '',
            str_starts_with($written, '+') => '+'.$digits,
            str_starts_with($digits, '0') => '+90'.substr($digits, 1),
            strlen($digits) === 10 => '+90'.$digits,
            default => $digits,
        };
    }
}
