<?php

namespace App\Filament\Resources\Campaigns\Schemas;

use App\Filament\Support\Fields;
use App\Models\Campaign;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CampaignInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Kampanya'))
                    ->columns(['default' => 1, 'md' => 3])
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('name_tr')->label(__('Ad (Türkçe)'))->state(fn (Campaign $record): string => (string) $record->translate('name', 'tr')),
                        ...Fields::otherLanguageEntries('name', __('Ad')),
                        TextEntry::make('state')
                            ->label(__('Durum'))
                            ->state(fn (Campaign $record): string => CampaignForm::state($record))
                            ->formatStateUsing(fn (string $state): string => CampaignForm::stateLabels()[$state])
                            ->badge()
                            ->color(fn (string $state): string => CampaignForm::stateColor($state)),
                        TextEntry::make('starts_at')->label(__('Başlangıç'))->dateTime('d.m.Y H:i')->placeholder(__('Yok')),
                        TextEntry::make('ends_at')->label(__('Bitiş'))->dateTime('d.m.Y H:i')->placeholder(__('Yok')),
                        TextEntry::make('coupon_code')->label(__('Kupon Kodu'))->placeholder(__('Yok'))->copyable(),
                        IconEntry::make('is_active')->label(__('Etkin'))->boolean(),
                        IconEntry::make('is_featured')->label(__('Öne Çıkan'))->boolean(),
                        TextEntry::make('period_label')->label(__('Dönem Etiketi'))->placeholder(__('Yok')),
                        TextEntry::make('lead')->label(__('Giriş'))->placeholder(__('Yok'))->columnSpanFull(),
                        TextEntry::make('cta')
                            ->label(__('Düğme'))
                            ->state(fn (Campaign $record): ?string => filled($record->translate('cta_label', 'tr')) ? $record->translate('cta_label', 'tr').' → '.$record->translate('cta_url', 'tr') : null)
                            ->placeholder(__('Yok'))
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
