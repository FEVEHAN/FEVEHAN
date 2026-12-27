<?php

namespace App\Filament\Resources\ServicePages;

use App\Domain\Content\BoxSet;
use App\Domain\Content\Pages\CareHubPage;
use App\Domain\Content\Pages\EarlyAccessPage;
use App\Domain\Content\Pages\EngravingPage;
use App\Domain\Content\Pages\EventsPage;
use App\Domain\Content\Pages\HelpPage;
use App\Domain\Content\Pages\RecallsPage;
use App\Domain\Content\Pages\RefillProgramPage;
use App\Domain\Content\Pages\SpaceScentingPage;
use App\Domain\Content\Pages\SustainabilityPage;
use App\Domain\Content\PressKit;
use App\Domain\Content\SafetyNotices;
use App\Domain\Media\ImageVariants;
use App\Filament\Pages\SettingsPage;
use App\Filament\Resources\ServicePages\Settings\CareersSettings;
use App\Filament\Resources\ServicePages\Settings\FaqSettings;
use App\Filament\Resources\ServicePages\Settings\HelpSettings;
use App\Filament\Resources\ServicePages\Settings\ProductSettings;
use App\Filament\Resources\ServicePages\Settings\StockistsSettings;
use App\Filament\Resources\ServicePages\Support\NoticeActions;
use App\Filament\Support\CatalogRoles;
use App\Filament\Support\Fields;
use App\Filament\Support\Options;
use App\Models\BlogPost;
use App\Models\Setting;
use App\Support\Localization\Locales;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * The settings edited on a service page (İçerik › Hizmet Sayfaları), under
 * the form's "settings": the box builder's groups (box_builder), the
 * stockists (stockists), the product safety notices (recalls), the early
 * access collection (early_access), the rates of the sustainability page
 * (sustainability), the press kit's picture sets (press_sets) and the packages of the event and space
 * scenting pages. Until a key is saved the page shows its own defaults, so
 * the form starts from them. Only administrators see and save them.
 */
final class ServicePageSettings
{
    /** The settings whose form key differs: a dot would nest the form's state. */
    private const STORED = ['careers_jobs' => 'careers.jobs'];

