<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Domain\Media\ImageVariants;
use App\Enums\Availability;
use App\Enums\GiftOccasion;
use App\Enums\NoteTier;
use App\Enums\ProductBadge;
use App\Enums\ProductStatus;
use App\Enums\ProductType;
use App\Enums\Room;
use App\Filament\Support\ContentFields;
use App\Filament\Support\Fields;
use App\Filament\Support\Options;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Localization\Locales;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * The product form (docs/40-blueprints/products.md): general, content,
 * notes, sizes and stock, photos, scent finder, sales options, SEO.
 */
class ProductForm
{
    private const STORED_PICTURES = 'stored-product-pictures';

    /** The icons a spec line can carry (the sprite's symbols). */
    public const SPEC_ICONS = ['drop', 'leaf', 'flame', 'refresh', 'percent', 'clock', 'box', 'globe'];

    /** Turkish keys of the note tiers' labels, translated into each language. */
    public const TIER_LABELS = ['top' => 'Üst Notalar', 'heart' => 'Orta Notalar', 'base' => 'Alt Notalar'];

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Group::make()->columnSpanFull()->schema(array_values(self::parts())),
            ]);
    }

    /**
     * The form in its parts, each under its Turkish name: the page shows them
     * one under the other, a new product walks through them as steps.
     *
     * @return array<string, Component>
     */
    public static function parts(): array
    {
        return [
            'Genel' => Group::make()->key('general')->schema(self::general()),
            'İçerik' => Group::make()->key('content')->schema(self::content()),
            'Notalar' => Section::make(__('Notalar'))->columnSpanFull()->key('notes')->schema(self::notes()),
            'Boylar ve Stok' => Section::make(__('Boylar ve Stok'))->columnSpanFull()->key('variants')->schema(self::variants()),
            'Görseller' => Section::make(__('Görseller'))->columnSpanFull()->key('images')->schema(self::images()),
            'Koku Bulucu' => Group::make()->key('finder')->schema(self::finder()),
            'SEO' => Group::make()->key('seo')->schema([Fields::seo()->collapsible(false)]),
        ];
    }

    /** @return array<int, mixed> */
    private static function general(): array
    {
        return [
            Callout::make(__('Ürün arşivde'))
                ->description(__('Arşivdeki ürün mağazada görünmez; siparişlerdeki ve raporlardaki kaydı korunur. Yeniden satmak için durumunu değiştirin.'))
                ->info()
                ->visible(fn (Get $get): bool => $get('status') === ProductStatus::Archived->value || $get('status') === ProductStatus::Archived)
                ->columnSpanFull(),
            Section::make(__('Ad ve Adres'))
                ->schema([Fields::nameAndSlug(Product::class, __('Ürün Adı'), 120)])
                ->columnSpanFull(),

            Section::make(__('Sınıflandırma'))
                ->columns(['default' => 1, 'md' => 2, 'xl' => 3])
                ->schema([
                    ProductTypeSelect::make(),
                    Hidden::make('type'),
                    Select::make('category_id')
                        ->label(__('Kategori'))
                        ->options(fn (): array => Options::categories())
                        ->searchable()
                        ->native(false),
                    Select::make('scent_id')
                        ->label(__('Koku Koleksiyonu'))
                        ->options(fn (): array => Options::scents())
                        ->searchable()
                        ->native(false)
                        ->helperText(__('Aynı kokunun mum, difüzör ve sprey gibi ürünlerini tek koleksiyonda toplar.')),
                    Select::make('scent_family_id')
                        ->label(__('Koku'))
                        ->options(fn (): array => Options::scentFamilies())
                        ->native(false),
                    Fields::translatableText('kind_name', __('Kart Türü Adı'), 60)
                        ->columnSpan(['default' => 1, 'md' => 2]),
                ])
                ->columnSpanFull(),

            Section::make(__('Yayın ve Satış'))
                ->columns(['default' => 1, 'md' => 2, 'xl' => 3])
                ->schema([
                    ToggleButtons::make('status')
                        ->label(__('Durum'))
                        ->options(ProductStatus::class)
                        ->default(ProductStatus::Draft->value)
                        ->inline()
                        ->required(),
                    DateTimePicker::make('published_at')
                        ->label(__('Yayın Zamanı'))
                        ->seconds(false)
                        ->dehydrateStateUsing(Fields::keepsSeconds('published_at'))
                        ->helperText(__('Boşsa ürün yayına alınmaz; ileri bir zaman ürünü o anda yayına alır.')),
                    Select::make('badge')
                        ->label(__('Rozet'))
                        ->options(ProductBadge::class)
                        ->placeholder(__('Rozet yok'))
                        ->native(false)
                        ->helperText(__('İndirim, tükendi ve ön sipariş rozetleri kendiliğinden gösterilir.')),
                    Select::make('availability')
                        ->label(__('Satış Durumu'))
                        ->options(Availability::class)
                        ->default(Availability::Available->value)
                        ->required()
                        ->live()
                        ->native(false),
                    DatePicker::make('available_at')
                        ->label(fn (Get $get): string => self::availabilityIs($get, Availability::Preorder) ? __('Gönderim Tarihi') : __('Satışa Çıkış Tarihi'))
                        ->visible(fn (Get $get): bool => self::availabilityIs($get, Availability::Preorder, Availability::Upcoming))
                        ->required(fn (Get $get): bool => self::availabilityIs($get, Availability::Preorder, Availability::Upcoming))
                        ->helperText(__('Bu gün saat 09:00’da ürün kendiliğinden satışa açılır ve bekleyenlere haber verilir.'))
                        ->native(false)
                        ->displayFormat('d.m.Y'),
                    TextInput::make('sort')
                        ->label(__('Sıralama'))
                        ->integer()
                        ->minValue(0)
                        ->maxValue(65535)
                        ->default(0),
                    Toggle::make('is_subscribable')
                        ->label(__('Abonelikle alınabilir.'))
                        ->helperText(__('Ürün sayfasında “Abone Ol ve Kazan” seçeneği görünür.')),
                    TextInput::make('max_installments')
                        ->label(__('En Çok Taksit'))
                        ->helperText(__('Boşsa ürünün kendi sınırı yoktur; 1 yalnız tek çekim demektir. Sepette en düşük sınır geçerlidir.'))
                        ->integer()
                        ->minValue(1)
                        ->maxValue(12),
                    Toggle::make('is_personalizable')
                        ->label(__('Kişiye Özel Etiket'))
                        ->helperText(__('Ürün sayfasında etiket yazdırma seçeneği görünür.')),
                ])
                ->columnSpanFull(),

            Section::make(__('Maket'))
                ->description(__('Ürünün fotoğrafı yokken gösterilen çizim.'))
                ->columns(['default' => 1, 'md' => 3])
                ->schema([
                    Fields::shape(),
                    Fields::tone(),
                    Fields::tone('alt_tone', __('İkinci Ton')),
                ])
                ->collapsible()
                ->columnSpanFull(),
        ];
    }

    /** @return array<int, mixed> */
    private static function content(): array
    {
        return [
            Section::make(__('Metinler'))
                ->schema([
                    Fields::translatableText('notes_summary', __('Nota Özeti'), 160),
                    Fields::translatableRichText('summary', __('Kısa Özet'), 300),
                    Fields::translatableRichText('description', __('Açıklama'), 5000),
                ])
                ->columnSpanFull(),

            Section::make(__('Ayrıntılar'))
                ->description(__('Ürün sayfasının “Özellikler”, “Bakım” ve “Güvenlik” bölümleri.'))
                ->schema([
                    Fields::localeTabs('details', fn (string $locale): array => self::details($locale)),
                ])
                ->columnSpanFull(),
        ];
    }

    /** @return array<int, mixed> */
    private static function details(string $locale): array
    {
        $path = "details.{$locale}";

        return [
            Repeater::make("{$path}.specs")
                ->label(__('Özellikler'))
                ->schema([
                    Select::make('icon')
                        ->label(__('İkon'))
                        ->options(self::specIconOptions())
                        ->required()
                        ->native(false),
                    TextInput::make('label')->label(__('Etiket'))->required()->maxLength(60),
                    TextInput::make('value')->label(__('Değer'))->required()->maxLength(160),
                ])
                ->table([
                    TableColumn::make(__('İkon'))->width('10rem'),
                    TableColumn::make(__('Etiket'))->markAsRequired(),
                    TableColumn::make(__('Değer'))->markAsRequired(),
                ])
                ->compact()
                ->reorderable()
                ->defaultItems(0)
                ->addActionLabel(__('Özellik Ekle')),
            ContentFields::lines("{$path}.care", __('Bakım')),
            Grid::make(['default' => 1, 'md' => 2])->schema([
                Textarea::make("{$path}.warning")->label(__('Uyarı'))->rows(3)->maxLength(1000),
                Textarea::make("{$path}.allergens")->label(__('Alerjenler'))->rows(3)->maxLength(500),
                TextInput::make("{$path}.allergens_note")->label(__('Alerjen Notu'))->maxLength(300),
                TextInput::make("{$path}.rooms_text")->label(__('Uygun Odalar Metni'))->maxLength(160),
                TextInput::make("{$path}.restock")->label(__('Yeniden Stok Notu'))->maxLength(200)->helperText(__('Ürün tükendiğinde, haber bekleyen müşterinin hesabında görünür; örneğin “Yeni üretim mart ayında.”')),
                Select::make("{$path}.safety")
                    ->label(__('Güvenlik Uyarısı'))
                    ->options([
                        'candle' => __('Mum'),
                        'liquid' => __('Sıvı (sprey, dolum)'),
                        'diffuser' => __('Difüzör'),
                    ])
                    ->placeholder(__('Yok'))
                    ->native(false),
            ]),
            Repeater::make("{$path}.notes")
                ->label(__('Nota Satırları'))
                ->helperText(__('Ürün sayfasında katmanıyla yazılan notalar: “Üst Notalar: Bergamot, kakule”.'))
                ->schema([
                    Select::make('tier')
                        ->label(__('Katman'))
                        ->options(NoteTier::class)
                        ->required()
                        ->distinct()
                        ->native(false),
                    TextInput::make('value')->label(__('Notalar'))->required()->maxLength(160),
                ])
                ->table([
                    TableColumn::make(__('Katman'))->width('12rem')->markAsRequired(),
                    TableColumn::make(__('Notalar'))->markAsRequired(),
                ])
                ->compact()
                ->reorderable()
                ->maxItems(3)
                ->defaultItems(0)
                ->addActionLabel(__('Katman Ekle')),
            Grid::make(['default' => 1, 'md' => 3])
                ->schema([
                    DateTimePicker::make("{$path}.event.starts_at")
                        ->label(__('Etkinlik Zamanı'))
                        ->seconds(false)
                        ->native(false),
                    TextInput::make("{$path}.event.place")->label(__('Etkinlik Yeri'))->maxLength(200),
                    TextInput::make("{$path}.event.doors_minutes")->label(__('Kapı Kaç Dakika Önce Açılır'))->numeric()->minValue(0)->maxValue(180),
                ])
                ->visible(fn (Get $get): bool => self::typeIs($get, ProductType::EventTicket)),
            Select::make("{$path}.set_items")
                ->label(__('Set İçeriği'))
                ->options(fn (): array => Options::productSlugs())
                ->multiple()
                ->searchable()
                ->visible(fn (Get $get): bool => self::typeIs($get, ProductType::GiftSet))
                ->helperText(__('Setteki ürünler, sayfada bu sırayla listelenir.')),
        ];
    }

    /** @return array<int, mixed> */
    private static function notes(): array
    {
        $tier = fn (NoteTier $tier, string $name): Repeater => Repeater::make($name)
            ->label($tier->label())
            ->simple(
                Select::make('scent_note_id')
                    ->options(fn (): array => Options::scentNotes())
                    ->searchable()
                    ->required()
                    ->distinct()
                    ->native(false),
            )
            ->reorderable()
            ->defaultItems(0)
            ->addActionLabel(__('Nota Ekle'))
            ->dehydrated(false);

        return [
            Section::make(__('Koku Piramidi'))
                ->description(__('Ürünün notaları katmanlarıyla; sıra, sayfadaki sıradır. Bir nota yalnız bir katmanda yer alır.'))
                ->columns(['default' => 1, 'lg' => 3])
                ->schema([
                    $tier(NoteTier::Top, 'notes_top'),
                    $tier(NoteTier::Heart, 'notes_heart'),
                    $tier(NoteTier::Base, 'notes_base'),
                ])
                ->columnSpanFull(),
        ];
    }

    /** @return array<int, mixed> */
    private static function variants(): array
    {
        return [
            Repeater::make('variants')
                ->label(__('Boylar'))
                ->relationship()
                ->mutateRelationshipDataBeforeCreateUsing(fn (array $data): array => ProductFormData::variant($data))
                ->mutateRelationshipDataBeforeSaveUsing(fn (array $data): array => ProductFormData::variant($data))
                ->orderColumn('sort')
                ->reorderable()
                ->collapsible()
                ->minItems(1)
                ->defaultItems(1)
                ->itemLabel(fn (array $state): ?string => self::variantLabel($state))
                ->addActionLabel(__('Boy Ekle'))
                ->columns(['default' => 1, 'md' => 2, 'xl' => 4])
                ->schema([
                    TextInput::make('sku')
                        ->label(__('Stok Kodu (SKU)'))
                        ->required()
                        ->maxLength(40)
                        ->regex('/^[A-Z0-9][A-Z0-9._-]*$/')
                        ->validationMessages(['regex' => __('Stok kodu harf, rakam, nokta, tire ve alt çizgiden oluşur; büyük harfle kaydedilir.')])
                        ->mutateStateForValidationUsing(fn (?string $state): ?string => $state !== null ? mb_strtoupper(trim($state)) : null)
                        ->dehydrateStateUsing(fn (?string $state): ?string => $state !== null ? mb_strtoupper(trim($state)) : null)
                        ->unique(ProductVariant::class, 'sku', ignoreRecord: true)
                        ->distinct()
                        ->extraInputAttributes(['class' => 'font-mono']),
                    TextInput::make('name.tr')
                        ->label(__('Boy Adı (Türkçe)'))
                        ->required()
                        ->maxLength(60)
                        ->placeholder('220 g'),
                    ...array_map(
                        fn (string $locale): TextInput => TextInput::make("name.{$locale}")
                            ->label(__('Boy Adı (:language)', ['language' => Fields::localeLabel($locale)]))
                            ->maxLength(60),
                        Locales::others(),
                    ),
                    TextInput::make('size_code')
                        ->label(__('Boy Kodu'))
                        ->maxLength(20)
                        ->placeholder('medium'),
                    Fields::money('price', __('Fiyat'))->required(),
                    Fields::money('compare_at_price', __('İndirimden Önceki Fiyat'))
                        ->disabled()
                        ->dehydrated(false)
                        ->placeholder(__('İndirim yok'))
                        ->helperText(__('Elle yazılmaz: fiyatı düşürünce, indirimden önceki 10 günün en düşük fiyatı fiyat geçmişinden hesaplanır.')),
                    TextInput::make('stock')
                        ->label(__('Stok'))
                        ->integer()
                        ->minValue(0)
                        ->maxValue(1000000)
                        ->helperText(__('Boşsa stok sayılmaz (dijital hediye kartı).')),
                    TextInput::make('low_stock_threshold')
                        ->label(__('Kritik Eşik'))
                        ->integer()
                        ->minValue(0)
                        ->maxValue(10000)
                        ->placeholder(fn (): string => (string) config('shop.low_stock_threshold')),
                    TextInput::make('weight_grams')
                        ->label(__('Ağırlık'))
                        ->integer()
                        ->minValue(0)
                        ->maxValue(100000)
                        ->suffix('g'),
                    TextInput::make('shelf')
                        ->label(__('Raf Yeri'))
                        ->helperText(__('Paket listesinde yazar; örneğin A-03-2.'))
                        ->maxLength(20)
                        ->extraInputAttributes(['class' => 'font-mono']),
                    TextInput::make('burn_time.tr')
                        ->label(__('Yanma Süresi (Türkçe)'))
                        ->maxLength(40)
                        ->placeholder('45–50 saat'),
                    ...array_map(
                        fn (string $locale): TextInput => TextInput::make("burn_time.{$locale}")
                            ->label(__('Yanma Süresi (:language)', ['language' => Fields::localeLabel($locale)]))
                            ->maxLength(40),
                        Locales::others(),
                    ),
                    Toggle::make('is_default')
                        ->label(__('Varsayılan Boy'))
                        ->helperText(__('Kartta ve sayfada ilk seçili boy.'))
                        ->inline(false),
                ])
                ->columnSpanFull(),
        ];
    }

    /**
     * A product picture's file name: the product's address and a running
     * number, "amber-ve-sedir-1.jpg", "amber-ve-sedir-2.jpg" (Görseller ›
     * Ürün Fotoğrafı Kuralları). The number is the first one not taken by
     * any format of the picture on the disk.
     */
    private static function pictureName(TemporaryUploadedFile $file, string $productName): string
    {
        $base = Str::slug($productName) ?: 'urun';
        $disk = Storage::disk(ImageVariants::DISK);
        $number = 1;

        while (collect(['jpg', 'jpeg', 'png', 'webp', 'avif'])->contains(fn (string $extension): bool => $disk->exists("products/{$base}-{$number}.{$extension}"))) {
            $number++;
        }

        $extension = strtolower($file->getClientOriginalExtension() ?: 'jpg');

        $name = "{$base}-{$number}.{$extension}";
        request()->attributes->set(self::STORED_PICTURES, [...self::storedPictures(), "products/{$name}"]);

        return $name;
    }

    /** @return list<string> the picture paths this request has written itself */
    private static function storedPictures(): array
    {
        return (array) request()->attributes->get(self::STORED_PICTURES, []);
    }

    /** @return array<int, mixed> */
    private static function images(): array
    {
        return [
            Repeater::make('images')
                ->label(__('Görseller'))
                ->helperText(__('İlk görsel kartta ve galeride önce gösterilir; ikinci görsel kartın üzerine gelince görünür. Kayıttan sonra her genişlikte AVIF, WebP ve JPEG kopyaları hazırlanır.'))
                ->relationship()
                ->orderColumn('sort')
                ->reorderable()
                ->collapsible()
                ->defaultItems(0)
                ->grid(['default' => 1, 'lg' => 2])
                ->addActionLabel(__('Görsel Ekle'))
                ->schema([
                    FileUpload::make('path')
                        ->label(__('Görsel'))
                        ->disk(ImageVariants::DISK)
                        ->directory('products')
                        ->visibility('public')
                        ->image()
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/avif'])
                        ->maxSize(10240)
                        ->rule(Rule::dimensions()->minWidth(800)->maxWidth(8000)->maxHeight(8000))
                        ->validationMessages(['dimensions' => __('Görsel en az 800 piksel genişliğinde, en çok 8000 × 8000 piksel olmalı.')])
                        ->getUploadedFileNameForStorageUsing(fn (TemporaryUploadedFile $file, Get $get): string => self::pictureName($file, (string) $get('../../name.tr')))
                        ->imagePreviewHeight('200')
                        ->imageEditor()
                        ->imageEditorAspectRatioOptions(['4:5', '1:1', '3:2'])
                        /* A new row has no record yet, so the file this save has just stored would be taken for a tampered path. */
                        ->preventFilePathTampering(allowFilePathUsing: fn (string $file): bool => in_array($file, self::storedPictures(), true))
                        ->required(),
                    TextInput::make('alt.tr')
                        ->label(__('Alternatif Metin (Türkçe)'))
                        ->maxLength(160)
                        ->helperText(__('Görseli anlatır: “Amber ve Sedir kokulu mum, ahşap masada yanarken.”')),
                    ...array_map(
                        fn (string $locale): TextInput => TextInput::make("alt.{$locale}")
                            ->label(__('Alternatif Metin (:language)', ['language' => Fields::localeLabel($locale)]))
                            ->maxLength(160),
                        Locales::others(),
                    ),
                ])
                ->columnSpanFull(),

            Section::make(__('Ürün Videosu'))
                ->description(__('Galerinin son karesi olur; müşteri dokununca tam ekranda oynar. Kendiliğinden başlamaz.'))
                ->columns(['default' => 1, 'md' => 3])
                ->schema([
                    FileUpload::make('video.src')
                        ->label(__('Video'))
                        ->helperText(__('MP4 (H.264) ya da WebM, en çok 50 MB; 30 saniyeyi geçmesin.'))
                        ->disk('public')
                        ->directory('products/videos')
                        ->visibility('public')
                        ->acceptedFileTypes(['video/mp4', 'video/webm'])
                        ->maxSize(51200)
                        ->preventFilePathTampering()
                        ->live(),
                    FileUpload::make('video.poster')
                        ->label(__('Durağan Görsel'))
                        ->helperText(__('Oynatılmadan önce görünen kare.'))
                        ->disk('public')
                        ->directory('products/videos')
                        ->visibility('public')
                        ->image()
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                        ->maxSize(10240)
                        ->preventFilePathTampering()
                        ->required(fn (Get $get): bool => filled($get('video.src'))),
                    FileUpload::make('video.captions')
                        ->label(__('Altyazı'))
                        ->helperText(__('WebVTT (.vtt) dosyası. Videoda konuşma varsa zorunludur.'))
                        ->disk('public')
                        ->directory('products/videos')
                        ->visibility('public')
                        ->acceptedFileTypes(['text/vtt', 'text/plain'])
                        ->rule('extensions:vtt')
                        ->maxSize(512)
                        ->preventFilePathTampering(),
                ])
                ->columnSpanFull(),
        ];
    }

    /** @return array<int, mixed> */
    private static function finder(): array
    {
        return [
            Section::make(__('Koku Bulucu'))
                ->description(__('Koku bulucu testinin ürünü eşleştirdiği değerler.'))
                ->columns(['default' => 1, 'md' => 3])
                ->schema([
                    self::scale('intensity', __('Yoğunluk')),
                    self::scale('warmth', __('Sıcaklık')),
                    self::scale('spread', __('Yayılım')),
                    CheckboxList::make('occasions')
                        ->label(__('Hediye ve Özel Gün'))
                        ->helperText(__('Mağazadaki “Hediye ve Özel Gün” filtresinde bu günlerde çıkar.'))
                        ->options(GiftOccasion::class)
                        ->columns(['default' => 2, 'md' => 3])
                        ->columnSpanFull(),
                    CheckboxList::make('rooms')
                        ->label(__('Uygun Odalar'))
                        ->options(Room::class)
                        ->columns(['default' => 2, 'md' => 3])
                        ->columnSpanFull(),
                    Fields::translatableText('burn_time', __('Yanma Süresi'), 40)
                        ->visible(fn (Get $get): bool => self::typeIs($get, ProductType::Candle, ProductType::Incense, ProductType::ReedDiffuser, ProductType::GiftSet)),
                ])
                ->columnSpanFull(),
        ];
    }

    private static function scale(string $name, string $label): Select
    {
        return Select::make($name)
            ->label($label)
            ->options([1 => '1', 2 => '2', 3 => '3', 4 => '4', 5 => '5'])
            ->helperText(__('1 en az, 5 en çok.'))
            ->native(false);
    }

    /** @return array<string, string> */
    public static function specIconOptions(): array
    {
        return [
            'drop' => __('Damla'),
            'leaf' => __('Yaprak'),
            'flame' => __('Alev'),
            'refresh' => __('Yenileme'),
            'percent' => __('Yüzde'),
            'clock' => __('Saat'),
            'box' => __('Kutu'),
            'globe' => __('Dünya'),
        ];
    }

    /** "220 g · AMB-220 · 3 adet". */
    private static function variantLabel(array $state): ?string
    {
        $name = $state['name']['tr'] ?? null;

        if (blank($name) && blank($state['sku'] ?? null)) {
            return null;
        }

        return collect([
            $name,
            $state['sku'] ?? null,
            ($state['is_default'] ?? false) ? __('Varsayılan') : null,
        ])->filter(fn (mixed $part): bool => filled($part))->implode(' · ');
    }

    private static function availabilityIs(Get $get, Availability ...$values): bool
    {
        $state = $get('availability');
        $state = $state instanceof Availability ? $state : Availability::tryFrom((string) $state);

        return in_array($state, $values, true);
    }

    private static function typeIs(Get $get, ProductType ...$types): bool
    {
        $state = $get('type');
        $state = $state instanceof ProductType ? $state : ProductType::tryFrom((string) $state);

        return in_array($state, $types, true);
    }

    /**
     * The note rows of a product as the form shows them: the pivot by tier, in order.
     *
     * @return array{notes_top: list<int>, notes_heart: list<int>, notes_base: list<int>}
     */
    public static function noteRows(Model $product): array
    {
        $rows = ['notes_top' => [], 'notes_heart' => [], 'notes_base' => []];

        /** @var Product $product */
        foreach ($product->notes()->get() as $note) {
            $tier = (string) $note->pivot->getAttribute('tier');

            if (isset($rows["notes_{$tier}"])) {
                $rows["notes_{$tier}"][] = (int) $note->getKey();
            }
        }

        return $rows;
    }
}
