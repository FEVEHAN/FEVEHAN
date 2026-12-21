<?php

namespace App\Filament\Resources\ServicePages\Settings;

use App\Domain\Content\Pages\EngravingPage;
use App\Domain\Content\Pages\RefillProgramPage;
use App\Models\Product;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;

/**
 * The products of the label page (İçerik › Hizmet Sayfaları › Kişiye Özel
 * Etiket) and of the refill page (… › Dolum Programı).
 */
final class ProductSettings
{
    public static function engraving(): Section
    {
        return Section::make(__('Etiket Alan Ürünler'))
            ->columnSpanFull()
            ->schema([TagsInput::make(EngravingPage::SETTING)
                ->label(__('Etiket Alan Ürünler'))
                ->suggestions(fn (): array => array_keys(self::productOptions()))
                ->helperText(__('Ürünlerin Türkçe adres adları, gösterilme sırasıyla. Katalogda olmayan ürün sayfada görünmez.'))
                ->nestedRecursiveRules(['regex:/^[a-z0-9-]+$/'])
                ->columnSpanFull()]);
    }

    public static function refill(): Section
    {
        return Section::make(__('Dolum Sayfasının Ürünleri'))
            ->columns(['default' => 1, 'md' => 2])
            ->columnSpanFull()
            ->schema([TextInput::make(RefillProgramPage::SETTING.'.refill')
                ->label(__('Dolum Ürünü'))
                ->datalist(fn (): array => array_keys(self::productOptions()))
                ->regex('/^[a-z0-9-]+$/')
                ->maxLength(120),
                TextInput::make(RefillProgramPage::SETTING.'.diffuser')
                    ->label(__('Karşılaştırılan Yeni Cihaz'))
                    ->datalist(fn (): array => array_keys(self::productOptions()))
                    ->regex('/^[a-z0-9-]+$/')
                    ->maxLength(120),
                TagsInput::make(RefillProgramPage::SETTING.'.products')
                    ->label(__('Dolum Sayfasındaki Ürünler'))
                    ->suggestions(fn (): array => array_keys(self::productOptions()))
                    ->nestedRecursiveRules(['regex:/^[a-z0-9-]+$/'])
                    ->columnSpanFull()]);
    }

    /** @return array<string, string> */
    public static function refillSetting(mixed $state): array
    {
        $state = (array) $state;

        return array_filter([
            'refill' => $state['refill'] ?? null,
            'diffuser' => $state['diffuser'] ?? null,
            'products' => array_values((array) ($state['products'] ?? [])),
        ], fn (mixed $item): bool => filled($item));
    }

    /** @return array<string, string> Turkish slug => name */
    private static function productOptions(): array
    {
        return Product::query()->get()
            ->mapWithKeys(fn (Product $product): array => [(string) $product->translate('slug', 'tr') => (string) $product->name])
            ->sort()
            ->all();
    }
}