    public static function component(string $key): Component
    {
        $component = match ($key) {
            'box_builder' => Group::make()->key('box-tab')->schema([
                Section::make(__('Kutu Oluştur Grupları'))
                    ->description(__('“Kendi Setinizi Oluşturun” sayfasında seçilebilen ürünler, gruplar hâlinde. Satışta olmayan ürün gösterilmez.'))
                    ->schema([
                        Repeater::make('box_builder.groups')
                            ->hiddenLabel()
                            ->schema([
                                Fields::translatableText('title', __('Grup Adı'), 60, required: true),
                                Select::make('products')
                                    ->label(__('Ürünler'))
                                    ->options(fn (): array => Options::productSlugs())
                                    ->multiple()
                                    ->searchable()
                                    ->helperText(__('Ürünü olmayan grup kaydedilmez.')),
                            ])
                            ->itemLabel(fn (array $state): ?string => data_get($state, 'title.tr'))
                            ->reorderable()
                            ->collapsible()
                            ->addActionLabel(__('Grup Ekle')),
                    ]),
            ]),
            'stockists' => StockistsSettings::component(),
            'recalls' => Group::make()->key('recalls-tab')->schema([
                Section::make(__('Süren Duyurular'))
                    ->description(__('Sayfanın en üstünde ve ilgili ürünlerin sayfasında uyarı olarak görünür. Kaydettikten sonra duyurunun zarf düğmesiyle alıcılara e-posta gönderin.'))
                    ->schema([self::notices('recalls.open')->extraItemActions([NoticeActions::email(), NoticeActions::close()])]),
                Section::make(__('Kapanan Duyurular'))->collapsible()->schema([self::notices('recalls.past')->collapsed()]),
            ]),
            'early_access' => Group::make()->key('early-access-tab')->schema([
                Section::make(__('Erken Erişim Koleksiyonu'))
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        Fields::translatableText('early_access.name', __('Koleksiyon Adı'), 60, required: true)->columnSpanFull(),
                        DateTimePicker::make('early_access.opens_at')
                            ->label(__('Herkese Açılış'))
                            ->native(false)
                            ->seconds(false)
                            ->displayFormat('d.m.Y H:i')
                            ->required(),
                        DatePicker::make('early_access.ships_at')
                            ->label(__('Ön Siparişlerin Gönderimi'))
                            ->native(false)
                            ->displayFormat('d.m.Y')
                            ->helperText(__('Ön sipariş yoksa boş bırakın.')),
                        Select::make('early_access.products')
                            ->label(__('Ürünler'))
                            ->options(fn (): array => Options::productSlugs())
                            ->multiple()
                            ->searchable()
                            // Not required: the page's texts must be editable between two collections.
                            ->helperText(__('Koleksiyon ürünleri henüz belli değilse boş bırakın.'))
                            ->columnSpanFull(),
                        TextInput::make('early_access.notify')
                            ->label(__('Hatırlatma Anahtarı'))
                            ->required()
                            ->maxLength(40)
                            ->regex('/^[a-z0-9-]+$/')
                            ->helperText(__('“Açılınca haber ver” kayıtları bu anahtarla tutulur; yeni koleksiyonda değiştirin.')),
                    ]),
            ]),
            SustainabilityPage::SETTING => Section::make(__('Çevre Oranları'))
                ->description(__('Yalnız ölçümünüz ya da belgeniz olan oranı yazın. Boş bıraktığınız oran, geçtiği satırlarla birlikte bu sayfadan ve Dolum Programı sayfasından kalkar.'))
                ->columnSpanFull()
                ->key('sustainability-tab')
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    self::rate('packaging', __('Dolumla Daha Az Ambalaj')),
                    self::rate('recycled', __('Geri Dönüştürülmüş Kargo Kutusu')),
                ]),
            'faq' => FaqSettings::component(),
            'careers_jobs' => CareersSettings::component(),
            HelpPage::SETTING => HelpSettings::component(),
            EngravingPage::SETTING => ProductSettings::engraving(),
            RefillProgramPage::SETTING => ProductSettings::refill(),
            CareHubPage::SETTING => Section::make(__('Ayrıntılı Yazılar'))
                ->description(__('Sayfada gösterilecek blog yazıları, seçtiğiniz sırayla. Boş bırakılırsa hazır bakım yazıları gösterilir; yayımlanmamış yazı görünmez.'))
                ->columnSpanFull()
                ->key('care-tab')
                ->schema([
                    Select::make(CareHubPage::SETTING)
                        ->hiddenLabel()
                        ->multiple()
                        ->searchable()
                        ->reorderable()
                        ->options(fn (): array => BlogPost::query()->latest('published_at')->get()
                            ->mapWithKeys(fn (BlogPost $post): array => [(string) $post->translate('slug', 'tr') => (string) $post->translate('title', 'tr')])
                            ->all()),
                ]),
            PressKit::SETTING => Section::make(__('Basın Kiti Görsel Setleri'))
                ->description(__('Basın sayfasında ZIP olarak indirilen setler. Görsel yükleyin; görseli olmayan set sayfada görünmez.'))
                ->columnSpanFull()
                ->key('press-tab')
                ->schema([
                    Repeater::make(PressKit::SETTING)
                        ->hiddenLabel()
                        ->schema([
                            Hidden::make('key')->default(fn (): string => Str::lower(Str::random(10))),
                            Fields::translatableText('title', __('Başlık'), 80, required: true)->columnSpanFull(),
                            FileUpload::make('files')
                                ->label(__('Görseller'))
                                ->disk(ImageVariants::DISK)
                                ->directory('press')
                                ->multiple()
                                ->reorderable()
                                ->image()
                                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                                ->maxSize(10240)
                                ->maxFiles(60)
                                ->getUploadedFileNameForStorageUsing(self::freeFileName(...))
                                ->preventFilePathTampering(allowFilePathUsing: Fields::savedInSetting(PressKit::SETTING))
                                ->columnSpanFull(),
                            TextInput::make('folder')->label(__('Klasör'))->maxLength(120)->regex('#^assets/[A-Za-z0-9_/-]+$#')->helperText(__('İsteğe bağlı. Görsel yüklenmemişse bu klasördeki görseller kullanılır, örneğin assets/media.'))->columnSpanFull(),
                        ])
                        ->itemLabel(fn (array $state): ?string => data_get($state, 'title.tr'))
                        ->reorderable()
                        ->collapsible()
                        ->defaultItems(0)
                        ->addActionLabel(__('Set Ekle')),
                ]),
            EventsPage::SETTING => Section::make(__('Düğün ve Etkinlik Paketleri'))
                ->description(__('Paketlerin fiyatı ve metinleri. Paketlerin sayısı ve anahtarları sayfada sabittir. Her satır bir madde.'))
                ->columnSpanFull()
                ->key('events-tab')
                ->schema([self::packages(EventsPage::SETTING)]),
            SpaceScentingPage::SETTING => Section::make(__('Mekân Kokulandırma Paketleri'))
                ->description(__('Aylık fiyat ve metinler. Fiyatı boş paket “Fiyat Teklifi” olarak görünür. Her satır bir madde.'))
                ->columnSpanFull()
                ->key('space-tab')
                ->schema([self::packages(SpaceScentingPage::SETTING, quoted: true)]),
        };

        return Group::make([$component])
            ->statePath('settings')
            ->columnSpanFull()
            ->visible(fn (): bool => CatalogRoles::has(CatalogRoles::ADMIN));
    }

    /** The picture keeps its own name; a second "photo.jpg" gets a number instead of replacing the first. */
    private static function freeFileName(TemporaryUploadedFile $file): string
    {
        $name = $file->getClientOriginalName();
        $base = pathinfo($name, PATHINFO_FILENAME);
        $extension = pathinfo($name, PATHINFO_EXTENSION);

        for ($number = 2; Storage::disk(ImageVariants::DISK)->exists('press/'.$name); $number++) {
            $name = "{$base}-{$number}.{$extension}";
        }

        return $name;
    }

    private static function rate(string $name, string $label): TextInput
    {
        return TextInput::make(SustainabilityPage::SETTING.'.'.$name)->label($label)->integer()->minValue(1)->maxValue(100)->suffix('%');
    }

    /**
     * The texts written in a language that is off, by their Turkish text:
     * such a language has no field in the form.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function otherLanguages(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        if (is_string($value['tr'] ?? null)) {
            return [$value['tr'] => array_filter($value, fn (string $locale): bool => ! Locales::isActive($locale), ARRAY_FILTER_USE_KEY)];
        }

        return array_reduce($value, fn (array $texts, mixed $part): array => $texts + self::otherLanguages($part), []);
    }

    /** @param  array<string, array<string, mixed>>  $texts */
    private static function withOtherLanguages(mixed $value, array $texts): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        return is_string($value['tr'] ?? null)
            ? $value + ($texts[$value['tr']] ?? [])
            : array_map(fn (mixed $part): mixed => self::withOtherLanguages($part, $texts), $value);
    }

    /** The setting as the form shows it. */
    public static function state(string $key): mixed
    {
        return self::toForm($key, Setting::get(self::STORED[$key] ?? $key));
    }

    /**
     * Saves the form's state of a setting; false when it is what the page
     * shows already (so untouched defaults are not frozen into the
     * settings).
     */
    public static function save(string $key, mixed $state): bool
    {
        $current = self::toSetting($key, self::state($key));
        $value = self::withOtherLanguages(self::toSetting($key, $state), self::otherLanguages($current));

        if (self::comparable($value) === self::comparable($current)) {
            return false;
        }

        $stored = self::STORED[$key] ?? $key;

        /* “No open position” is kept; every other empty list means the page's own. */
        if ($value === null || ($value === [] && $key !== 'careers_jobs')) {
            Setting::query()->where('key', $stored)->get()->each->delete();
        } else {
            Setting::put($stored, $value);
        }

        return true;
    }

    /**
     * A setting as JSON without what the text editor alone changes: the
     * paragraph around a single line and the way it writes a character.
     */
    private static function comparable(mixed $value): string
    {
        if (is_array($value)) {
            array_walk_recursive($value, function (mixed &$text): void {
                if (is_string($text)) {
                    $text = html_entity_decode((string) preg_replace('#^<p>((?:(?!</?p>).)*)</p>$#su', '$1', $text), ENT_QUOTES | ENT_HTML5);
                }
            });
        }

        return (string) json_encode($value);
    }

    /**
     * The open safety notice of a form row, when what is saved says the same.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>|null
     */
    public static function savedNotice(array $row): ?array
    {
        $saved = SafetyNotices::find(SafetyNotices::id($row));

        if ($saved === null) {
            return null;
        }

        $current = self::noticeSetting(self::noticeForm($saved));

        return json_encode(self::withOtherLanguages(self::noticeSetting($row), self::otherLanguages($current))) === json_encode($current) ? $saved : null;
    }

    private static function packages(string $path, bool $quoted = false): Repeater
    {
        return Repeater::make($path)
            ->hiddenLabel()
            ->schema([
                Fields::translatableText('title', __('Paket Adı'), 60, required: true),
                Fields::translatableText('eyebrow', __('Üst Başlık'), 60, required: true),
                Fields::money('price', $quoted ? __('Aylık Fiyat') : __('Adet Başına Fiyat'))->required(! $quoted),
                Toggle::make('featured')->label(__('Öne Çıkan'))->inline(false),
                Fields::localeTabs('items', fn (string $locale): array => [
                    Textarea::make("items.{$locale}")->label(__('Maddeler'))->rows(4)->required($locale === 'tr'),
                ]),
            ])
            ->columns(['default' => 1, 'md' => 2])
            ->itemLabel(fn (array $state): ?string => data_get($state, 'title.tr'))
            ->addable(false)
            ->deletable(false)
            ->reorderable(false)
            ->collapsible();
    }

    /**
     * The packages of a page for the form: the panel's values over the
     * page's own, every other language from its translation file.
     *
     * @param  list<array<string, mixed>>  $defaults
     * @return list<array<string, mixed>>
     */
    private static function packagesForm(array $defaults, mixed $stored): array
    {
        $stored = collect((array) $stored)->filter(fn (mixed $item): bool => is_array($item))->keyBy('id');
        $written = fn (string $key, string $locale): string => (string) App::make('translator')->get($key, [], $locale);

        return array_map(function (array $package) use ($stored, $written): array {
            $own = (array) $stored->get($package['id'], []);

            return [
                'id' => $package['id'],
                'title' => SettingsPage::textForm($own['title'] ?? Locales::each(fn (string $locale): string => $written($package['title'], $locale))),
                'eyebrow' => SettingsPage::textForm($own['eyebrow'] ?? Locales::each(fn (string $locale): string => $written($package['eyebrow'], $locale))),
                'price' => array_key_exists('price', $own) ? $own['price'] : $package['price'],
                'featured' => (bool) ($own['featured'] ?? $package['featured']),
                'items' => Locales::each(fn (string $locale): string => implode("\n", (array) ($own['items'][$locale] ?? array_map(
                    fn (string $item): string => $written($item, $locale),
                    $package['items'],
                )))),
            ];
        }, $defaults);
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private static function packageSetting(array $state): array
    {
        $lines = fn (mixed $text): array => array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) $text) ?: []), 'strlen'));

        return [
            'id' => (string) $state['id'],
            'title' => SettingsPage::text($state['title'] ?? null),
            'eyebrow' => SettingsPage::text($state['eyebrow'] ?? null),
            'price' => filled($state['price'] ?? null) ? (int) $state['price'] : null,
            'featured' => (bool) ($state['featured'] ?? false),
            'items' => array_filter(array_map($lines, (array) ($state['items'] ?? []))),
        ];
    }

    private static function notices(string $path): Repeater
    {
        return Repeater::make($path)
            ->hiddenLabel()
            ->schema([
                Hidden::make('id')->default(fn (): string => Str::lower(Str::random(10))),
                Fields::translatableText('title', __('Başlık'), 120, required: true),
                Fields::translatableText('product', __('Ürün'), 200, required: true),
                Select::make('products')
                    ->label(__('İlgili Ürünler'))
                    ->options(fn (): array => Options::products())
                    ->multiple()
                    ->searchable()
                    ->helperText(__('Uyarı bu ürünlerin sayfasında görünür; e-posta bunları alanlara gider. Bu ürünleri içeren hediye setleri kendiliğinden eklenir.')),
                Grid::make(['default' => 1, 'md' => 2])->schema([
                    DatePicker::make('sold_from')
                        ->label(__('İlk Satış Günü'))
                        ->native(false)
                        ->displayFormat('d.m.Y')
                        ->helperText(__('Yalnız bir parti etkilendiyse; boşsa bütün siparişler.')),
                    DatePicker::make('sold_to')
                        ->label(__('Son Satış Günü'))
                        ->native(false)
                        ->displayFormat('d.m.Y')
                        ->afterOrEqual('sold_from'),
                ]),
                Fields::translatableTextarea('risk', __('Risk'), 600, 2, required: true),
                Fields::translatableTextarea('action', __('Ne Yaptık?'), 600, 2, required: true),
                Repeater::make('timeline')
                    ->label(__('Zaman Çizelgesi'))
                    ->schema([
                        Fields::translatableText('stage', __('Aşama'), 60, required: true),
                        Fields::translatableText('date', __('Tarih (yazıyla)'), 60, required: true),
                        Select::make('state')
                            ->label(__('Durum'))
                            ->options(['complete' => __('Tamamlandı'), 'current' => __('Sürüyor')])
                            ->placeholder(__('Bekliyor')),
                    ])
                    ->columns(3)
                    ->itemLabel(fn (array $state): ?string => data_get($state, 'stage.tr'))
                    ->reorderable()
                    ->addActionLabel(__('Aşama Ekle')),
            ])
            ->itemLabel(fn (array $state): ?string => data_get($state, 'title.tr'))
            ->collapsible()
            ->defaultItems(0)
            ->addActionLabel(__('Duyuru Ekle'));
    }

    private static function toForm(string $key, mixed $value): mixed
    {
        return match ($key) {
            'box_builder' => ['groups' => array_map(fn (array $group): array => [
                'title' => SettingsPage::textForm($group['title'] ?? null),
                'products' => self::knownProducts($group['products'] ?? []),
            ], array_values(array_filter((array) data_get($value, 'groups', BoxSet::DEFAULT_GROUPS), 'is_array')) ?: BoxSet::DEFAULT_GROUPS)],
            'stockists' => StockistsSettings::form($value),
            'recalls' => (function () use ($value): array {
                $notices = is_array($value) ? $value : RecallsPage::DEFAULTS;

                return [
                    'open' => array_map(self::noticeForm(...), array_values(array_filter((array) ($notices['open'] ?? []), 'is_array'))),
                    'past' => array_map(self::noticeForm(...), array_values(array_filter((array) ($notices['past'] ?? []), 'is_array'))),
                ];
            })(),
            'early_access' => (function () use ($value): array {
                $settings = array_replace(EarlyAccessPage::DEFAULTS, array_filter((array) $value, fn (mixed $item): bool => filled($item)));

                return [...$settings, 'name' => SettingsPage::textForm($settings['name'] ?? null), 'products' => self::knownProducts($settings['products'])];
            })(),
            SustainabilityPage::SETTING => SustainabilityPage::stored(),
            'faq' => FaqSettings::form($value),
            'careers_jobs' => CareersSettings::form($value),
            HelpPage::SETTING => HelpSettings::form($value),
            EngravingPage::SETTING => EngravingPage::productSlugs(),
            RefillProgramPage::SETTING => RefillProgramPage::choice(),
            CareHubPage::SETTING => array_values(array_intersect(
                array_filter((array) $value, 'is_string'),
                BlogPost::query()->get()->map(fn (BlogPost $post): string => (string) $post->translate('slug', 'tr'))->all(),
            )),
            PressKit::SETTING => is_array($value) && $value !== []
                ? array_map(fn (array $set): array => [
                    'key' => (string) ($set['key'] ?? ''),
                    'title' => SettingsPage::textForm($set['title'] ?? null),
                    'files' => array_values((array) ($set['files'] ?? [])),
                    'folder' => $set['folder'] ?? '',
                ], array_values(array_filter($value, 'is_array')))
                : array_values(array_map(fn (array $set, string $setKey): array => [
                    'key' => $setKey,
                    'title' => SettingsPage::textForm(Locales::each(fn (string $locale): string => (string) App::make('translator')->get($set[1], [], $locale))),
                    'files' => [],
                    'folder' => $set[0],
                ], PressKit::SETS, array_keys(PressKit::SETS))),
            EventsPage::SETTING => self::packagesForm(EventsPage::PACKAGES, $value),
            SpaceScentingPage::SETTING => self::packagesForm(SpaceScentingPage::PACKAGES, $value),
            default => $value,
        };
    }

    private static function toSetting(string $key, mixed $state): mixed
    {
        return match ($key) {
            'box_builder' => array_filter(['groups' => array_values(array_filter(array_map(fn (array $group): array => [
                'title' => SettingsPage::text($group['title'] ?? null),
                'products' => array_values((array) ($group['products'] ?? [])),
            ], (array) ($state['groups'] ?? [])), fn (array $group): bool => $group['products'] !== []))]),
            'stockists' => StockistsSettings::setting($state),
            'recalls' => [
                'open' => array_values(array_map(self::noticeSetting(...), (array) ($state['open'] ?? []))),
                'past' => array_values(array_map(self::noticeSetting(...), (array) ($state['past'] ?? []))),
            ],
            'early_access' => [
                'name' => SettingsPage::text($state['name'] ?? null),
                'opens_at' => substr((string) $state['opens_at'], 0, 16),
                'products' => array_values((array) $state['products']),
                'ships_at' => filled($state['ships_at'] ?? null) ? substr((string) $state['ships_at'], 0, 10) : null,
                'notify' => (string) $state['notify'],
            ],
            SustainabilityPage::SETTING => array_map(
                fn (string $rate): ?int => filled($state[$rate] ?? null) ? (int) $state[$rate] : null,
                ['packaging' => 'packaging', 'recycled' => 'recycled'],
            ),
            'faq' => FaqSettings::setting($state),
            'careers_jobs' => CareersSettings::setting($state),
            HelpPage::SETTING => HelpSettings::setting($state),
            RefillProgramPage::SETTING => ProductSettings::refillSetting($state),
            EngravingPage::SETTING, CareHubPage::SETTING => array_values(array_map('strval', (array) $state)),
            PressKit::SETTING => array_values(array_map(fn (array $set): array => [
                'key' => filled($set['key'] ?? null) ? (string) $set['key'] : Str::lower(Str::random(10)),
                'folder' => trim((string) ($set['folder'] ?? ''), '/'),
                'title' => SettingsPage::text($set['title'] ?? null),
                ...(($files = array_values(array_filter((array) ($set['files'] ?? []), 'is_string'))) !== [] ? ['files' => $files] : []),
            ], (array) $state)),
            EventsPage::SETTING, SpaceScentingPage::SETTING => array_values(array_map(self::packageSetting(...), (array) $state)),
            default => $state,
        };
    }

    /**
     * The slugs of products that exist, in the order given (a product
     * deleted since would block the form's validation).
     *
     * @return list<string>
     */
    private static function knownProducts(mixed $slugs): array
    {
        $known = Options::productSlugs();

        return array_values(array_filter((array) $slugs, fn (mixed $slug): bool => is_string($slug) && array_key_exists($slug, $known)));
    }

    /**
     * @param  array<string, mixed>  $notice
     * @return array<string, mixed>
     */
    private static function noticeForm(array $notice): array
    {
        return [
            'id' => SafetyNotices::id($notice),
            'products' => array_values(array_intersect(SafetyNotices::products($notice), array_keys(Options::products()))),
            'sold_from' => $notice['sold_from'] ?? null,
            'sold_to' => $notice['sold_to'] ?? null,
            'title' => SettingsPage::textForm($notice['title'] ?? null),
            'product' => SettingsPage::textForm($notice['product'] ?? null),
            'risk' => SettingsPage::textForm($notice['risk'] ?? null),
            'action' => SettingsPage::textForm($notice['action'] ?? null),
            'timeline' => array_map(fn (array $stage): array => [
                'stage' => SettingsPage::textForm($stage[0] ?? null),
                'date' => SettingsPage::textForm($stage[1] ?? null),
                'state' => $stage[2] ?? null,
            ], array_values(array_filter((array) ($notice['timeline'] ?? []), 'is_array'))),
        ];
    }

    /**
     * @param  array<string, mixed>  $notice
     * @return array<string, mixed>
     */
    private static function noticeSetting(array $notice): array
    {
        $day = fn (string $key): ?string => filled($notice[$key] ?? null) ? substr((string) $notice[$key], 0, 10) : null;

        return [
            'id' => SafetyNotices::id($notice),
            ...array_filter(['products' => SafetyNotices::products($notice), 'sold_from' => $day('sold_from'), 'sold_to' => $day('sold_to')]),
            'title' => SettingsPage::text($notice['title'] ?? null),
            'product' => SettingsPage::text($notice['product'] ?? null),
            'risk' => SettingsPage::text($notice['risk'] ?? null),
            'action' => SettingsPage::text($notice['action'] ?? null),
            'timeline' => array_values(array_map(fn (array $stage): array => [
                SettingsPage::text($stage['stage'] ?? null),
                SettingsPage::text($stage['date'] ?? null),
                $stage['state'] ?? null,
            ], (array) ($notice['timeline'] ?? []))),
        ];
    }
}
