<?php

namespace App\Filament\Resources\FormSubmissions\Schemas;

use App\Filament\Resources\ContactRequests\Support\AttachmentDownload;
use App\Filament\Resources\ContactRequests\Support\InboxLinks;
use App\Filament\Resources\FormSubmissions\FormSubmissionResource;
use App\Filament\Resources\FormSubmissions\Support\FormAnswers;
use App\Filament\Resources\Shared\Display;
use App\Filament\Support\Fields;
use App\Models\FormSubmission;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;

class FormSubmissionInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make(__('Başvuru'))
                    ->columnSpan(2)
                    ->schema([
                        TextEntry::make('type')
                            ->label(__('Form'))
                            ->badge()
                            ->color('gray'),
                        KeyValueEntry::make('answers')
                            ->label(__('Yanıtlar'))
                            ->keyLabel(__('Alan'))
                            ->valueLabel(__('Yanıt'))
                            ->state(fn (FormSubmission $record): array => FormAnswers::for($record))
                            ->placeholder(__('Yok')),
                        TextEntry::make('attachment_names')
                            ->label(__('Ekler'))
                            ->state(fn (FormSubmission $record): array => array_column(AttachmentDownload::files($record), 'name'))
                            ->bulleted()
                            ->placeholder(__('Ek yok')),
                    ]),
                Section::make(__('Durum'))
                    ->columnSpan(1)
                    ->schema([
                        TextEntry::make('status')
                            ->label(__('Durum'))
                            ->badge(),
                        TextEntry::make('created_at')
                            ->label(__('Alındı'))
                            ->formatStateUsing(fn ($state): ?string => Display::dateTime($state)),
                        TextEntry::make('answered_at')
                            ->label(__('Yanıtlandı'))
                            ->formatStateUsing(fn ($state): ?string => Display::dateTime($state))
                            ->placeholder(__('Yok')),
                        TextEntry::make('ip_address')
                            ->label(__('IP Adresi'))
                            ->fontFamily(FontFamily::Mono)
                            ->placeholder(__('Yok'))
                            ->visible(fn (): bool => FormSubmissionResource::allows('viewIpAddress')),
                    ]),
                Section::make(__('Gönderen'))
                    ->columnSpanFull()
                    ->columns(3)
                    ->schema([
                        TextEntry::make('name')
                            ->label(__('Ad Soyad'))
                            ->placeholder(__('Yok')),
                        TextEntry::make('email')
                            ->label(__('E-posta'))
                            ->copyable()
                            ->placeholder(__('Yok'))
                            ->url(fn (FormSubmission $record): ?string => filled($record->email) ? 'mailto:'.$record->email : null),
                        TextEntry::make('phone')
                            ->label(__('Telefon'))
                            ->placeholder(__('Yok')),
                        TextEntry::make('company')
                            ->label(__('Firma'))
                            ->placeholder(__('Yok')),
                        TextEntry::make('user.full_name')
                            ->label(__('Müşteri Hesabı'))
                            ->placeholder(__('Hesapsız'))
                            ->url(fn (FormSubmission $record): ?string => InboxLinks::customer($record->user)),
                        TextEntry::make('locale')
                            ->label(__('Dil'))
                            ->formatStateUsing(fn (?string $state): ?string => filled($state) ? Fields::localeLabel($state) : $state),
                    ]),
            ]);
    }
}
