<?php

namespace App\Filament\Resources\BlogPosts\Tables;

use App\Domain\Media\ImageVariants;
use App\Filament\Resources\BlogPosts\BlogPostResource;
use App\Filament\Resources\BlogPosts\Schemas\BlogPostForm;
use App\Filament\Resources\Shared\MissingTranslationFilter;
use App\Filament\Support\BulkUndo;
use App\Filament\Support\Duplicate;
use App\Filament\Support\Options;
use App\Filament\Support\StorefrontAction;
use App\Filament\Support\Toggles;
use App\Filament\Support\Trash;
use App\Models\BlogPost;
use App\Support\Localization\Locales;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class BlogPostsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['category', 'author']))
            ->defaultSort(fn (Builder $query): Builder => $query->orderByRaw('published_at is null desc')->orderByDesc('published_at'))
            ->columns([
                ImageColumn::make('cover_image')
                    ->label(__('Kapak'))
                    ->state(fn (BlogPost $record): ?string => filled($record->cover_image) ? ImageVariants::previewUrl($record->cover_image, 160) : null)
                    ->imageHeight(40),
                TextColumn::make('title')
                    ->label(__('Başlık'))
                    ->state(fn (BlogPost $record): string => (string) $record->translate('title', 'tr'))
                    ->description(fn (BlogPost $record): string => '/blog/'.$record->translate('slug', 'tr').'/')
                    ->wrap()
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(function (Builder $query) use ($search): void {
                        foreach (Locales::known() as $locale) {
                            $query->orWhere('slug->'.$locale, 'like', '%'.Str::slug($search, '-', $locale).'%');
                        }
                    })),
                TextColumn::make('category')
                    ->label(__('Konu'))
                    ->state(fn (BlogPost $record): ?string => $record->category?->translate('name', 'tr'))
                    ->badge()
                    ->color('gray'),
                TextColumn::make('author')
                    ->label(__('Yazar'))
                    ->state(fn (BlogPost $record): ?string => $record->author?->translate('name', 'tr'))
                    ->toggleable(),
                TextColumn::make('state')
                    ->label(__('Durum'))
                    ->state(fn (BlogPost $record): string => BlogPostForm::state($record))
                    ->formatStateUsing(fn (string $state): string => BlogPostForm::stateLabels()[$state])
                    ->badge()
                    ->color(fn (string $state): string => BlogPostForm::stateColor($state)),
                TextColumn::make('published_at')->label(__('Yayın Tarihi'))->dateTime('d.m.Y H:i')->sortable()->placeholder(__('Yok')),
                Toggles::column(BlogPostResource::class, 'is_featured', __('Öne Çıkan'))->toggleable(),
                TextColumn::make('reading_minutes')->label(__('Okuma'))->suffix(' '.__('dk'))->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('view_count')->label(__('Görüntülenme'))->numeric()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Trash::filter(),
                ...MissingTranslationFilter::all(),
                SelectFilter::make('blog_category_id')->label(__('Konu'))->options(fn (): array => Options::blogCategories()),
                SelectFilter::make('author_id')->label(__('Yazar'))->options(fn (): array => Options::authors()),
                SelectFilter::make('state')
                    ->label(__('Durum'))
                    ->options(BlogPostForm::stateLabels())
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'draft' => $query->whereNull('published_at'),
                        'scheduled' => $query->where('published_at', '>', now()),
                        'published' => $query->where('published_at', '<=', now()),
                        default => $query,
                    }),
                TernaryFilter::make('is_featured')->label(__('Öne Çıkan')),
            ])
            ->recordActions([
                Trash::restore(),
                Trash::forceDelete(),
                ViewAction::make(),
                EditAction::make(),
                StorefrontAction::make(fn (BlogPost $record): ?string => BlogPostForm::state($record) === 'published' ? $record->url : null),
                Duplicate::post(BlogPostResource::class),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    ...Trash::bulkActions(),
                    BulkAction::make('publish')
                        ->label(__('Şimdi Yayınla'))
                        ->icon(Heroicon::OutlinedEye)
                        ->requiresConfirmation()
                        ->authorize(fn (): bool => BlogPostResource::allows('update'))
                        ->action(BulkUndo::wrap(['published_at'], ':count yazı yayınlandı.', fn (Collection $records): int => $records
                            ->filter(fn (BlogPost $post): bool => BlogPostForm::state($post) !== 'published')
                            ->each(fn (BlogPost $post) => $post->update(['published_at' => now()]))
                            ->count()))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('draft')
                        ->label(__('Taslağa Al'))
                        ->icon(Heroicon::OutlinedEyeSlash)
                        ->requiresConfirmation()
                        ->authorize(fn (): bool => BlogPostResource::allows('update'))
                        ->action(BulkUndo::wrap(['published_at'], ':count yazı taslağa alındı.', fn (Collection $records): int => $records->each(fn (BlogPost $post) => $post->update(['published_at' => null]))->count()))
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
