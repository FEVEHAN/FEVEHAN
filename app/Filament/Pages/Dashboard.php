<?php

namespace App\Filament\Pages;

use App\Domain\Reports\Period;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/**
 * The panel's home: the period the sales widgets look at (default: the last
 * 7 days), chosen once at the top. The same presets as the reports.
 */
class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    public function getColumns(): int|array
    {
        return ['default' => 1, 'lg' => 2];
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->columnSpanFull()
                ->columns(['default' => 1, 'md' => 3])
                ->schema([
                    Select::make('period')
                        ->label(__('Dönem'))
                        ->options(collect(Period::PRESETS)->map(fn (string $label): string => __($label))->all())
                        ->default('7d')
                        ->selectablePlaceholder(false)
                        ->live(),
                    DatePicker::make('from')
                        ->label(__('Başlangıç'))
                        ->native(false)
                        ->displayFormat('d.m.Y')
                        ->maxDate(now())
                        ->visible(fn (Get $get): bool => $get('period') === 'custom')
                        ->live(),
                    DatePicker::make('until')
                        ->label(__('Bitiş'))
                        ->native(false)
                        ->displayFormat('d.m.Y')
                        ->maxDate(now())
                        ->visible(fn (Get $get): bool => $get('period') === 'custom')
                        ->live(),
                ]),
        ]);
    }
}
