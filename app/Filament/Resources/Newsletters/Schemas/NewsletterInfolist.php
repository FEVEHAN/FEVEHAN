<?php

namespace App\Filament\Resources\Newsletters\Schemas;

use App\Domain\Newsletter\Newsletters;
use App\Enums\NewsletterAudience;
use App\Enums\NewsletterStatus;
use App\Filament\Resources\Newsletters\Support\NewsletterPreview;
use App\Filament\Resources\NotificationLogs\Support\LogDetails;
use App\Filament\Resources\Shared\Display;
use App\Models\Newsletter;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class NewsletterInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Durum'))
                ->columns(['default' => 1, 'sm' => 2, 'md' => 4])
                ->columnSpanFull()
                ->poll(fn (Newsletter $record): ?string => $record->status === NewsletterStatus::Sending
                    || ($record->status === NewsletterStatus::Sent && Newsletters::figures($record)['queued'] > 0) ? '5s' : null)
                ->schema([
                    TextEntry::make('status')->label(__('Durum'))->badge(),
                    TextEntry::make('audiences')
                        ->label(__('Kime'))
                        ->state(fn (Newsletter $record): string => self::audiences($record)),
                    TextEntry::make('scheduled_at')
                        ->label(__('Planlanan Zaman'))
                        ->formatStateUsing(fn ($state): ?string => Display::dateTime($state))
                        ->visible(fn (Newsletter $record): bool => $record->scheduled_at !== null),
                    TextEntry::make('started_at')
                        ->label(__('Gönderim Başlangıcı'))
                        ->formatStateUsing(fn ($state): ?string => Display::dateTime($state))
                        ->visible(fn (Newsletter $record): bool => $record->started_at !== null),
                    TextEntry::make('sender.full_name')
                        ->label(__('Gönderen'))
                        ->visible(fn (Newsletter $record): bool => $record->sender !== null),
                    TextEntry::make('recipients_total')
                        ->label(__('Alıcı'))
                        ->formatStateUsing(fn (int $state): string => number_text($state))
                        ->visible(fn (Newsletter $record): bool => $record->started_at !== null),
                    ...array_map(fn (string $key, string $label): TextEntry => TextEntry::make($key)
                        ->label($label)
                        ->state(fn (Newsletter $record): string => number_text(Newsletters::figures($record)[$key]))
                        ->visible(fn (Newsletter $record): bool => $record->started_at !== null),
                        ['sent', 'queued', 'failed', 'skipped'],
                        [__('Gönderildi'), __('Sırada'), __('Gönderilemedi'), __('Atlandı')]),
                    TextEntry::make('reasons')
                        ->label(__('Atlanma Nedeni'))
                        ->state(fn (Newsletter $record): string => collect(Newsletters::figures($record)['reasons'])
                            ->map(fn (int $count, string $reason): string => __(LogDetails::REASONS[$reason]).': '.number_text($count))->implode(', '))
                        ->visible(fn (Newsletter $record): bool => Newsletters::figures($record)['reasons'] !== [])
                        ->columnSpan(2),
                ]),
            Section::make(__('Ön İzleme'))
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('subject')->label(__('E-posta Konusu')),
                    TextEntry::make('preview')->hiddenLabel()->state(fn (Newsletter $record) => NewsletterPreview::frames($record)),
                ]),
        ]);
    }

    public static function audiences(Newsletter $newsletter): string
    {
        return implode(', ', array_map(fn (NewsletterAudience $audience): string => $audience->label(), $newsletter->audienceList()));
    }
}
