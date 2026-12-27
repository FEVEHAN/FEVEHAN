<?php

namespace App\Filament\Resources\BlogPosts\Schemas;

use App\Domain\Content\Blog\Blog;
use App\Domain\Content\EditorText;
use App\Domain\Media\ImageVariants;
use App\Filament\Support\ContentFields;
use App\Filament\Support\Fields;
use App\Filament\Support\Options;
use App\Filament\Support\RichText;
use App\Models\Author;
use App\Models\BlogPost;
use App\Support\Localization\Locales;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BlogPostForm
{
    /** Words read in a minute, for the reading time. */
    public const WORDS_PER_MINUTE = 200;

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Group::make()->columnSpanFull()->schema([
                    Group::make()->key('post')->schema([
                        Section::make(__('Yazı'))
                            ->columns(['default' => 1, 'md' => 2])
                            ->schema([
                                Fields::nameAndSlug(BlogPost::class, __('Başlık'), 120, source: 'title'),
                                Fields::translatableTextarea('excerpt', __('Özet'), 300, 2),
                            ])
                            ->columnSpanFull(),
                        Section::make(__('Kısaca'))
                            ->description(__('Yazının başında madde madde özet.'))
                            ->collapsible()
                            ->schema([
                                Fields::localeTabs('summary', fn (string $locale): array => [
                                    ContentFields::lines("summary.{$locale}", __('Kısaca'))->hiddenLabel(),
                                ]),
                            ])
                            ->columnSpanFull(),
                    ]),
                    Group::make()->key('text')->schema([
                        Section::make(__('Metin'))
                            ->description(__('Başlıklar, listeler, tablolar ve bağlantılar. Kaydederken temizlenir; betik, stil ve dış içerik kalkar, h2 ve h3 başlıklarına çapa verilir.'))
                            ->schema([
                                Fields::localeTabs('body', fn (string $locale): array => [
                                    ContentFields::body("body.{$locale}", $locale === 'tr'),
                                ]),
                            ])
                            ->columnSpanFull(),
                    ]),
                    Group::make()->key('publishing')->schema([
                        Section::make(__('Yayın'))
                            ->columns(['default' => 1, 'md' => 2])
                            ->schema([
                                Select::make('blog_category_id')
                                    ->label(__('Kategori'))
                                    ->options(fn (): array => Options::blogCategories())
                                    ->helperText(__('İsteğe bağlı: kategorisiz yazı yalnız blog listesinde görünür.'))
                                    ->native(false),
                                Select::make('author_id')
                                    ->label(__('Yazar'))
                                    ->options(fn (): array => Options::authors())
                                    ->required()
                                    ->native(false),
                                DateTimePicker::make('published_at')
                                    ->label(__('Yayın Tarihi'))
                                    ->native(false)
                                    ->seconds(false)
                                    ->dehydrateStateUsing(Fields::keepsSeconds('published_at'))
                                    ->displayFormat('d.m.Y H:i')
                                    ->helperText(__('Boşsa taslaktır; ileri bir tarih yazıyı o an yayınlar.')),
                                DateTimePicker::make('revised_at')
                                    ->label(__('Güncelleme Tarihi'))
                                    ->native(false)
                                    ->seconds(false)
                                    ->dehydrateStateUsing(Fields::keepsSeconds('revised_at'))
                                    ->displayFormat('d.m.Y H:i')
                                    ->afterOrEqual('published_at'),
                                TextInput::make('reading_minutes')
                                    ->label(__('Okuma Süresi (dakika)'))
                                    ->integer()
                                    ->minValue(1)
                                    ->maxValue(60)
                                    ->helperText(__('Boşsa Türkçe metnin uzunluğundan hesaplanır.')),
                                Toggle::make('is_featured')->label(__('Öne Çıkan'))->inline(false),
                                Select::make('reviewer')
                                    ->label(__('Denetleyen'))
                                    ->options(fn (Get $get): array => ($author = Author::query()->find($get('author_id'))) ? Blog::members($author)->pluck('name', 'name')->all() : [])
                                    ->placeholder(__('Yok'))
                                    ->native(false)
                                    ->helperText(__('Yazarın ekibinden biri; yazının yanında “Bu yazıyı … denetledi” satırı çıkar.')),
                            ])
                            ->columnSpanFull(),
                        Section::make(__('Yazıdaki Ürünler'))
                            ->description(__('Yazının sonunda gösterilir; ilk ürün yazının ana ürünüdür.'))
                            ->columns(['default' => 1, 'md' => 2])
                            ->schema([
                                Select::make('product_ids')
                                    ->label(__('Ürünler'))
                                    ->options(fn (): array => Options::products())
                                    ->multiple()
                                    ->searchable()
                                    ->live()
                                    ->dehydrated(false),
                                Select::make('inline_product_id')
                                    ->label(__('Metnin İçinde Gösterilen'))
                                    ->options(fn (Get $get): array => array_intersect_key(Options::products(), array_flip(array_map('intval', (array) $get('product_ids')))))
                                    ->placeholder(__('Yok'))
                                    ->dehydrated(false),
                            ])
                            ->collapsible()
                            ->columnSpanFull(),
                    ]),
                    Group::make()->key('cover')->schema([
                        Section::make(__('Kapak'))
                            ->columns(['default' => 1, 'md' => 2])
                            ->schema([
                                FileUpload::make('cover_image')
                                    ->label(__('Kapak Görseli'))
                                    ->disk(ImageVariants::DISK)
                                    ->directory('blog')
                                    ->image()
                                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                                    ->maxSize(10240)
                                    ->rule(Rule::dimensions()->minWidth(1200)->maxWidth(8000))
                                    ->validationMessages(['dimensions' => __('Kapak görseli en az 1200, en çok 8000 piksel genişliğinde olmalı.')])
                                    ->imageEditor()
                                    ->imageEditorAspectRatioOptions(['16:9', '3:2', '4:3'])
                                    ->preventFilePathTampering()
                                    ->helperText(__('En az 1200 piksel genişlik; küçük boyları kuyrukta üretilir.'))
                                    ->columnSpanFull(),
                                Fields::shape(),
                                Fields::tone(),
                            ])
                            ->columnSpanFull(),
                    ]),
                    Group::make()->key('video')->schema([
                        Section::make(__('Yazı Videosu'))
                            ->description(__('Metnin içinde, belirttiğiniz bloktan sonra gösterilir. Kendiliğinden başlamaz; altyazı ve metin dökümü erişilebilirlik için gerekir.'))
                            ->columns(['default' => 1, 'md' => 2])
                            ->schema([
                                TextInput::make('video.src')->label(__('Video Adresi'))->maxLength(255)->regex('/^(\/(?!\/)[^\s]*|https:\/\/[^\s]+)$/')->helperText(__('WebM ya da MP4; “/” ile başlayan yol ya da https adresi.'))->live(onBlur: true),
                                TextInput::make('video.mp4')->label(__('MP4 Yedeği'))->maxLength(255)->regex('/^(\/(?!\/)[^\s]*|https:\/\/[^\s]+)$/'),
                                TextInput::make('video.poster')->label(__('Durağan Görsel'))->maxLength(255)->regex('/^(\/(?!\/)[^\s]*|https:\/\/[^\s]+)$/')->required(fn (Get $get): bool => filled($get('video.src'))),
                                TextInput::make('video.captions')->label(__('Altyazı (WebVTT)'))->maxLength(255)->regex('/^(\/(?!\/)[^\s]*|https:\/\/[^\s]+)$/')->required(fn (Get $get): bool => filled($get('video.src'))),
                                TextInput::make('media_after')->label(__('Kaçıncı Bloktan Sonra'))->integer()->minValue(0)->maxValue(200)->helperText(__('Boşsa metnin sonunda gösterilir.')),
                                Fields::localeTabs('video-title', fn (string $locale): array => [
                                    TextInput::make("video.title.{$locale}")->label(__('Video Başlığı'))->maxLength(160)->required(fn (Get $get): bool => $locale === 'tr' && filled($get('video.src'))),
                                    Textarea::make("video.transcript.{$locale}")->label(__('Metin Dökümü'))->rows(4)->helperText(__('Basit HTML; kaydederken temizlenir.'))->required(fn (Get $get): bool => $locale === 'tr' && filled($get('video.src'))),
                                ]),
                            ])
                            ->columnSpanFull(),
                    ]),
                    Group::make()->key('seo')->schema([Fields::seo()->collapsible(false)]),
                ]),
            ]);
    }

    /**
     * The related products for the form, in order, and the inline one.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function fill(array $data, BlogPost $post): array
    {
        $products = $post->products()->get(['products.id']);

        $data['product_ids'] = $products->modelKeys();
        $data['inline_product_id'] = $products->first(fn (Model $product): bool => (bool) $product->getRelation('pivot')->getAttribute('is_inline'))?->getKey();

        foreach ((array) ($data['summary'] ?? []) as $locale => $lines) {
            $data['summary'][$locale] = EditorText::fromLines($lines, bullets: true);
        }

        return $data;
    }

    /**
     * Body cleaned per language, empty summary rows dropped, and the
     * reading time counted from the Turkish body when left empty. The video
     * keeps what the form has no field for (its id, the captions' language)
     * and the title and transcript of a language that is off.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function prepare(array $data, ?BlogPost $post = null): array
    {
        if (array_key_exists('body', $data)) {
            $data['body'] = RichText::cleanTranslations((array) $data['body']);
        }

        if (array_key_exists('summary', $data)) {
            $summary = [];

            foreach ((array) $data['summary'] as $locale => $text) {
                $summary[$locale] = ContentFields::cleanLines($text, "summary.{$locale}", 300, 6);
            }

            $data['summary'] = array_filter($summary) ?: null;
        }

        if (array_key_exists('video', $data)) {
            $video = (array) $data['video'];

            if (blank($video['src'] ?? null)) {
                $data['video'] = null;
                $data['media_after'] = $data['media_after'] ?? null;
            } else {
                $video['transcript'] = RichText::cleanTranslations((array) ($video['transcript'] ?? []));
                $video['title'] = array_filter(array_map(fn (mixed $title): string => trim((string) $title), (array) ($video['title'] ?? [])), 'strlen');
                $stored = (array) ($post?->getAttribute('video') ?? []);

                foreach (['title', 'transcript'] as $text) {
                    foreach ((array) ($stored[$text] ?? []) as $locale => $value) {
                        if (! Locales::isActive((string) $locale) && filled($value)) {
                            $video[$text][$locale] ??= $value;
                        }
                    }
                }

                $data['video'] = array_filter([...array_diff_key($stored, $video), ...$video], fn (mixed $value): bool => filled($value));
            }
        }

        if (blank($data['reading_minutes'] ?? null) && array_key_exists('body', $data)) {
            $data['reading_minutes'] = self::readingMinutes(data_get($data, 'body.tr'));
        }

        return $data;
    }

    public static function readingMinutes(?string $html): int
    {
        $words = count(preg_split('/\s+/u', trim(html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5)), -1, PREG_SPLIT_NO_EMPTY) ?: []);

        return (int) max(1, min(60, (int) ceil($words / self::WORDS_PER_MINUTE)));
    }

    /**
     * Saves the related products in the order chosen, marking the inline one.
     *
     * @param  array<int, int|string>  $productIds
     */
    public static function syncProducts(BlogPost $post, array $productIds, mixed $inlineId): void
    {
        $sync = [];

        foreach (array_values(array_unique(array_map('intval', $productIds))) as $sort => $id) {
            $sync[$id] = ['sort' => $sort, 'is_inline' => (int) $inlineId === $id];
        }

        $post->products()->sync($sync);
    }

    /** The state of a post: draft, scheduled or published. */
    public static function state(BlogPost $post): string
    {
        return match (true) {
            $post->published_at === null => 'draft',
            $post->published_at->isFuture() => 'scheduled',
            default => 'published',
        };
    }

    /** @return array<string, string> */
    public static function stateLabels(): array
    {
        return [
            'draft' => __('Taslak'),
            'scheduled' => __('Zamanlandı'),
            'published' => __('Yayında'),
        ];
    }

    public static function stateColor(string $state): string
    {
        return match ($state) {
            'published' => 'success',
            'scheduled' => 'info',
            default => 'gray',
        };
    }

    public static function excerptOf(BlogPost $post): string
    {
        return Str::limit((string) $post->translate('excerpt', 'tr'), 120);
    }
}
