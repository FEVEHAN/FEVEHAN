<?php

namespace App\Filament\Resources\Scents\Schemas;

use App\Filament\Support\ContentFields;
use App\Filament\Support\Fields;
use App\Filament\Support\Options;
use App\Filament\Support\RichText;
use App\Models\Scent;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ScentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Group::make()->columnSpanFull()->schema([
                    Group::make()->key('general')->schema([
                        Section::make(__('Koku Koleksiyonu'))
                            ->columns(['default' => 1, 'md' => 2])
                            ->schema([
                                TextEntry::make('rule')->hiddenLabel()->state(__('Adı “Mango Koleksiyonu” biçiminde yazın. Koleksiyon, içinde en az iki farklı ürün türü (örneğin sprey ve mum) olunca sitede görünür.'))->columnSpanFull(),
                                Fields::nameAndSlug(Scent::class, __('Koleksiyon Adı'), 80),
                                Select::make('scent_family_id')
                                    ->label(__('Koku'))
                                    ->options(fn (): array => Options::scentFamilies())
                                    ->native(false),
                                Toggle::make('is_active')->label(__('Sayfası yayında.'))->default(true)->inline(false),
                                Fields::translatableTextarea('lead', __('Giriş Cümlesi'), 300, 2),
                            ])
                            ->columnSpanFull(),
                        Section::make(__('Uyumlu Ürünler'))
                            ->description(__('Koleksiyonun sayfasında “Birlikte İyi Gider” bölümünde gösterilir; iki dilde aynıdır.'))
                            ->schema([
                                Select::make('pairs')
                                    ->hiddenLabel()
                                    ->options(fn (): array => Options::productSlugs())
                                    ->multiple()
                                    ->searchable()
                                    ->dehydrated(false),
                            ])
                            ->columnSpanFull(),
                        Section::make(__('Maket'))
                            ->columns(2)
                            ->collapsible()
                            ->schema([Fields::shape(), Fields::tone()])
                            ->columnSpanFull(),
                    ]),
                    Section::make(__('Sayfa İçeriği'))->columnSpanFull()->key('page-content')->schema([
                        Fields::localeTabs('content', fn (string $locale): array => [
                            Textarea::make("content.{$locale}.journey_intro")->label(__('Koku Yolculuğu'))->rows(3)->maxLength(600),
                            ContentFields::iconRows("content.{$locale}.rooms", __('Odalar'), 6),
                            ContentFields::richText("content.{$locale}.story", __('Hikâye')),
                            ContentFields::faq("content.{$locale}.faq"),
                        ]),
                    ]),
                    Group::make()->key('seo')->schema([Fields::seo()->collapsible(false)]),
                ]),
            ]);
    }

    /**
     * The pairings shown in the form: the Turkish list (both languages hold the same).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function fill(array $data): array
    {
        $data['pairs'] = array_values((array) data_get($data, 'content.tr.pairs', data_get($data, 'content.en.pairs', [])));

        foreach ((array) ($data['content'] ?? []) as $locale => $page) {
            if (is_array($page) && array_key_exists('faq', $page)) {
                $data['content'][$locale]['faq'] = ContentFields::faqText($page['faq']);
            }
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $pairs
     * @return array<string, mixed>
     */
    public static function prepare(array $data, array $pairs = []): array
    {
        if (! array_key_exists('content', $data)) {
            return $data;
        }

        $pairs = array_values(array_filter($pairs, 'filled'));
        $content = [];

        foreach (Fields::locales() as $locale) {
            $page = (array) data_get($data, "content.{$locale}", []);
            unset($page['pairs']);

            $content[$locale] = [
                ...$page,
                'journey_intro' => trim((string) ($page['journey_intro'] ?? '')),
                'rooms' => ContentFields::cleanIconRows($page['rooms'] ?? []),
                'story' => RichText::clean($page['story'] ?? null),
                'faq' => ContentFields::cleanFaq($page['faq'] ?? null, "content.{$locale}.faq"),
            ];

            $content[$locale] = array_filter($content[$locale], fn (mixed $value): bool => filled($value));

            if ($content[$locale] !== [] && $pairs !== []) {
                $content[$locale]['pairs'] = $pairs;
            }
        }

        if ($pairs !== [] && $content['tr'] === []) {
            $content['tr'] = ['pairs' => $pairs];
        }

        $data['content'] = ContentFields::prune($content);

        return $data;
    }
}
