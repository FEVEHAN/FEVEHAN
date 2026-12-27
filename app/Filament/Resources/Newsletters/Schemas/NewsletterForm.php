<?php

namespace App\Filament\Resources\Newsletters\Schemas;

use App\Domain\Media\ImageVariants;
use App\Domain\Newsletter\AudienceQuery;
use App\Enums\NewsletterAudience;
use App\Filament\Resources\Campaigns\Schemas\CampaignForm;
use App\Filament\Support\ContentFields;
use App\Filament\Support\Fields;
use App\Filament\Support\Options;
use App\Filament\Support\RichText;
use App\Support\Localization\Locales;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rule;

class NewsletterForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Kime'))
                ->description(__('Abonelikten çıkanlara hiçbir seçimde gönderilmez. İki grupta birden olan kişiye bir kez gider.'))
                ->columnSpanFull()
                ->schema([
                    CheckboxList::make('audiences')
                        ->label(__('Alıcılar'))
                        ->options(fn (Get $get): array => collect(NewsletterAudience::cases())
                            ->mapWithKeys(fn (NewsletterAudience $audience): array => [
                                $audience->value => $audience->label().' ('.number_text((new AudienceQuery([$audience], self::locale($get)))->count()).')',
                            ])->all())
                        ->descriptions(collect(NewsletterAudience::cases())
                            ->mapWithKeys(fn (NewsletterAudience $audience): array => [$audience->value => $audience->description()])->all())
                        ->columns(['default' => 1, 'md' => 3])
                        ->bulkToggleable()
                        ->default([NewsletterAudience::Confirmed->value])
                        ->required()
                        ->live(),
                    TextEntry::make('audience_total')
                        ->label(__('Toplam Alıcı'))
                        ->state(fn (Get $get): string => trans_choice(':count kişi', self::total($get), ['count' => number_text(self::total($get))])),
                    TextEntry::make('pending_warning')
                        ->hiddenLabel()
                        ->color('warning')
                        ->state(__('Bülten sayfasında “Bağlantıya basmadan size kampanya e-postası göndermeyiz” yazıyor. Onay bekleyenlere göndermek bu sözle çelişir ve izin şikâyetine yol açabilir.'))
                        ->visible(fn (Get $get): bool => in_array(NewsletterAudience::Pending->value, (array) $get('audiences'), true)),
                    Select::make('locale')
                        ->label(__('Dil'))
                        ->options(fn (): array => Fields::localeOptions(true))
                        ->default(Locales::DEFAULT)
                        ->selectablePlaceholder(false)
                        ->required()
                        ->live()
                        ->helperText(__('Bülten yalnız bu dili seçmiş kişilere gider.'))
                        ->visible(fn (): bool => count(Locales::all()) > 1),
                ]),
            Section::make(__('Konu'))
                ->description(__('“{ad}” yazdığınız yere kişinin adı gelir; adı bilinmiyorsa boş geçilir. Örnek: “Merhaba {ad},”'))
                ->columns(['default' => 1, 'md' => 2])
                ->columnSpanFull()
                ->schema([
                    TextInput::make('subject')
                        ->label(__('E-posta Konusu'))
                        ->required()
                        ->maxLength(120)
                        ->helperText(__('Telefonda ilk 40 harf kadarı görünür.')),
                    TextInput::make('preheader')
                        ->label(__('Ön İzleme Metni'))
                        ->maxLength(140)
                        ->helperText(__('Gelen kutusunda konunun yanında görünür. Boşsa metnin başı kullanılır.')),
                ]),
            Section::make(__('İçerik'))
                ->columns(['default' => 1, 'md' => 2])
                ->columnSpanFull()
                ->schema([
                    TextInput::make('heading')
                        ->label(__('Başlık'))
                        ->maxLength(120)
                        ->columnSpanFull(),
                    FileUpload::make('image')
                        ->label(__('Görsel'))
                        ->disk(ImageVariants::DISK)
                        ->directory('newsletters')
                        ->image()
                        ->acceptedFileTypes(['image/jpeg', 'image/png'])
                        ->maxSize(5120)
                        ->rule(Rule::dimensions()->minWidth(600)->maxWidth(8000))
                        ->validationMessages(['dimensions' => __('Görsel en az 600, en çok 8000 piksel genişliğinde olmalı.')])
                        ->automaticallyResizeImagesMode('contain')
                        ->automaticallyResizeImagesToWidth('1200')
                        ->automaticallyUpscaleImagesWhenResizing(false)
                        ->imageEditor()
                        ->preventFilePathTampering()
                        ->live()
                        ->helperText(__('JPEG ya da PNG, en az 600 piksel genişlik.')),
                    TextInput::make('image_alt')
                        ->label(__('Görsel Açıklaması'))
                        ->maxLength(160)
                        ->required(fn (Get $get): bool => filled($get('image')))
                        ->helperText(__('Görseli kapalı olan e-posta programlarında bunun yerine görünür.')),
                    ContentFields::editor('body')
                        ->hiddenLabel(false)
                        ->label(__('Metin'))
                        ->toolbarButtons([
                            ['h2', 'h3'],
                            ['bold', 'italic', 'underline', 'link'],
                            ['bulletList', 'orderedList', 'blockquote', 'horizontalRule'],
                            ['undo', 'redo'],
                        ])
                        ->extraInputAttributes(['style' => 'min-height: 14rem;'])
                        ->required()
                        ->columnSpanFull(),
                ]),
            Section::make(__('Ürün, Kupon ve Düğme'))
                ->description(__('Hepsi isteğe bağlıdır; metnin altında bu sırayla görünür: kupon, ürünler, düğme.'))
                ->columns(['default' => 1, 'md' => 2])
                ->columnSpanFull()
                ->schema([
                    Select::make('coupon_code')
                        ->label(__('Kupon Kodu'))
                        ->options(fn (): array => Options::couponCodes())
                        ->searchable()
                        ->placeholder(__('Kuponsuz')),
                    Select::make('product_ids')
                        ->label(__('Ürünler'))
                        ->options(fn (): array => Options::products())
                        ->multiple()
                        ->searchable()
                        ->reorderable()
                        ->maxItems(6)
                        ->helperText(__('En çok 6 ürün; görseli, adı ve güncel fiyatıyla görünür.')),
                    TextInput::make('button_label')
                        ->label(__('Düğme Metni'))
                        ->maxLength(40)
                        ->requiredWith('button_url'),
                    TextInput::make('button_url')
                        ->label(__('Düğme Adresi'))
                        ->maxLength(255)
                        ->regex(CampaignForm::CTA_URL)
                        ->placeholder('/mum/')
                        ->requiredWith('button_label')
                        ->helperText(__('“/” ile başlayan site içi yol ya da “https://” ile başlayan adres.')),
                ]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function prepare(array $data): array
    {
        $data['body'] = RichText::clean($data['body'] ?? null) ?? '';
        $data['audiences'] = array_values((array) ($data['audiences'] ?? []));
        $data['product_ids'] = array_values(array_map('intval', (array) ($data['product_ids'] ?? []))) ?: null;

        return $data;
    }

    private static function total(Get $get): int
    {
        $audiences = array_values(array_filter(array_map(
            fn (mixed $value): ?NewsletterAudience => NewsletterAudience::tryFrom((string) $value),
            (array) $get('audiences'),
        )));

        return (new AudienceQuery($audiences, self::locale($get)))->count();
    }

    private static function locale(Get $get): string
    {
        return (string) ($get('locale') ?: Locales::DEFAULT);
    }
}
