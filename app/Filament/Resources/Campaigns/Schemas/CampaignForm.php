<?php

namespace App\Filament\Resources\Campaigns\Schemas;

use App\Filament\Support\ContentFields;
use App\Filament\Support\Fields;
use App\Filament\Support\Options;
use App\Filament\Support\RichText;
use App\Models\Campaign;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CampaignForm
{
    /** A storefront path (/mum/) or an https address. */
    public const CTA_URL = '/^(\/(?!\/)[^\s]*|https:\/\/[^\s]+)$/';

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Group::make()->columnSpanFull()->schema(array_values(self::parts())),
            ]);
    }

    /**
     * The form in its parts, each under its Turkish name: the page shows them
     * one under the other, a new campaign walks through them as steps.
     *
     * @return array<string, Component>
     */
    public static function parts(): array
    {
        return [
            'Kampanya' => Group::make()->key('campaign')->schema([
                Section::make(__('Kampanya'))
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        Fields::nameAndSlug(Campaign::class, __('Kampanya Adı'), 120),
                        Fields::translatableTextarea('lead', __('Giriş'), 400, 2),
                        Fields::translatableText('period_label', __('Dönem Etiketi'), 60),
                        DateTimePicker::make('starts_at')
                            ->label(__('Başlangıç'))
                            ->native(false)
                            ->seconds(false)
                            ->dehydrateStateUsing(Fields::keepsSeconds('starts_at'))
                            ->displayFormat('d.m.Y H:i'),
                        DateTimePicker::make('ends_at')
                            ->label(__('Bitiş'))
                            ->native(false)
                            ->seconds(false)
                            ->dehydrateStateUsing(Fields::keepsSeconds('ends_at', dayEnd: true))
                            ->displayFormat('d.m.Y H:i')
                            ->after('starts_at'),
                        Select::make('coupon_code')
                            ->label(__('Kupon Kodu'))
                            ->options(fn (): array => Options::couponCodes())
                            ->searchable()
                            ->placeholder(__('Kuponsuz')),
                        TextInput::make('sort')->label(__('Sıralama'))->integer()->minValue(0)->maxValue(65535)->default(0),
                        Toggle::make('is_active')->label(__('Etkin'))->default(true),
                        Toggle::make('is_featured')->label(__('Öne Çıkan')),
                        Fields::shape(),
                        Fields::tone(),
                    ])
                    ->columnSpanFull(),
            ]),
            'Metin' => Section::make(__('Metin'))->columnSpanFull()->key('text')->schema([
                Fields::localeTabs('text', fn (string $locale): array => [
                    ContentFields::richText("body.{$locale}", __('Metin')),
                    ContentFields::richText("terms.{$locale}", __('Koşullar')),
                    TextInput::make("cta_label.{$locale}")->label(__('Düğme Metni'))->maxLength(40),
                    TextInput::make("cta_url.{$locale}")
                        ->label(__('Düğme Adresi'))
                        ->maxLength(255)
                        ->regex(self::CTA_URL)
                        ->placeholder($locale === 'tr' ? '/mum/' : '/en/candles/')
                        ->helperText(__('“/” ile başlayan site içi yol ya da “https://” ile başlayan adres.')),
                ]),
            ]),
            'SEO' => Group::make()->key('seo')->schema([Fields::seo()->collapsible(false)]),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function prepare(array $data): array
    {
        foreach (['body', 'terms'] as $attribute) {
            if (array_key_exists($attribute, $data)) {
                $data[$attribute] = RichText::cleanTranslations((array) $data[$attribute]);
            }
        }

        return $data;
    }

    /** Coming, running or ended, from the dates. */
    public static function state(Campaign $campaign): string
    {
        return match (true) {
            $campaign->starts_at !== null && $campaign->starts_at->isFuture() => 'upcoming',
            $campaign->ends_at !== null && $campaign->ends_at->isPast() => 'ended',
            default => 'running',
        };
    }

    /** @return array<string, string> */
    public static function stateLabels(): array
    {
        return [
            'upcoming' => __('Yakında'),
            'running' => __('Sürüyor'),
            'ended' => __('Bitti'),
        ];
    }

    public static function stateColor(string $state): string
    {
        return match ($state) {
            'running' => 'success',
            'upcoming' => 'info',
            default => 'gray',
        };
    }
}
