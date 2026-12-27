<?php

namespace App\Filament\Resources\ProductQuestions;

use App\Enums\ReviewStatus;
use App\Filament\Resources\ProductQuestions\Pages\ListProductQuestions;
use App\Filament\Resources\ProductQuestions\Pages\ViewProductQuestion;
use App\Filament\Resources\ProductQuestions\Schemas\ProductQuestionInfolist;
use App\Filament\Resources\ProductQuestions\Tables\ProductQuestionsTable;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Support\CatalogRoles;
use App\Models\ProductQuestion;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Product questions (docs/40-blueprints/product-questions.md): asked on
 * the product page, answered and published here; the question itself is
 * the customer's and is not edited.
 */
class ProductQuestionResource extends Resource
{
    use AuthorizesByRole;

    protected static ?string $model = ProductQuestion::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQuestionMarkCircle;

    protected static ?int $navigationSort = 3;

    public static function getModelLabel(): string
    {
        return __('Ürün Sorusu');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Ürün Soruları');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Müşteriler');
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = ProductQuestion::query()->where('status', ReviewStatus::Pending)->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return __('Yanıt bekleyen soru');
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof ProductQuestion ? Str::limit((string) $record->question, 60) : static::getModelLabel();
    }

    protected static function roleAbilities(): array
    {
        return CatalogRoles::moderated();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** Answers the question and, unless held back, publishes it under the product. */
    public static function answerAction(): Action
    {
        return Action::make('answer')
            ->label(fn (ProductQuestion $record): string => filled($record->answer) ? __('Yanıtı Düzenle') : __('Yanıtla'))
            ->icon(Heroicon::OutlinedChatBubbleLeftRight)
            ->color('primary')
            ->visible(fn (ProductQuestion $record): bool => $record->status !== ReviewStatus::Removed)
            ->authorize(fn (): bool => static::allows('moderate'))
            ->modalHeading(fn (ProductQuestion $record): string => Str::limit((string) $record->question, 80))
            ->fillForm(fn (ProductQuestion $record): array => [
                'answer' => $record->answer,
                'publish' => $record->status !== ReviewStatus::Rejected,
            ])
            ->schema([
                Textarea::make('answer')->label(__('Yanıt'))->required()->rows(5)->maxLength(2000),
                Toggle::make('publish')
                    ->label(__('Ürün sayfasında yayınla.'))
                    ->helperText(__('Kapalıysa yanıt kaydedilir ama soru gösterilmez.')),
            ])
            ->action(function (ProductQuestion $record, array $data): void {
                $record->forceFill([
                    'answer' => trim((string) $data['answer']),
                    'answered_at' => $record->answered_at ?? now(),
                    'status' => $data['publish'] ? ReviewStatus::Published : ReviewStatus::Pending,
                ])->save();

                Notification::make()
                    ->success()
                    ->title($data['publish'] ? __('Yanıt yayınlandı.') : __('Yanıt kaydedildi.'))
                    ->send();
            });
    }

    /** Leaves the question unpublished (spam, personal data, off topic). */
    public static function rejectAction(): Action
    {
        return Action::make('reject')
            ->label(__('Yayınlama'))
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->visible(fn (ProductQuestion $record): bool => in_array($record->status, [ReviewStatus::Pending, ReviewStatus::Published], true))
            ->authorize(fn (): bool => static::allows('moderate'))
            ->requiresConfirmation()
            ->modalDescription(__('Soru ürün sayfasında gösterilmez; reklam, kişisel veri ya da ürünle ilgisiz sorular için kullanın.'))
            ->action(function (ProductQuestion $record): void {
                $record->forceFill(['status' => ReviewStatus::Rejected])->save();

                Notification::make()->success()->title(__('Soru yayınlanmayacak.'))->send();
            });
    }

    public static function infolist(Schema $schema): Schema
    {
        return ProductQuestionInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProductQuestionsTable::configure($table);
    }

    /** @return array<int, string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['question', 'author_name', 'email'];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProductQuestions::route('/'),
            'view' => ViewProductQuestion::route('/{record}'),
        ];
    }
}
