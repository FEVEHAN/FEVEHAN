<?php

namespace App\Filament\Resources\Reviews;

use App\Enums\ReviewStatus;
use App\Filament\Resources\Reviews\Pages\ListReviews;
use App\Filament\Resources\Reviews\Pages\ViewReview;
use App\Filament\Resources\Reviews\Schemas\ReviewInfolist;
use App\Filament\Resources\Reviews\Tables\ReviewsTable;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Support\CatalogRoles;
use App\Models\Review;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

/**
 * Review moderation (docs/40-blueprints/reviews.md): reviews are written
 * by customers and never edited here; they are published, rejected with
 * a reason, answered or taken down.
 */
class ReviewResource extends Resource
{
    use AuthorizesByRole;

    protected static ?string $model = Review::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    protected static ?int $navigationSort = 2;

    public static function getModelLabel(): string
    {
        return __('Değerlendirme');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Değerlendirmeler');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Müşteriler');
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = Review::query()->where('status', ReviewStatus::Pending)->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return __('Onay bekleyen değerlendirme');
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof Review
            ? __(':author, :product', ['author' => $record->author_name, 'product' => $record->product?->translate('name', 'tr')])
            : static::getModelLabel();
    }

    protected static function roleAbilities(): array
    {
        return CatalogRoles::moderated();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return ReviewInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ReviewsTable::configure($table);
    }

    /** @return array<int, string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['author_name', 'title', 'body'];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReviews::route('/'),
            'view' => ViewReview::route('/{record}'),
        ];
    }
}
