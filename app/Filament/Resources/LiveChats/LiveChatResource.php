<?php

namespace App\Filament\Resources\LiveChats;

use App\Enums\ConversationState;
use App\Filament\Resources\LiveChats\Pages\AnswerLiveChat;
use App\Filament\Resources\LiveChats\Pages\ListLiveChats;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Resources\Shared\Display;
use App\Filament\Resources\Shared\PanelRoles;
use App\Models\AssistantConversation;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Live support (docs/30-operations/70-live-support.md): the conversations
 * the assistant handed over, the queue first; a waiting customer stays
 * listed when the contact request is deleted. The page of one answers it
 * (App\Domain\Assistant\LiveSupport); nothing is created or edited here.
 */
class LiveChatResource extends Resource
{
    use AuthorizesByRole;

    protected static ?string $model = AssistantConversation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'live-chats';

    protected static ?string $recordRouteKeyName = 'token';

    protected static function roleAbilities(): array
    {
        return [
            'viewAny' => PanelRoles::STAFF,
            'view' => PanelRoles::STAFF,
        ];
    }

    public static function getModelLabel(): string
    {
        return __('Canlı Görüşme');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Canlı Destek');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Destek');
    }

    public static function getNavigationBadge(): ?string
    {
        $waiting = AssistantConversation::query()->where('state', ConversationState::Queued)->count();

        return $waiting > 0 ? number_text($waiting) : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return __('Sırada bekleyen görüşmeler');
    }

    /** @return Builder<AssistantConversation> */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where(fn (Builder $query): Builder => $query
                ->whereNotNull('contact_request_id')
                ->orWhereIn('state', [ConversationState::Queued, ConversationState::Agent]))
            ->with(['user', 'agent', 'contactRequest']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->poll('10s')
            ->columns([
                TextColumn::make('state')->label(__('Durum'))->badge(),
                TextColumn::make('user.full_name')
                    ->label(__('Müşteri'))
                    ->description(fn (AssistantConversation $record): ?string => $record->user?->email)
                    ->placeholder(__('Yok'))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('user', fn (Builder $user): Builder => $user
                        ->where('email', 'like', "%{$search}%")
                        ->orWhere('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%"))),
                TextColumn::make('contactRequest.number')->label(__('Numara'))->fontFamily(FontFamily::Mono)->placeholder(__('Yok'))->searchable()->toggleable(),
                TextColumn::make('last')
                    ->label(__('Son Mesaj'))
                    ->state(fn (AssistantConversation $record): ?string => collect($record->messages)
                        ->whereIn('who', ['customer', 'agent'])
                        ->last()['text'] ?? null)
                    ->limit(70)
                    ->placeholder(__('Yok')),
                TextColumn::make('agent.full_name')->label(__('Temsilci'))->placeholder(__('Yok'))->toggleable(),
                TextColumn::make('queued_at')
                    ->label(__('Sıraya Girdi'))
                    ->formatStateUsing(fn ($state): ?string => Display::dateTime($state))
                    ->placeholder(__('Yok'))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->label(__('Son Hareket'))
                    ->formatStateUsing(fn ($state): ?string => Display::dateTime($state))
                    ->toggleable(),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query
                ->orderByRaw("case state when 'queued' then 0 when 'agent' then 1 else 2 end")
                ->orderByRaw("case state when 'queued' then queued_at end")
                ->orderByDesc('updated_at'))
            ->filters([
                SelectFilter::make('state')
                    ->label(__('Durum'))
                    ->multiple()
                    ->options(ConversationState::class)
                    ->default([ConversationState::Queued->value, ConversationState::Agent->value]),
            ])
            ->recordActions([
                Action::make('open')
                    ->label(__('Görüşmeyi Aç'))
                    ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                    ->url(fn (AssistantConversation $record): string => self::getUrl('view', ['record' => $record])),
            ])
            ->recordUrl(fn (AssistantConversation $record): string => self::getUrl('view', ['record' => $record]))
            ->emptyStateHeading(__('Süren görüşme yok'))
            ->emptyStateDescription(__('Temsilci isteyen müşteriler burada sırayla görünür.'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLiveChats::route('/'),
            'view' => AnswerLiveChat::route('/{record}'),
        ];
    }
}
