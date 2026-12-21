<?php

namespace App\Filament\Resources\Shared;

use App\Filament\Resources\BlogPosts\BlogPostResource;
use App\Models\BlogPost;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** The articles of an author or a blog category, newest first; a row opens the article. Read only. */
class PostsRelationManager extends RelationManager
{
    protected static string $relationship = 'posts';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Yazılar');
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        $count = $ownerRecord->posts()->count();

        return $count > 0 ? number_text($count) : null;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return BlogPostResource::canViewAny();
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')
                    ->label(__('Başlık'))
                    ->state(fn (BlogPost $record): string => (string) $record->translate('title', 'tr'))
                    ->searchable(query: fn ($query, string $search) => $query->where('title->tr', 'like', "%{$search}%"))
                    ->wrap(),
                TextColumn::make('published_at')
                    ->label(__('Yayın Tarihi'))
                    ->dateTime('d.m.Y H:i')
                    ->placeholder(__('Yok'))
                    ->sortable(),
            ])
            ->defaultSort('published_at', 'desc')
            ->recordUrl(fn (BlogPost $record): ?string => BlogPostResource::canView($record) ? BlogPostResource::getUrl('view', ['record' => $record]) : null)
            ->emptyStateHeading(__('Henüz yazı yok'));
    }
}
