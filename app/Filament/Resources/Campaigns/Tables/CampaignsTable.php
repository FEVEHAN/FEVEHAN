<?php

namespace App\Filament\Resources\Campaigns\Tables;

use App\Filament\Resources\Campaigns\CampaignResource;
use App\Filament\Resources\Campaigns\Schemas\CampaignForm;
use App\Filament\Resources\Shared\MissingTranslationFilter;
use App\Filament\Support\BulkUndo;
use App\Filament\Support\Duplicate;
use App\Filament\Support\StorefrontAction;
use App\Filament\Support\Toggles;
use App\Filament\Support\Trash;
use App\Models\Campaign;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class CampaignsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('starts_at', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label(__('Kampanya'))
                    ->state(fn (Campaign $record): string => (string) $record->translate('name', 'tr'))
                    ->description(fn (Campaign $record): ?string => $record->translate('period_label', 'tr'))
                    ->wrap(),
                TextColumn::make('period')
                    ->label(__('Dönem'))
                    ->state(fn (Campaign $record): string => ($record->starts_at?->format('d.m.Y') ?? '…').' – '.($record->ends_at?->format('d.m.Y') ?? '…')),
                TextColumn::make('state')
                    ->label(__('Durum'))
                    ->state(fn (Campaign $record): string => CampaignForm::state($record))
                    ->formatStateUsing(fn (string $state): string => CampaignForm::stateLabels()[$state])
                    ->badge()
                    ->color(fn (string $state): string => CampaignForm::stateColor($state)),
                TextColumn::make('coupon_code')->label(__('Kupon'))->fontFamily(FontFamily::Mono)->placeholder(__('Yok')),
                Toggles::column(CampaignResource::class, 'is_featured', __('Öne Çıkan')),
                Toggles::column(CampaignResource::class, 'is_active', __('Etkin')),
                TextColumn::make('sort')->label(__('Sıralama'))->numeric()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Trash::filter(),
                ...MissingTranslationFilter::all(),
                SelectFilter::make('state')
                    ->label(__('Durum'))
                    ->options(CampaignForm::stateLabels())
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'upcoming' => $query->where('starts_at', '>', now()),
                        'ended' => $query->where('ends_at', '<', now()),
                        'running' => $query
                            ->where(fn (Builder $query): Builder => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
                            ->where(fn (Builder $query): Builder => $query->whereNull('ends_at')->orWhere('ends_at', '>=', now())),
                        default => $query,
                    }),
                TernaryFilter::make('is_active')->label(__('Etkin')),
                TernaryFilter::make('is_featured')->label(__('Öne Çıkan')),
            ])
            ->recordActions([
                Trash::restore(),
                Trash::forceDelete(),
                ViewAction::make(),
                EditAction::make(),
                StorefrontAction::make(),
                Duplicate::campaign(CampaignResource::class),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    ...Trash::bulkActions(),
                    BulkAction::make('activate')
                        ->label(__('Etkinleştir'))
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->authorize(fn (): bool => CampaignResource::allows('update'))
                        ->action(BulkUndo::wrap(['is_active'], ':count kampanya etkinleştirildi.', fn (Collection $records): int => $records->each(fn (Campaign $campaign) => $campaign->update(['is_active' => true]))->count()))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('deactivate')
                        ->label(__('Devre Dışı Bırak'))
                        ->icon(Heroicon::OutlinedNoSymbol)
                        ->requiresConfirmation()
                        ->authorize(fn (): bool => CampaignResource::allows('update'))
                        ->action(BulkUndo::wrap(['is_active'], ':count kampanya devre dışı bırakıldı.', fn (Collection $records): int => $records->each(fn (Campaign $campaign) => $campaign->update(['is_active' => false]))->count()))
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
