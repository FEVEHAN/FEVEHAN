<?php

namespace App\Filament\Resources\Shared;

use Filament\Forms\Components\DatePicker;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * A "from – to" day filter on a date column, the same in every list: the
 * days are inclusive in the shop's time zone, each end shows its own
 * removable indicator ("Başlangıç: 1 Aralık 2026").
 */
final class DateRangeFilter
{
    public static function make(string $column, ?string $label = null): Filter
    {
        return Filter::make($column)
            ->label($label ?? __('Tarih Aralığı'))
            ->schema([
                Grid::make(2)->schema([
                    DatePicker::make('from')
                        ->label(__('Başlangıç'))
                        ->native(false)
                        ->displayFormat('d.m.Y')
                        ->maxDate(fn (Get $get): ?string => $get('until')),
                    DatePicker::make('until')
                        ->label(__('Bitiş'))
                        ->native(false)
                        ->displayFormat('d.m.Y')
                        ->minDate(fn (Get $get): ?string => $get('from')),
                ]),
            ])
            ->query(function (Builder $query, array $data) use ($column): Builder {
                return $query
                    ->when($data['from'] ?? null, fn (Builder $query, string $from): Builder => $query->where($column, '>=', Carbon::parse($from)->startOfDay()))
                    ->when($data['until'] ?? null, fn (Builder $query, string $until): Builder => $query->where($column, '<=', Carbon::parse($until)->endOfDay()));
            })
            ->indicateUsing(function (array $data): array {
                $indicators = [];

                if ($data['from'] ?? null) {
                    $indicators[] = Indicator::make(__('Başlangıç: :date', ['date' => date_text($data['from'], 'long')]))->removeField('from');
                }

                if ($data['until'] ?? null) {
                    $indicators[] = Indicator::make(__('Bitiş: :date', ['date' => date_text($data['until'], 'long')]))->removeField('until');
                }

                return $indicators;
            });
    }
}
