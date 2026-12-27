<?php

namespace App\Filament\Resources\ScentNotes\Schemas;

use App\Domain\Content\EditorText;
use App\Enums\NoteTier;
use App\Filament\Support\ContentFields;
use App\Filament\Support\Fields;
use App\Filament\Support\Options;
use App\Models\ScentNote;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ScentNoteForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Group::make()->columnSpanFull()->schema([
                    Group::make()->key('general')->schema([
                        Section::make(__('Nota'))
                            ->columns(['default' => 1, 'md' => 3])
                            ->schema([
                                Fields::nameAndSlug(ScentNote::class, __('Nota Adı'), 60),
                                Select::make('scent_family_id')
                                    ->label(__('Koku'))
                                    ->options(fn (): array => Options::scentFamilies())
                                    ->native(false),
                                Select::make('tier')
                                    ->label(__('Olağan Katmanı'))
                                    ->options([
                                        0 => NoteTier::Top->label(),
                                        1 => NoteTier::Heart->label(),
                                        2 => NoteTier::Base->label(),
                                    ])
                                    ->default(1)
                                    ->required()
                                    ->native(false),
                                TextInput::make('sort')->label(__('Sıralama'))->integer()->minValue(0)->maxValue(65535)->default(0),
                                Fields::translatableTextarea('lead', __('Giriş Cümlesi'), 300, 2),
                                Toggle::make('is_published')->label(__('Yayında'))->default(true),
                            ])
                            ->columnSpanFull(),
                        Section::make(__('Maket'))
                            ->columns(2)
                            ->collapsible()
                            ->schema([Fields::shape(), Fields::tone()])
                            ->columnSpanFull(),
                    ]),
                    Group::make()->key('page-content')->schema([
                        Section::make(__('Notanın Sayfası'))
                            ->description(__('Boş bırakılan dilde notanın uzun sayfası gösterilmez.'))
                            ->schema([Fields::localeTabs('content', fn (string $locale): array => self::content($locale))])
                            ->columnSpanFull(),
                    ]),
                    Group::make()->key('seo')->schema([Fields::seo()->collapsible(false)]),
                ]),
            ]);
    }

    /** @return array<int, mixed> */
    private static function content(string $locale): array
    {
        $path = "content.{$locale}";

        return [
            ContentFields::lines("{$path}.smell", __('Nasıl Kokar?'), bullets: false),
            Grid::make(['default' => 1, 'md' => 2])->schema([
                TextInput::make("{$path}.character")->label(__('Karakteri'))->maxLength(120),
                TextInput::make("{$path}.season")->label(__('Mevsimi'))->maxLength(160),
            ]),
            Grid::make(['default' => 1, 'md' => 3])->schema([
                self::scale("{$path}.profile.warmth", __('Sıcaklık')),
                self::scale("{$path}.profile.sweetness", __('Tatlılık')),
                self::scale("{$path}.profile.lasting", __('Kalıcılık')),
            ]),
            Repeater::make("{$path}.sources")
                ->label(__('Kaynakları'))
                ->schema([
                    TextInput::make('name')->label(__('Ad'))->required()->maxLength(80),
                    TextInput::make('botanical')->label(__('Botanik Adı'))->maxLength(80),
                    TextInput::make('origin')->label(__('Köken'))->maxLength(120),
                    TextInput::make('smell')->label(__('Kokusu'))->maxLength(200),
                ])
                ->table([
                    TableColumn::make(__('Ad'))->markAsRequired(),
                    TableColumn::make(__('Botanik Adı')),
                    TableColumn::make(__('Köken')),
                    TableColumn::make(__('Kokusu')),
                ])
                ->compact()
                ->reorderable()
                ->defaultItems(0)
                ->addActionLabel(__('Kaynak Ekle')),
            Textarea::make("{$path}.made")->label(__('Nasıl Elde Edilir?'))->rows(3)->maxLength(1500),
            Textarea::make("{$path}.ours")->label(__('Ürünlerimizde'))->rows(3)->maxLength(1500),
            Repeater::make("{$path}.pairs")
                ->label(__('Uyumlu Notalar'))
                ->schema([
                    TextInput::make('note')->label(__('Nota'))->required()->maxLength(60),
                    TextInput::make('why')->label(__('Neden'))->required()->maxLength(240),
                ])
                ->table([
                    TableColumn::make(__('Nota'))->width('12rem')->markAsRequired(),
                    TableColumn::make(__('Neden'))->markAsRequired(),
                ])
                ->compact()
                ->reorderable()
                ->defaultItems(0)
                ->addActionLabel(__('Nota Ekle')),
            ContentFields::iconRows("{$path}.home", __('Evde Kullanım'), 6),
            ContentFields::faq("{$path}.faq", richAnswer: false),
        ];
    }

    private static function scale(string $name, string $label): Select
    {
        return Select::make($name)
            ->label($label)
            ->options([1 => '1', 2 => '2', 3 => '3', 4 => '4', 5 => '5'])
            ->native(false);
    }

    /**
     * The paragraphs and the questions as the editors show them.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function fill(array $data): array
    {
        foreach ((array) ($data['content'] ?? []) as $locale => $page) {
            if (is_array($page)) {
                $data['content'][$locale]['smell'] = EditorText::fromLines($page['smell'] ?? [], bullets: false);
                $data['content'][$locale]['faq'] = ContentFields::faqText($page['faq'] ?? []);
            }
        }

        return $data;
    }

    /**
     * The note page per language without empty parts; a language with
     * nothing left goes (its page is then not shown).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function prepare(array $data): array
    {
        if (! array_key_exists('content', $data)) {
            return $data;
        }

        $content = [];

        foreach ((array) $data['content'] as $locale => $page) {
            $page = (array) $page;
            $rows = fn (string $key, array $fields): array => array_values(array_filter(
                array_map(fn (mixed $row): array => array_map(fn (string $field): string => trim((string) data_get($row, $field, '')), array_combine($fields, $fields)), (array) ($page[$key] ?? [])),
                fn (array $row): bool => trim(implode('', $row)) !== '',
            ));

            $content[$locale] = [
                'smell' => ContentFields::cleanLines($page['smell'] ?? null, "content.{$locale}.smell", 1200),
                'character' => trim((string) ($page['character'] ?? '')),
                'season' => trim((string) ($page['season'] ?? '')),
                'profile' => array_map('intval', array_filter((array) ($page['profile'] ?? []), 'filled')),
                'sources' => $rows('sources', ['name', 'botanical', 'origin', 'smell']),
                'made' => trim((string) ($page['made'] ?? '')),
                'ours' => trim((string) ($page['ours'] ?? '')),
                'pairs' => $rows('pairs', ['note', 'why']),
                'home' => ContentFields::cleanIconRows($page['home'] ?? []),
                'faq' => ContentFields::cleanFaq($page['faq'] ?? null, "content.{$locale}.faq", richAnswer: false),
            ];
        }

        $data['content'] = ContentFields::prune($content);

        return $data;
    }
}
