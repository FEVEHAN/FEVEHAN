<?php

namespace App\Filament\Resources\ServicePages\Settings;

use App\Domain\Content\Careers;
use App\Filament\Pages\SettingsPage;
use App\Filament\Support\Fields;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Str;

/**
 * İçerik › Kariyer: the open positions (setting "careers.jobs",
 * App\Domain\Content\Careers). Until saved, the page shows the built-in
 * positions; a list saved empty means no open position.
 */
final class CareersSettings
{
    public static function component(): Section
    {
        return Section::make(__('Açık Pozisyonlar'))
            ->description(__('Kariyer sayfasında ve arama motorları için iş ilanı verisinde görünür; bitiş gününün sonunda kendiliğinden kalkar. Başvurular Ayarlar › Şirket Bilgileri’ndeki kariyer adresine gelir.'))
            ->columnSpanFull()
            ->schema([
                Repeater::make('careers_jobs')
                    ->hiddenLabel()
                    ->schema([
                        TextInput::make('id')->label(__('Anahtar'))->required()->maxLength(60)->regex('/^[a-z0-9-]+$/')->distinct(),
                        Select::make('employment_type')
                            ->label(__('Çalışma Türü'))
                            ->options([
                                'FULL_TIME' => __('Tam Zamanlı'),
                                'PART_TIME' => __('Yarı Zamanlı'),
                                'CONTRACTOR' => __('Sözleşmeli'),
                                'TEMPORARY' => __('Geçici'),
                                'INTERN' => __('Stajyer'),
                            ])
                            ->required()
                            ->native(false),
                        Fields::translatableText('title', __('Pozisyon'), 120, required: true),
                        Fields::translatableText('employment', __('Çalışma Şekli (yazıyla)'), 80, required: true),
                        Fields::translatableText('location', __('Yer'), 80, required: true),
                        Fields::translatableText('start', __('Başlangıç'), 60, required: true),
                        Fields::translatableTextarea('description', __('Açıklama'), 600, 2, required: true),
                        DatePicker::make('posted')->label(__('İlan Tarihi'))->native(false)->displayFormat('d.m.Y')->required(),
                        DatePicker::make('valid_through')->label(__('Son Başvuru Günü'))->native(false)->displayFormat('d.m.Y')->required()->afterOrEqual('posted'),
                    ])
                    ->columns(['default' => 1, 'md' => 2])
                    ->itemLabel(fn (array $state): ?string => data_get($state, 'title.tr'))
                    ->reorderable()
                    ->collapsible()
                    ->defaultItems(0)
                    ->addActionLabel(__('Pozisyon Ekle')),
            ]);
    }

    /** @return list<array<string, mixed>> */
    public static function form(mixed $value): array
    {
        $jobs = is_array($value) ? $value : Careers::JOBS;

        return array_map(fn (array $job): array => [
            'id' => $job['id'] ?? Str::slug((string) data_get($job, 'title.tr')),
            'employment_type' => $job['employment_type'] ?? 'FULL_TIME',
            'title' => SettingsPage::textForm($job['title'] ?? null),
            'employment' => SettingsPage::textForm($job['employment'] ?? null),
            'location' => SettingsPage::textForm($job['location'] ?? null),
            'start' => SettingsPage::textForm($job['start'] ?? null),
            'description' => SettingsPage::textForm($job['description'] ?? null),
            'posted' => $job['posted'] ?? null,
            'valid_through' => $job['valid_through'] ?? null,
        ], array_values(array_filter($jobs, 'is_array')));
    }

    /** @return list<array<string, mixed>> */
    public static function setting(mixed $state): array
    {
        return array_values(array_map(fn (array $job): array => [
            'id' => (string) $job['id'],
            'title' => SettingsPage::text($job['title'] ?? null),
            'employment' => SettingsPage::text($job['employment'] ?? null),
            'employment_type' => (string) $job['employment_type'],
            'location' => SettingsPage::text($job['location'] ?? null),
            'start' => SettingsPage::text($job['start'] ?? null),
            'description' => SettingsPage::text($job['description'] ?? null),
            'posted' => substr((string) $job['posted'], 0, 10),
            'valid_through' => substr((string) $job['valid_through'], 0, 10),
        ], (array) $state));
    }
}
