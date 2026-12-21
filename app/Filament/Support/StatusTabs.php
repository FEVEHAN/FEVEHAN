<?php

namespace App\Filament\Support;

use BackedEnum;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The tabs above a list: "Tümü" and one per status of the record, each with
 * how many records it holds (one grouped query for all the badges). A status
 * with no records is left out, except the ones asked to stay.
 */
final class StatusTabs
{
    /**
     * @param  class-string<Model>  $model
     * @param  class-string<BackedEnum>  $enum  an enum with label()
     * @param  list<BackedEnum>  $only  the statuses to offer, in order (default: all)
     * @return array<string, Tab>
     */
    public static function make(string $model, string $enum, array $only = [], string $column = 'status'): array
    {
        $counts = $model::query()->toBase()->selectRaw("{$column} as status, count(*) as total")->groupBy($column)->pluck('total', 'status');

        $tabs = ['all' => Tab::make(__('Tümü'))->badge((int) $counts->sum())];

        foreach ($only !== [] ? $only : $enum::cases() as $status) {
            $tabs[$status->value] = Tab::make($status->label())
                ->badge((int) ($counts[$status->value] ?? 0))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where($column, $status->value));
        }

        return $tabs;
    }
}
