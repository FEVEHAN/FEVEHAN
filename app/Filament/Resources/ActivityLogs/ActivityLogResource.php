<?php

namespace App\Filament\Resources\ActivityLogs;

use App\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use App\Filament\Resources\ActivityLogs\Pages\ViewActivityLog;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Support\ActivityDisplay;
use App\Filament\Support\CatalogRoles;
use App\Filament\Support\LogCleaning;
use App\Models\ActivityLog;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Etkinlik Günlüğü: who changed what and when in the panel (ActivityLog,
 * written by ActivityObserver). Read only and for the administrator; a
 * line is never edited or deleted, it is pruned after two years.
 */
class ActivityLogResource extends Resource
{
    use AuthorizesByRole;

    protected static ?string $model = ActivityLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?int $navigationSort = 3;

    public static function getModelLabel(): string
    {
        return __('Etkinlik');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Etkinlik Günlüğü');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Ayarlar');
    }

    protected static function roleAbilities(): array
    {
        return ['viewAny' => CatalogRoles::ADMIN, 'view' => CatalogRoles::ADMIN, 'delete' => CatalogRoles::ADMIN, 'deleteAny' => CatalogRoles::ADMIN];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('user');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label(__('Zaman'))->dateTime('d.m.Y H:i')->sortable(),
                TextColumn::make('user.full_name')
                    ->label(__('Kişi'))
                    ->placeholder(__('Silinmiş kullanıcı'))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('user', fn (Builder $user): Builder => $user->where('first_name', 'like', "%{$search}%")->orWhere('last_name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))),
                TextColumn::make('event')
                    ->label(__('İşlem'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => ActivityDisplay::event($state))
                    ->color(fn (string $state): string => ActivityDisplay::eventColor($state)),
                TextColumn::make('subject_type')
                    ->label(__('Kayıt'))
                    ->formatStateUsing(fn (string $state): string => ActivityDisplay::subjectKind($state))
                    ->description(fn (ActivityLog $record): ?string => ActivityDisplay::subjectName($record)),
                TextColumn::make('changes')
                    ->label(__('Değişenler'))
                    ->state(fn (ActivityLog $record): string => ActivityDisplay::summary($record))
                    ->tooltip(__('Bu işlemde değişen alanlar. Eski ve yeni değerleri görmek için satırı açın.'))
                    ->wrap()
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('event')->label(__('İşlem'))->options(ActivityDisplay::events()),
                SelectFilter::make('subject_type')->label(__('Kayıt'))->options(fn (): array => ActivityDisplay::subjectKinds()),
                SelectFilter::make('user_id')->label(__('Kişi'))->relationship('user', 'email')->searchable()->preload(),
                Filter::make('today')
                    ->label(__('Bugün'))
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query->where('created_at', '>=', now()->startOfDay())),
            ])
            ->recordActions([ViewAction::make(), LogCleaning::line(ActivityLog::class)])
            ->headerActions([LogCleaning::all(ActivityLog::class, self::class)])
            ->toolbarActions([LogCleaning::selected(ActivityLog::class, self::class)])
            ->emptyStateHeading(__('Henüz etkinlik yok'))
            ->emptyStateDescription(__('Panelde bir kayıt eklendiğinde, değiştirildiğinde ya da silindiğinde burada görünür.'));
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Etkinlik'))
                ->columns(['default' => 1, 'md' => 2])
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('created_at')->label(__('Zaman'))->dateTime('d.m.Y H:i:s'),
                    TextEntry::make('user.full_name')->label(__('Kişi'))->placeholder(__('Silinmiş kullanıcı')),
                    TextEntry::make('event')
                        ->label(__('İşlem'))
                        ->badge()
                        ->formatStateUsing(fn (string $state): string => ActivityDisplay::event($state))
                        ->color(fn (string $state): string => ActivityDisplay::eventColor($state)),
                    TextEntry::make('subject_label')
                        ->label(__('Kayıt'))
                        ->formatStateUsing(fn (?string $state, ActivityLog $record): string => ActivityDisplay::subjectKind($record->subject_type).': '.(ActivityDisplay::subjectName($record) ?? '#'.$record->subject_id))
                        ->url(fn (ActivityLog $record): ?string => ActivityDisplay::subjectUrl($record)),
                ]),
            Section::make(__('Değişenler'))
                ->description(__('Bu işlemde hangi alanın neyden neye değiştiği.'))
                ->columnSpanFull()
                ->visible(fn (ActivityLog $record): bool => filled($record->changes))
                ->schema([
                    RepeatableEntry::make('rows')
                        ->hiddenLabel()
                        ->state(fn (ActivityLog $record): array => collect((array) $record->changes)
                            ->map(fn (mixed $change, string $column): array => ['column' => ActivityDisplay::field($column), 'old' => ActivityDisplay::value($column, $change['old'] ?? null, $record->subject_type), 'new' => ActivityDisplay::value($column, $change['new'] ?? null, $record->subject_type)])
                            ->values()
                            ->all())
                        ->table([
                            TableColumn::make(__('Neresi'))->width('16rem'),
                            TableColumn::make(__('Önce')),
                            TableColumn::make(__('Sonra')),
                        ])
                        ->schema([
                            TextEntry::make('column')->label(__('Neresi')),
                            TextEntry::make('old')->label(__('Önce'))->extraAttributes(['class' => 'break-words']),
                            TextEntry::make('new')->label(__('Sonra'))->extraAttributes(['class' => 'break-words']),
                        ]),
                ]),
        ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListActivityLogs::route('/'),
            'view' => ViewActivityLog::route('/{record}'),
        ];
    }
}
