<?php

namespace App\Filament\Resources\NewsletterSubscribers\Tables;

use App\Filament\Resources\NewsletterSubscribers\NewsletterSubscriberResource;
use App\Filament\Resources\Shared\Display;
use App\Models\NewsletterSubscriber;
use App\Support\Localization\Locales;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class NewsletterSubscribersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('email')
                    ->label(__('E-posta'))
                    ->searchable()
                    ->copyable()
                    ->copyMessage(__('E-posta kopyalandı.')),
                TextColumn::make('first_name')
                    ->label(__('Ad'))
                    ->placeholder(__('Yok'))
                    ->searchable(),
                TextColumn::make('locale')
                    ->label(__('Dil'))
                    ->formatStateUsing(fn (string $state): string => mb_strtoupper($state)),
                TextColumn::make('source')
                    ->label(__('Kaynak'))
                    ->formatStateUsing(fn (?string $state): ?string => NewsletterSubscriberResource::sourceLabel($state))
                    ->placeholder(__('Yok')),
                TextColumn::make('status')
                    ->label(__('Durum'))
                    ->badge()
                    ->state(fn (NewsletterSubscriber $record): string => NewsletterSubscriberResource::status($record)[0])
                    ->color(fn (NewsletterSubscriber $record): string => NewsletterSubscriberResource::status($record)[1]),
                TextColumn::make('consented_at')
                    ->label(__('İzin Tarihi'))
                    ->formatStateUsing(fn (mixed $state): ?string => Display::dateTime($state))
                    ->placeholder(__('Yok'))
                    ->sortable(),
                TextColumn::make('confirmed_at')
                    ->label(__('Onay Tarihi'))
                    ->formatStateUsing(fn (mixed $state): ?string => Display::dateTime($state))
                    ->placeholder(__('Yok'))
                    ->sortable(),
                TextColumn::make('unsubscribed_at')
                    ->label(__('Ayrılma Tarihi'))
                    ->formatStateUsing(fn (mixed $state): ?string => Display::dateTime($state))
                    ->placeholder(__('Yok'))
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Durum'))
                    ->options([
                        'active' => __('Etkin'),
                        'pending' => __('Onay Bekliyor'),
                        'unsubscribed' => __('Ayrıldı'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'active' => $query->active(),
                        'pending' => $query->whereNull('confirmed_at')->whereNull('unsubscribed_at'),
                        'unsubscribed' => $query->whereNotNull('unsubscribed_at'),
                        default => $query,
                    }),
                SelectFilter::make('locale')
                    ->label(__('Dil'))
                    ->options(fn (): array => Locales::options()),
                SelectFilter::make('source')
                    ->label(__('Kaynak'))
                    ->options(fn (): array => NewsletterSubscriber::query()
                        ->whereNotNull('source')
                        ->distinct()
                        ->orderBy('source')
                        ->pluck('source')
                        ->mapWithKeys(fn (string $source): array => [$source => NewsletterSubscriberResource::sourceLabel($source)])
                        ->all()),
                Filter::make('created_at')
                    ->label(__('Kayıt Tarihi'))
                    ->schema([
                        DatePicker::make('from')->label(__('Kayıt tarihi, başlangıç')),
                        DatePicker::make('until')->label(__('Kayıt tarihi, bitiş')),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date) => $query->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, string $date) => $query->whereDate('created_at', '<=', $date)))
                    ->indicateUsing(fn (array $data): array => array_filter([
                        'from' => filled($data['from'] ?? null) ? __('Kayıt :date ve sonrası', ['date' => Display::date($data['from'])]) : null,
                        'until' => filled($data['until'] ?? null) ? __('Kayıt :date ve öncesi', ['date' => Display::date($data['until'])]) : null,
                    ])),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('unsubscribe')
                    ->label(__('Aboneliği Bitir'))
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(__('Aboneliği Bitir'))
                    ->modalDescription(__('Bu adrese bülten gönderilmez. Kişi isterse yeniden kaydolabilir.'))
                    ->modalSubmitActionLabel(__('Aboneliği Bitir'))
                    ->visible(fn (NewsletterSubscriber $record): bool => $record->unsubscribed_at === null && NewsletterSubscriberResource::allows('unsubscribe'))
                    ->authorize(fn (): bool => NewsletterSubscriberResource::allows('unsubscribe'))
                    ->action(function (NewsletterSubscriber $record): void {
                        $record->forceFill(['unsubscribed_at' => now()])->save();

                        Notification::make()->success()->title(__('Abonelik bitirildi.'))->send();
                    }),
            ]);
    }
}
