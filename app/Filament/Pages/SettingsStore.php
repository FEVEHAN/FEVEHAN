<?php

namespace App\Filament\Pages;

use App\Domain\Media\ImageVariants;
use App\Domain\Settings\ShopSettings;
use App\Filament\Support\ContentFields;
use App\Filament\Support\Fields;
use App\Filament\Support\Options;
use App\Jobs\GenerateImageVariants;
use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Support\Localization\Locales;
use App\View\Storefront;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Ayarlar › Mağaza (docs/40-blueprints/settings.md): the announcement
 * line, the season, the home page's slides, the mega menu, search
 * suggestions and synonyms, the launch and maintenance pages, the
 * default low-stock threshold.
 */
class SettingsStore extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'store';

    public static function getNavigationLabel(): string
    {
        return __('Mağaza');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Mağaza Ayarları');
    }

    protected function settingKeys(): array
    {
        return ['announcement', 'season', 'hero_slides', 'mega', 'popular_searches', 'popular_notes', 'search_synonyms', 'launch', 'maintenance', ShopSettings::INVENTORY];
    }

    protected function components(): array
    {
        return [
            Group::make()->columnSpanFull()->schema([
                Group::make()->key('season-tab')->schema([
                    Section::make(__('Duyuru Satırı'))
                        ->description(__('Sayfanın en üstündeki ince satır.'))
                        ->schema([
                            Radio::make('announcement.mode')
                                ->hiddenLabel()
                                ->options([
                                    'auto' => __('Ücretsiz Kargo Sınırı ve Sezonun Son Sipariş Günü'),
                                    'custom' => __('Kendi Metnim'),
                                    'off' => __('Gösterme'),
                                ])
                                ->default('auto')
                                ->required()
                                ->live(),
                            Fields::translatableText('announcement.text', __('Duyuru Metni'), 160)
                                ->visible(fn (Get $get): bool => $get('announcement.mode') === 'custom'),
                        ]),
                    Section::make(__('Sezon'))
                        ->description(__('“Yılbaşına yetişmesi için son sipariş” gibi satırlar ve hediye rehberi bu bilgiyi kullanır. Son sipariş günü geçince tarihli satırlar, özel gün geçince sezonun adı ve rengi mağazadan kendiliğinden kalkar.'))
                        ->columns(['default' => 1, 'md' => 3])
                        ->schema([
                            Callout::make(__('Son sipariş günü geçti'))
                                ->description(__('Tarihli satırlar mağazada gösterilmiyor. Sıradaki sezonun adını ve günlerini girin.'))
                                ->warning()
                                ->visible(fn (Get $get): bool => filled($get('season.last_order')) && CarbonImmutable::parse($get('season.last_order'))->endOfDay()->isPast())
                                ->columnSpanFull(),
                            Fields::translatableText('season.name', __('Sezon Adı'), 40, required: true)->columnSpanFull(),
                            Fields::translatableText('season.goal', __('Yetişme Hedefi'), 40)
                                ->columnSpanFull(),
                            Select::make('season.theme')
                                ->label(__('Duyuru Satırının Rengi'))
                                ->options(['newyear' => __('Yılbaşı (koyu yeşil)'), 'love' => __('Sevgililer ve Anneler Günü (şarap)')])
                                ->placeholder(__('Siyah'))
                                ->columnSpanFull(),
                            DatePicker::make('season.last_order')->label(__('Son Sipariş Günü'))->native(false)->displayFormat('d.m.Y')->required(),
                            DatePicker::make('season.day')->label(__('Özel Gün'))->native(false)->displayFormat('d.m.Y')
                                ->afterOrEqual('season.last_order')
                                ->validationMessages(['after_or_equal' => __('Özel gün, son sipariş gününden önce olamaz.')]),
                            DatePicker::make('season.label_last')->label(__('Kişiye Özel Etiket İçin Son Gün'))->native(false)->displayFormat('d.m.Y')
                                ->beforeOrEqual('season.last_order')
                                ->validationMessages(['before_or_equal' => __('Etiket için son gün, son sipariş gününden sonra olamaz.')]),
                        ]),
                ]),
                Group::make()->key('home-tab')->schema([
                    Section::make(__('Ana Sayfa Slaytları'))
                        ->description(__('Tarihi gelen slaytlar ana sayfanın en üstünde, sırayla gösterilir. Hiç slayt yoksa mağazanın varsayılan slaytları gösterilir.'))
                        ->schema([self::slides()]),
                ]),
                Group::make()->key('search-tab')->schema([
                    Section::make(__('Mega Menü'))
                        ->columns(['default' => 1, 'md' => 3])
                        ->schema([
                            Select::make('mega.layout')
                                ->label(__('Düzen'))
                                ->options([
                                    'products' => __('Kategoriler ve Çok Satanlar'),
                                    'columns' => __('Sütunlar'),
                                    'visual' => __('Görselli'),
                                ])
                                ->required()
                                ->native(false),
                            Toggle::make('mega.counts')->label(__('Kategorilerin Yanında Ürün Sayısı'))->inline(false),
                            Toggle::make('mega.promo')->label(__('Hediye Rehberi Kartı'))->inline(false),
                            ...self::showcases(),
                        ]),
                    Section::make(__('Arama'))
                        ->schema([
                            TagsInput::make('popular_searches')
                                ->label(__('Popüler Aramalar'))
                                ->helperText(__('Arama penceresinde öneri olarak gösterilir. Türkçe yazılır; öteki dillerdeki karşılığı Ayarlar › Çeviriler’de yazılır.'))
                                ->nestedRecursiveRules(['string', 'max:40'])
                                ->reorderable(),
                            Select::make('popular_notes')
                                ->label(__('Popüler Notalar'))
                                ->options(fn (): array => Options::scentNoteSlugs())
                                ->multiple()
                                ->searchable()
                                ->helperText(__('Notalar sayfasının başında gösterilir.')),
                            Repeater::make('search_synonyms')
                                ->label(__('Eş Anlamlılar'))
                                ->helperText(__('Bir gruptaki sözcüklerden biri arandığında ötekiler de aranır: mum, kandil.'))
                                ->schema([
                                    TagsInput::make('words')
                                        ->hiddenLabel()
                                        ->required()
                                        ->rules(['array', 'min:2'])
                                        ->nestedRecursiveRules(['string', 'max:40'])
                                        ->validationMessages(['min' => __('Bir grupta en az iki sözcük olmalı.')]),
                                ])
                                ->compact()
                                ->defaultItems(0)
                                ->addActionLabel(__('Grup Ekle')),
                        ]),
                ]),
                Group::make()->key('maintenance-tab')->schema([
                    Section::make(__('Açılış Sayfası'))
                        ->description(__('Mağaza açılmadan önce gösterilen “Çok Yakında” sayfası.'))
                        ->schema([
                            Fields::translatableText('launch.label', __('Açılış Tarihi (yazıyla)'), 40),
                        ]),
                    Section::make(__('Bakım Sayfası'))
                        ->description(__('Site bakıma alındığında gösterilen sayfanın zamanı ve adımları.'))
                        ->columns(['default' => 1, 'md' => 2])
                        ->schema([
                            DateTimePicker::make('maintenance.starts_at')->label(__('Başlangıç'))->native(false)->seconds(false)->displayFormat('d.m.Y H:i'),
                            DateTimePicker::make('maintenance.ends_at')->label(__('Bitiş'))->native(false)->seconds(false)->displayFormat('d.m.Y H:i')->after('maintenance.starts_at'),
                            Repeater::make('maintenance.steps')
                                ->label(__('Adımlar'))
                                ->schema([
                                    Fields::translatableText('title', __('Adım'), 60, required: true),
                                    Fields::translatableText('meta', __('Açıklama'), 60),
                                    Select::make('state')
                                        ->label(__('Durum'))
                                        ->options(['complete' => __('Tamamlandı'), 'current' => __('Sürüyor')])
                                        ->placeholder(__('Bekliyor')),
                                ])
                                ->defaultItems(0)
                                ->reorderable()
                                ->collapsible()
                                ->itemLabel(fn (array $state): ?string => data_get($state, 'title.tr'))
                                ->addActionLabel(__('Adım Ekle'))
                                ->columnSpanFull(),
                        ]),
                ]),
                Group::make()->key('stock-tab')->schema([
                    Section::make(__('Stok'))
                        ->schema([
                            TextInput::make('inventory.low_stock_threshold')
                                ->label(__('Varsayılan Kritik Eşik'))
                                ->integer()
                                ->minValue(0)
                                ->maxValue(100000)
                                ->required()
                                ->helperText(__('Kendi eşiği olmayan boylar bu sayının altına inince “Kritik” sayılır.')),
                            Toggle::make('inventory.stock_alert_in_lists')
                                ->label(__('Listelerde “Gelince Haber Ver”'))
                                ->helperText(__('Açıkken tükenen ürünlerin kartında düğme görünür; kapalıyken yalnız ürün sayfasında kalır.')),
                        ]),
                ]),
            ]),
        ];
    }

    private static function slides(): Repeater
    {
        return Repeater::make('hero_slides')
            ->hiddenLabel()
            ->schema([
                Fields::translatableText('eyebrow', __('Üst Başlık'), 60),
                Fields::translatableText('title', __('Başlık'), 80, required: true),
                Fields::translatableTextarea('lead', __('Giriş'), 240, 2),
                Repeater::make('actions')
                    ->label(__('Düğmeler'))
                    ->schema([
                        Fields::translatableText('label', __('Düğme Metni'), 40, required: true)->columnSpanFull(),
                        TextInput::make('href')
                            ->label(__('Adres'))
                            ->required()
                            ->maxLength(255)
                            ->regex('/^(\/(?!\/)[^\s]*|https:\/\/[^\s]+|#[A-Za-z][\w-]*)$/'),
                        Select::make('variant')
                            ->label(__('Görünüm'))
                            ->options(['primary' => __('Birincil'), 'inverse' => __('Ters'), 'outline' => __('Çerçeveli'), 'tertiary' => __('Sade')])
                            ->placeholder(__('Sıraya göre')),
                        ContentFields::icon(),
                    ])
                    ->columns(3)
                    ->maxItems(2)
                    ->defaultItems(0)
                    ->addActionLabel(__('Düğme Ekle')),
                Grid::make(['default' => 1, 'md' => 2])->schema([
                    FileUpload::make('image')
                        ->label(__('Görsel'))
                        ->disk(ImageVariants::DISK)
                        ->directory('hero')
                        ->image()
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                        ->maxSize(15360)
                        ->rule(Rule::dimensions()->minWidth(1600))
                        ->validationMessages(['dimensions' => __('Görsel en az 1600 piksel genişliğinde olmalı.')])
                        ->imageEditor()
                        ->imageEditorAspectRatioOptions(['16:9'])
                        ->preventFilePathTampering(allowFilePathUsing: Fields::savedInSetting('hero_slides'))
                        ->helperText(__('16:9, en az 1600 piksel genişlik. Görsel yoksa maket gösterilir.')),
                    Grid::make(1)->schema([
                        Fields::translatableText('alt', __('Görsel Açıklaması'), 160),
                        Select::make('focus')
                            ->label(__('Görselin Odağı'))
                            ->options(['end' => __('Sağda')])
                            ->placeholder(__('Ortada')),
                    ]),
                ]),
                Grid::make(['default' => 1, 'md' => 3])->schema([
                    Fields::shape(),
                    Fields::tone(),
                    Toggle::make('lit')->label(__('Mum yanıyor.'))->inline(false),
                ]),
                Grid::make(['default' => 1, 'md' => 2])->schema([
                    TextInput::make('video')->label(__('Video Adresi'))->maxLength(255)->regex('/^(\/(?!\/)[^\s]*|https:\/\/[^\s]+)$/')->helperText(__('Sessiz döngü; webm ya da mp4.')),
                    TextInput::make('poster')->label(__('Video Kapağı'))->maxLength(255)->regex('/^(\/(?!\/)[^\s]*|https:\/\/[^\s]+)$/'),
                    DatePicker::make('starts_at')->label(__('Gösterim Başlangıcı'))->native(false)->displayFormat('d.m.Y'),
                    DatePicker::make('ends_at')->label(__('Gösterim Bitişi'))->native(false)->displayFormat('d.m.Y')->afterOrEqual('starts_at'),
                ]),
            ])
            ->itemLabel(fn (array $state): ?string => data_get($state, 'title.tr'))
            ->collapsible()
            ->collapsed()
            ->reorderable()
            ->defaultItems(0)
            ->addActionLabel(__('Slayt Ekle'));
    }

    protected function toForm(string $key, mixed $value): mixed
    {
        return match ($key) {
            'announcement' => match (true) {
                $value === false || $value === '' => ['mode' => 'off', 'text' => array_fill_keys(Locales::known(), null)],
                is_string($value) || is_array($value) => ['mode' => 'custom', 'text' => self::textForm($value)],
                default => ['mode' => 'auto', 'text' => array_fill_keys(Locales::known(), null)],
            },
            'season' => (function () use ($value): array {
                $season = is_array($value) ? $value : (array) config('shop.season', []);

                return [
                    'name' => self::textForm($season['name'] ?? 'Yılbaşı'),
                    'goal' => self::textForm($season['goal'] ?? null),
                    'theme' => $season['theme'] ?? null,
                    'last_order' => self::date($season['last_order'] ?? '12-22'),
                    'day' => self::date($season['day'] ?? null),
                    'label_last' => self::date($season['label_last'] ?? null),
                ];
            })(),
            'hero_slides' => array_values(array_map(fn (array $slide): array => [
                ...$slide,
                'eyebrow' => self::textForm($slide['eyebrow'] ?? null),
                'title' => self::textForm($slide['title'] ?? null),
                'lead' => self::textForm($slide['lead'] ?? null),
                'alt' => self::textForm($slide['alt'] ?? null),
                'video' => is_array($slide['video'] ?? null) ? ($slide['video']['webm'] ?? $slide['video']['mp4'] ?? null) : ($slide['video'] ?? null),
                'actions' => array_map(fn (array $action): array => [...$action, 'label' => self::textForm($action['label'] ?? null)], array_filter((array) ($slide['actions'] ?? []), 'is_array')),
            ], array_filter((array) $value, 'is_array'))),
            'mega' => [
                ...array_merge(['layout' => 'products', 'counts' => true, 'promo' => true], (array) config('shop.mega'), is_array($value) ? $value : []),
                'products' => self::showcaseState((array) data_get($value, 'products', [])),
            ],
            'popular_searches' => is_array($value) && $value !== [] ? array_values($value) : (array) ShopSettings::default('shop.popular_searches'),
            'popular_notes' => is_array($value) ? array_values($value) : [],
            'search_synonyms' => array_map(fn (array $words): array => ['words' => array_values($words)], array_values(array_filter((array) $value, 'is_array'))),
            'launch' => ['label' => self::textForm(data_get($value, 'label'))],
            'maintenance' => [
                'starts_at' => data_get($value, 'starts_at'),
                'ends_at' => data_get($value, 'ends_at'),
                'steps' => array_map(fn (array $step): array => [
                    'title' => self::textForm($step['title'] ?? null),
                    'meta' => self::textForm($step['meta'] ?? null),
                    'state' => $step['state'] ?? null,
                ], array_filter((array) data_get($value, 'steps', []), 'is_array')),
            ],
            ShopSettings::INVENTORY => [
                'low_stock_threshold' => data_get($value, 'low_stock_threshold', ShopSettings::default('shop.low_stock_threshold')),
                'stock_alert_in_lists' => (bool) data_get($value, 'stock_alert_in_lists', ShopSettings::default('shop.stock_alert_in_lists')),
            ],
            default => $value,
        };
    }

    protected function toSetting(string $key, mixed $state): mixed
    {
        return match ($key) {
            'announcement' => match ($state['mode'] ?? 'auto') {
                'off' => false,
                'custom' => self::text($state['text'] ?? null),
                // The automatic line needs no row; a row that already says so (true) is left as it is.
                default => Setting::query()->where('key', 'announcement')->first()?->value === true ? true : null,
            },
            // Keys the form has no field for (the order cut-off hour) stay.
            'season' => array_filter([
                ...self::kept('season', ['name', 'goal', 'theme', 'last_order', 'day', 'label_last']),
                'name' => self::text($state['name'] ?? null),
                'goal' => self::text($state['goal'] ?? null),
                'theme' => $state['theme'] ?? null,
                'last_order' => self::dateValue($state['last_order'] ?? null),
                'day' => self::dateValue($state['day'] ?? null),
                'label_last' => self::dateValue($state['label_last'] ?? null),
            ]),
            'hero_slides' => array_values(array_map(fn (array $slide): array => array_filter([
                'eyebrow' => self::text($slide['eyebrow'] ?? null),
                'title' => self::text($slide['title'] ?? null),
                'lead' => self::text($slide['lead'] ?? null),
                'actions' => array_values(array_map(fn (array $action): array => array_filter([
                    'label' => self::text($action['label'] ?? null),
                    'href' => $action['href'] ?? null,
                    'variant' => $action['variant'] ?? null,
                    'icon' => $action['icon'] ?? null,
                ]), (array) ($slide['actions'] ?? []))),
                'image' => $slide['image'] ?? null,
                'alt' => self::text($slide['alt'] ?? null),
                'shape' => $slide['shape'] ?? null,
                'tone' => $slide['tone'] ?? null,
                'lit' => (bool) ($slide['lit'] ?? false),
                'focus' => $slide['focus'] ?? null,
                'video' => $slide['video'] ?? null,
                'poster' => $slide['poster'] ?? null,
                'starts_at' => self::dateValue($slide['starts_at'] ?? null),
                'ends_at' => self::dateValue($slide['ends_at'] ?? null),
            ], fn (mixed $value): bool => $value !== null && $value !== [] && $value !== ''), (array) $state)),
            'mega' => [
                ...self::kept('mega', ['layout', 'counts', 'promo', 'products']),
                'layout' => $state['layout'] ?? 'products',
                'counts' => (bool) ($state['counts'] ?? false),
                'promo' => (bool) ($state['promo'] ?? false),
                'products' => self::showcaseState((array) ($state['products'] ?? []), (array) data_get(Setting::query()->where('key', 'mega')->first()?->value, 'products', [])),
            ],
            'popular_searches', 'popular_notes' => array_values(array_filter(array_map(fn (mixed $text): string => trim((string) $text), (array) $state), 'strlen')),
            'search_synonyms' => array_values(array_filter(array_map(
                fn (mixed $group): array => array_values(array_unique(array_filter(array_map(fn (mixed $word): string => trim((string) $word), (array) data_get($group, 'words', [])), 'strlen'))),
                (array) $state,
            ), fn (array $words): bool => count($words) >= 2)),
            'launch' => array_filter(['label' => self::text($state['label'] ?? null)]),
            'maintenance' => array_filter([
                'starts_at' => $state['starts_at'] ?? null,
                'ends_at' => $state['ends_at'] ?? null,
                'steps' => array_values(array_map(fn (array $step): array => array_filter([
                    'title' => self::text($step['title'] ?? null),
                    'meta' => self::text($step['meta'] ?? null),
                    'state' => $step['state'] ?? null,
                ]), (array) ($state['steps'] ?? []))),
            ]),
            ShopSettings::INVENTORY => [
                'low_stock_threshold' => (int) ($state['low_stock_threshold'] ?? 0),
                'stock_alert_in_lists' => (bool) ($state['stock_alert_in_lists'] ?? false),
            ],
            default => $state,
        };
    }

    /**
     * The stored parts of a setting that this page does not edit.
     *
     * @param  list<string>  $edited
     * @return array<string, mixed>
     */
    /**
     * The mega menu's showcase, one field for each top category: up to
     * four products picked by hand, in the order they are shown (the
     * storefront fills what is left with the category's best sellers).
     *
     * @return list<Select>
     */
    private static function showcases(): array
    {
        return array_map(fn (array $category): Select => Select::make('mega.products.'.$category['key'])
            ->label(__(':category Vitrini', ['category' => $category['name']]))
            ->helperText(__('En çok :count ürün; boş kalan yerlere son 90 günün çok satanları gelir.', ['count' => Storefront::FEATURED]))
            ->options($category['products'])
            ->multiple()
            ->maxItems(Storefront::FEATURED)
            ->searchable()
            ->native(false)
            ->visible(fn (Get $get): bool => $get('mega.layout') === 'products'), self::showcaseCategories());
    }

    /**
     * The top categories with the products on sale in each (and in its
     * subcategories), by Turkish address: what the showcase can hold.
     *
     * @return list<array{key: string, name: string, products: array<string, string>}>
     */
    private static function showcaseCategories(): array
    {
        return once(function (): array {
            $categories = Category::query()->where('is_active', true)->orderBy('sort')->orderBy('id')->get();
            $products = Product::query()->visible()->orderBy('id')->get(['id', 'category_id', 'name', 'slug'])->groupBy('category_id');

            return $categories->whereNull('parent_id')->map(function (Category $category) use ($categories, $products): array {
                $ids = [$category->getKey(), ...$categories->where('parent_id', $category->getKey())->modelKeys()];

                return [
                    'key' => (string) $category->translate('slug', 'tr'),
                    'name' => (string) $category->name,
                    'products' => collect($ids)
                        ->flatMap(fn (int|string $id): iterable => $products->get($id, []))
                        ->mapWithKeys(fn (Product $product): array => [(string) $product->translate('slug', 'tr') => (string) $product->name])
                        ->all(),
                ];
            })->values()->all();
        });
    }

    /**
     * The picked products of each top category: the addresses on sale
     * there, in the order chosen (what the fields show). Saving also keeps
     * what the fields could not show, after them: a stored pick whose
     * product is off sale for now comes back with it, and a save never
     * drops it. An address no product carries any more is left out.
     *
     * @param  array<string, mixed>  $picked
     * @param  array<string, mixed>  $stored  the setting's picks as they are, when saving
     * @return array<string, list<string>>
     */
    private static function showcaseState(array $picked, array $stored = []): array
    {
        $state = [];
        $candidates = array_values(array_unique(array_filter(Arr::flatten($stored), fn (mixed $slug): bool => is_string($slug) && $slug !== '')));
        $existing = $candidates === [] ? [] : Product::withTrashed()
            ->whereIn('slug->tr', $candidates)
            ->get(['id', 'slug'])
            ->map(fn (Product $product): string => (string) $product->translate('slug', 'tr'))
            ->all();

        foreach (self::showcaseCategories() as $category) {
            $onSale = fn (mixed $slug): bool => is_string($slug) && isset($category['products'][$slug]);
            $hidden = fn (mixed $slug): bool => is_string($slug) && ! isset($category['products'][$slug]) && in_array($slug, $existing, true);

            $state[$category['key']] = [
                ...array_slice(array_values(array_filter((array) ($picked[$category['key']] ?? []), $onSale)), 0, Storefront::FEATURED),
                ...array_values(array_filter((array) ($stored[$category['key']] ?? []), $hidden)),
            ];
        }

        return $state + array_filter(Arr::except($stored, array_keys($state)), 'is_array');
    }

    private static function kept(string $key, array $edited): array
    {
        return Arr::except((array) Setting::query()->where('key', $key)->first()?->value, $edited);
    }

    /** New slide pictures get their copies for the "hero" place. */
    protected function afterSave(): void
    {
        foreach ((array) data_get($this->form->getRawState(), 'hero_slides', []) as $slide) {
            $image = data_get($slide, 'image');
            $image = is_array($image) ? reset($image) : $image;

            if (is_string($image) && ImageVariants::isStored($image)) {
                GenerateImageVariants::dispatch($image, ['hero'])->afterCommit();
            }
        }
    }

    /** A stored day ("12-22" this year, or a date) for a date field. */
    private static function date(mixed $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        try {
            return preg_match('/^\d{2}-\d{2}$/', (string) $value)
                ? CarbonImmutable::parse(now()->year.'-'.$value)->toDateString()
                : CarbonImmutable::parse((string) $value)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    private static function dateValue(mixed $value): ?string
    {
        return blank($value) ? null : CarbonImmutable::parse((string) $value)->toDateString();
    }
}
