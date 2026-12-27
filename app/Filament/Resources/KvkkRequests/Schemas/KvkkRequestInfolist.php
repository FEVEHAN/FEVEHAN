<?php

namespace App\Filament\Resources\KvkkRequests\Schemas;

use App\Filament\Resources\ContactRequests\Support\AttachmentDownload;
use App\Filament\Resources\ContactRequests\Support\InboxLinks;
use App\Filament\Resources\KvkkRequests\KvkkRequestResource;
use App\Filament\Resources\KvkkRequests\Support\KvkkLabels;
use App\Filament\Resources\Shared\Display;
use App\Filament\Support\Fields;
use App\Models\KvkkRequest;
use App\Support\Format;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;

class KvkkRequestInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make(__('Başvuru'))
                    ->columnSpan(2)
                    ->columns(2)
                    ->schema([
                        TextEntry::make('requests')
                            ->label(__('Talep Edilen Haklar'))
                            ->state(fn (KvkkRequest $record): array => KvkkLabels::rights($record))
                            ->bulleted()
                            ->columnSpanFull(),
                        TextEntry::make('details')
                            ->label(__('Açıklama'))
                            ->extraAttributes(['class' => 'whitespace-pre-line'])
                            ->columnSpanFull(),
                        TextEntry::make('relation')
                            ->label(__('Şirketle İlişkisi'))
                            ->formatStateUsing(fn (?string $state): ?string => KvkkLabels::relation($state)),
                        TextEntry::make('reply_by')
                            ->label(__('Yanıt Yolu'))
                            ->formatStateUsing(fn (?string $state): ?string => KvkkLabels::replyBy($state)),
                        TextEntry::make('attachment_names')
                            ->label(__('Ekler'))
                            ->state(fn (KvkkRequest $record): array => array_column(AttachmentDownload::files($record), 'name'))
                            ->bulleted()
                            ->placeholder(__('Ek yok'))
                            ->columnSpanFull(),
                    ]),
                Section::make(__('Süre'))
                    ->columnSpan(1)
                    ->schema([
                        TextEntry::make('status')
                            ->label(__('Durum'))
                            ->badge(),
                        TextEntry::make('created_at')
                            ->label(__('Başvuru Tarihi'))
                            ->formatStateUsing(fn ($state): ?string => Display::dateTime($state)),
                        TextEntry::make('due_at')
                            ->label(__('Son Gün'))
                            ->formatStateUsing(fn ($state): ?string => Display::date($state))
                            ->placeholder(__('Yok')),
                        TextEntry::make('deadline')
                            ->label(__('Kalan Süre'))
                            ->state(fn (KvkkRequest $record): ?string => KvkkRequestResource::deadlineLabel($record))
                            ->badge()
                            ->color(fn (KvkkRequest $record): string => KvkkRequestResource::deadlineColor($record))
                            ->placeholder(__('Yok')),
                        TextEntry::make('answered_at')
                            ->label(__('Yanıtlandı'))
                            ->formatStateUsing(fn ($state): ?string => Display::dateTime($state))
                            ->placeholder(__('Yok')),
                    ]),
                Section::make(__('Başvuran'))
                    ->columnSpanFull()
                    ->columns(3)
                    ->schema([
                        TextEntry::make('name')
                            ->label(__('Ad Soyad')),
                        TextEntry::make('masked_identity')
                            ->label(__('Kimlik Numarası'))
                            ->state(fn (KvkkRequest $record): ?string => Format::maskedIdentity($record->national_id))
                            ->fontFamily(FontFamily::Mono)
                            ->visible(fn (): bool => KvkkRequestResource::allows('revealIdentity')),
                        TextEntry::make('email')
                            ->label(__('E-posta'))
                            ->copyable()
                            ->url(fn (KvkkRequest $record): string => 'mailto:'.$record->email),
                        TextEntry::make('phone')
                            ->label(__('Telefon'))
                            ->placeholder(__('Yok')),
                        TextEntry::make('address')
                            ->label(__('Adres'))
                            ->extraAttributes(['class' => 'whitespace-pre-line'])
                            ->placeholder(__('Yok')),
                        TextEntry::make('user.full_name')
                            ->label(__('Müşteri Hesabı'))
                            ->placeholder(__('Hesapsız'))
                            ->url(fn (KvkkRequest $record): ?string => InboxLinks::customer($record->user)),
                        TextEntry::make('locale')
                            ->label(__('Dil'))
                            ->formatStateUsing(fn (?string $state): ?string => filled($state) ? Fields::localeLabel($state) : $state),
                        TextEntry::make('ip_address')
                            ->label(__('IP Adresi'))
                            ->fontFamily(FontFamily::Mono)
                            ->placeholder(__('Yok'))
                            ->visible(fn (): bool => KvkkRequestResource::allows('viewIpAddress')),
                    ]),
            ]);
    }
}
