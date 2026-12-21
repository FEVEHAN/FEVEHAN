<?php

namespace App\Filament\Resources\BlogPosts\Schemas;

use App\Domain\Media\ImageVariants;
use App\Filament\Support\Fields;
use App\Models\BlogPost;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class BlogPostInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Yazı'))
                    ->columns(['default' => 1, 'md' => 3])
                    ->columnSpanFull()
                    ->schema([
                        ImageEntry::make('cover_image')
                            ->label(__('Kapak'))
                            ->state(fn (BlogPost $record): ?string => filled($record->cover_image) ? ImageVariants::previewUrl($record->cover_image, 480) : null)
                            ->imageHeight(120)
                            ->placeholder(__('Yok')),
                        TextEntry::make('title_tr')->label(__('Başlık (Türkçe)'))->state(fn (BlogPost $record): string => (string) $record->translate('title', 'tr')),
                        ...Fields::otherLanguageEntries('title', __('Başlık')),
                        TextEntry::make('category')->label(__('Konu'))->state(fn (BlogPost $record): ?string => $record->category?->translate('name', 'tr')),
                        TextEntry::make('author')->label(__('Yazar'))->state(fn (BlogPost $record): ?string => $record->author?->translate('name', 'tr')),
                        TextEntry::make('state')
                            ->label(__('Durum'))
                            ->state(fn (BlogPost $record): string => BlogPostForm::state($record))
                            ->formatStateUsing(fn (string $state): string => BlogPostForm::stateLabels()[$state])
                            ->badge()
                            ->color(fn (string $state): string => BlogPostForm::stateColor($state)),
                        TextEntry::make('published_at')->label(__('Yayın Tarihi'))->dateTime('d.m.Y H:i')->placeholder(__('Yok')),
                        TextEntry::make('revised_at')->label(__('Güncelleme Tarihi'))->dateTime('d.m.Y H:i')->placeholder(__('Yok')),
                        TextEntry::make('reading_minutes')->label(__('Okuma Süresi'))->suffix(' '.__('dk')),
                        IconEntry::make('is_featured')->label(__('Öne Çıkan'))->boolean(),
                        TextEntry::make('view_count')->label(__('Görüntülenme'))->numeric(),
                        TextEntry::make('excerpt')->label(__('Özet'))->placeholder(__('Yok'))->columnSpanFull(),
                        TextEntry::make('products')
                            ->label(__('Yazıdaki Ürünler'))
                            ->state(fn (BlogPost $record): array => $record->products->map(fn ($product): string => (string) $product->translate('name', 'tr'))->all())
                            ->badge()
                            ->placeholder(__('Yok'))
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
