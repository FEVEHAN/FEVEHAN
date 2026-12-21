<?php

namespace App\Filament\Resources\ServicePages\Tables;

use App\Filament\Resources\ServicePages\ServicePageResource;
use App\Filament\Support\StorefrontAction;
use App\Models\Page;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ServicePagesTable
{
    /** @param  class-string<ServicePageResource>  $resource */
    public static function configure(Table $table, string $resource): Table
    {
        return $table
            ->modifyQueryUsing(function (Builder $query) use ($resource): Builder {
                $order = implode(' ', array_map(fn (int $position): string => "when ? then {$position}", array_keys($resource::keys())));

                return $query->orderByRaw("case key {$order} end", $resource::keys());
            })
            ->paginated(false)
            ->recordUrl(fn (Page $record): string => $resource::getUrl('edit', ['record' => $record]))
            ->columns([
                TextColumn::make('title')
                    ->label(__('Sayfa'))
                    ->state(fn (Page $record): string => $resource::title($record))
                    ->description(fn (Page $record): ?string => ($url = $resource::storefrontUrl($record)) !== null ? parse_url($url, PHP_URL_PATH) : null)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereIn('key', $resource::keysLike($search))),
                TextColumn::make('updated_at')
                    ->label(__('Son Düzenleme'))
                    ->since()
                    ->placeholder(__('Düzenlenmedi')),
            ])
            ->recordActions([
                EditAction::make(),
                StorefrontAction::make(fn (Page $record): ?string => $resource::storefrontUrl($record)),
            ]);
    }
}
