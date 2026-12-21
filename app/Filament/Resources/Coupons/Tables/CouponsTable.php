<?php

namespace App\Filament\Resources\Coupons\Tables;

use App\Enums\CouponSource;
use App\Enums\CouponType;
use App\Filament\Exports\CouponExporter;
use App\Filament\Resources\Coupons\CouponActions;
use App\Filament\Resources\Coupons\CouponResource;
use App\Filament\Resources\Shared\Display;
use App\Filament\Support\Duplicate;
use App\Filament\Support\Toggles;
use App\Filament\Support\Trash;
use App\Models\Coupon;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ExportAction;
use Filament\Actions\ExportBulkAction;
use Filament\Actions\ViewAction;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CouponsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user')->withExists('redemptions'))
            ->groups([
                Group::make('type')->label(__('Tür'))->getTitleFromRecordUsing(fn (Coupon $record): string => $record->type->label()),
                Group::make('source')->label(__('Kaynak')),
            ])
            ->columns([
                TextColumn::make('code')
                    ->label(__('Kod'))
                    ->fontFamily(FontFamily::Mono)
                    ->weight('medium')
                    ->searchable()
                    ->copyable()
                    ->copyMessage(__('Kod kopyalandı.')),
                TextColumn::make('type')
                    ->label(__('Tür')),
                TextColumn::make('value')
                    ->label(__('Değer'))
                    ->formatStateUsing(fn (Coupon $record): string => CouponResource::valueText($record))
                    ->alignEnd(),
                TextColumn::make('source')
                    ->label(__('Kaynak'))
                    ->badge()
                    ->color('gray'),
                TextColumn::make('used_count')
                    ->label(__('Kullanım'))
                    ->formatStateUsing(fn (Coupon $record): string => number_text($record->used_count).' / '
                        .($record->usage_limit !== null ? number_text($record->usage_limit) : '∞'))
                    ->alignEnd()
                    ->summarize(Sum::make()->label(__('Toplam'))->numeric())
                    ->sortable(),
                TextColumn::make('starts_at')
                    ->label(__('Başlangıç'))
                    ->formatStateUsing(fn (mixed $state): ?string => Display::dateTime($state))
                    ->placeholder(__('Hemen'))
                    ->sortable(),
                TextColumn::make('expires_at')
                    ->label(__('Bitiş'))
                    ->formatStateUsing(fn (mixed $state): ?string => Display::dateTime($state))
                    ->placeholder(__('Süresiz'))
                    ->color(fn (Coupon $record): ?string => $record->is_expired ? 'danger' : null)
                    ->sortable(),
                Toggles::column(CouponResource::class, 'is_active', __('Etkin')),
                TextColumn::make('user.full_name')
                    ->label(__('Müşteri'))
                    ->placeholder(__('Herkes'))
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label(__('Oluşturulma'))
                    ->formatStateUsing(fn (mixed $state): ?string => Display::dateTime($state))
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Trash::filter(),
                SelectFilter::make('type')
                    ->label(__('Tür'))
                    ->options(CouponType::class),
                SelectFilter::make('source')
                    ->label(__('Kaynak'))
                    ->options(CouponSource::class),
                TernaryFilter::make('is_active')
                    ->label(__('Durum'))
                    ->placeholder(__('Tümü'))
                    ->trueLabel(__('Etkin'))
                    ->falseLabel(__('Pasif')),
                TernaryFilter::make('expired')
                    ->label(__('Süresi Dolmuş'))
                    ->placeholder(__('Tümü'))
                    ->trueLabel(__('Evet'))
                    ->falseLabel(__('Hayır'))
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('expires_at')->where('expires_at', '<=', now()),
                        false: fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now())),
                        blank: fn (Builder $query) => $query,
                    ),
                TernaryFilter::make('user_id')
                    ->label(__('Kişiye Özel'))
                    ->nullable()
                    ->placeholder(__('Tümü'))
                    ->trueLabel(__('Evet'))
                    ->falseLabel(__('Hayır')),
            ])
            ->headerActions([
                ExportAction::make()
                    ->label(__('Dışa Aktar'))
                    ->exporter(CouponExporter::class)
                    ->visible(fn (): bool => CouponResource::allows('export')),
            ])
            ->recordActions([
                Trash::restore(),
                Trash::forceDelete(),
                ViewAction::make(),
                EditAction::make(),
                ActionGroup::make([
                    CouponActions::assign(),
                    CouponActions::toggle(),
                    Duplicate::coupon(CouponResource::class),
                    DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    ExportBulkAction::make()
                        ->label(__('Seçilenleri Dışa Aktar'))
                        ->exporter(CouponExporter::class)
                        ->visible(fn (): bool => CouponResource::allows('export')),
                    ...Trash::bulkActions(),
                    DeleteBulkAction::make()
                        ->authorizeIndividualRecords(fn (Coupon $record): bool => CouponResource::canDelete($record)),
                ]),
            ]);
    }
}
