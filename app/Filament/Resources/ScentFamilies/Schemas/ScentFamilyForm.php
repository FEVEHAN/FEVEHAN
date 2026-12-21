<?php

namespace App\Filament\Resources\ScentFamilies\Schemas;

use App\Enums\ScentFamilyKey;
use App\Filament\Support\Fields;
use App\Models\ScentFamily;
use BackedEnum;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class ScentFamilyForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Koku'))
                    ->columns(['default' => 1, 'md' => 2])
                    ->columnSpanFull()
                    ->schema([
                        Select::make('key')
                            ->label(__('Anahtar'))
                            ->options(ScentFamilyKey::class)
                            ->required()
                            ->unique(ScentFamily::class, 'key', ignoreRecord: true)
                            ->disabledOn('edit')
                            ->live()
                            ->native(false)
                            ->helperText(__('Liste filtresinin değeri; kaydedildikten sonra değişmez.')),
                        TextInput::make('sort')->label(__('Sıralama'))->integer()->minValue(0)->maxValue(65535)->default(0),
                        Fields::nameAndSlug(ScentFamily::class, __('Koku Adı'), 60),
                        Fields::translatableTextarea('description', __('Açıklama'), 600, 3),
                        Fields::translatableText('notes', __('Örnek Notalar'), 160),
                        CheckboxList::make('neighbours')
                            ->label(__('Komşu Kokular'))
                            ->helperText(__('Koku bulucu ve öneriler bu ailelere yakın kokuları da gösterir.'))
                            ->options(fn (Get $get): array => array_diff_key(
                                ScentFamilyKey::options(),
                                [self::keyValue($get('key')) => true],
                            ))
                            ->columns(['default' => 2, 'md' => 4])
                            ->columnSpanFull(),
                    ]),
                Section::make(__('Maket'))
                    ->columns(2)
                    ->collapsible()
                    ->columnSpanFull()
                    ->schema([Fields::shape(), Fields::tone()]),
            ]);
    }

    private static function keyValue(mixed $key): string
    {
        return $key instanceof BackedEnum ? (string) $key->value : (string) $key;
    }
}
