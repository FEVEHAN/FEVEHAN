<?php

namespace App\Filament\Resources\Customers\RelationManagers;

use App\Enums\PointEntryStatus;
use App\Enums\PointEntryType;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Customers\Support\PointAdjustment;
use App\Filament\Resources\Shared\Display;
use App\Models\PointEntry;
use App\Models\User;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The points ledger (50-loyalty.md § 8): every entry as written, newest
 * first; the administrator corrects the balance with a reasoned "adjust".
 */
class PointEntriesRelationManager extends RelationManager
{
    protected static string $relationship = 'pointEntries';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Puan Hareketleri');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return CustomerResource::allows('view');
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('id')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('order'))
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('Tarih'))
                    ->formatStateUsing(fn ($state): ?string => Display::dateTime($state))
                    ->sortable(),
                TextColumn::make('description')
                    ->label(__('Hareket'))
                    ->state(fn (PointEntry $record): string => $record->description)
                    ->description(fn (PointEntry $record): ?string => $record->type === PointEntryType::Adjust && isset($record->meta['reason'])
                        ? __(':reason (:by)', ['reason' => $record->meta['reason'], 'by' => $record->meta['by_name'] ?? __('Yok')])
                        : null),
                TextColumn::make('points')
                    ->label(__('Puan'))
                    ->formatStateUsing(fn (int $state): string => ($state > 0 ? '+' : '−').number_text(abs($state)))
                    ->color(fn (int $state): string => $state > 0 ? 'success' : 'danger')
                    ->alignEnd(),
                TextColumn::make('remaining')
                    ->label(__('Kalan'))
                    ->formatStateUsing(fn (int $state, PointEntry $record): string => $record->points > 0 ? number_text($state) : __('Yok'))
                    ->alignEnd(),
                TextColumn::make('status')
                    ->label(__('Durum'))
                    ->badge(),
                TextColumn::make('expires_at')
                    ->label(__('Son Kullanma'))
                    ->formatStateUsing(fn ($state): ?string => Display::date($state))
                    ->placeholder(__('Yok')),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('type')
                    ->label(__('Tür'))
                    ->options(PointEntryType::class),
                SelectFilter::make('status')
                    ->label(__('Durum'))
                    ->options(PointEntryStatus::class),
            ])
            ->headerActions([
                self::adjustAction(),
            ])
            ->emptyStateHeading(__('Henüz puan hareketi yok'));
    }

    private static function adjustAction(): Action
    {
        return Action::make('adjustPoints')
            ->label(__('Puan Düzelt'))
            ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
            ->authorize(fn (): bool => CustomerResource::allows('adjustPoints'))
            ->visible(fn (): bool => CustomerResource::allows('adjustPoints'))
            ->modalHeading(__('Puan Düzelt'))
            ->modalDescription(function (RelationManager $livewire): string {
                $points = (int) ($livewire->getOwnerRecord()->loyaltyAccount?->balance_available ?? 0);

                return trans_choice('Kullanılabilir bakiye: :points puan. Eklemek için artı, düşmek için eksi sayı yazın.', $points, ['points' => number_text($points)]);
            })
            ->modalSubmitActionLabel(__('Kaydet'))
            ->schema([
                TextInput::make('points')
                    ->label(__('Puan'))
                    ->integer()
                    ->required()
                    ->minValue(-100000)
                    ->maxValue(100000)
                    ->notIn(['0'])
                    ->validationMessages(['not_in' => __('Puan sıfır olamaz.')]),
                Textarea::make('reason')
                    ->label(__('Gerekçe'))
                    ->helperText(__('Hareket kaydında görünür; müşteriye gösterilmez.'))
                    ->required()
                    ->maxLength(255)
                    ->rows(3),
            ])
            ->action(function (array $data, RelationManager $livewire): void {
                /** @var User $customer */
                $customer = $livewire->getOwnerRecord();
                /** @var User $by */
                $by = auth()->user();

                try {
                    app(PointAdjustment::class)->apply($customer, (int) $data['points'], trim($data['reason']), $by);
                } catch (DomainException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();

                    return;
                }

                $customer->unsetRelation('loyaltyAccount');
                Notification::make()->success()->title(__('Puan kaydedildi.'))->send();
            });
    }
}
