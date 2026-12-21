<?php

namespace App\Filament\Resources\Categories\Schemas;

use App\Filament\Support\ContentFields;
use App\Filament\Support\Fields;
use App\Filament\Support\Options;
use App\Filament\Support\RichText;
use App\Models\Category;
use Closure;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class CategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Group::make()->columnSpanFull()->schema([
                    Group::make()->key('general')->schema(self::general()),
                    Section::make(__('Rehber'))->columnSpanFull()->key('guide-tab')->schema([
                        Fields::localeTabs('guide', fn (string $locale): array => [
                            TextInput::make("guide.{$locale}.title")->label(__('Rehber Başlığı'))->maxLength(120),
                            ContentFields::richText("guide.{$locale}.intro", __('Giriş')),
                            Repeater::make("guide.{$locale}.sections")
                                ->label(__('Bölümler'))
                                ->schema([
                                    TextInput::make('title')->label(__('Başlık'))->required()->maxLength(120),
                                    TextInput::make('id')
                                        ->label(__('Çapa'))
                                        ->maxLength(60)
                                        ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                                        ->helperText(__('Boşsa başlıktan üretilir; içindekiler bağlantısı buna gider.')),
                                    ContentFields::richText('html', __('Metin'))->required()->columnSpanFull(),
                                ])
                                ->columns(2)
                                ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
                                ->collapsible()
                                ->reorderable()
                                ->defaultItems(0)
                                ->addActionLabel(__('Bölüm Ekle')),
                        ]),
                    ]),
                    Section::make(__('Sık Sorulan Sorular'))->columnSpanFull()->key('faq-tab')->schema([
                        Fields::localeTabs('faq', fn (string $locale): array => [ContentFields::faq("faq.{$locale}")]),
                    ]),
                    Group::make()->key('seo')->schema([Fields::seo()->collapsible(false)]),
                ]),
            ]);
    }

    /** @return array<int, mixed> */
    private static function general(): array
    {
        return [
            Section::make(__('Kategori'))
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    Fields::nameAndSlug(Category::class, __('Kategori Adı'), 80),
                    Select::make('parent_id')
                        ->label(__('Üst Kategori'))
                        ->options(fn (?Model $record): array => Options::categories(rootsOnly: true, except: $record?->getKey()))
                        ->placeholder(__('Yok (ana kategori)'))
                        ->native(false)
                        ->rules([
                            fn (?Model $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                                if (blank($value) || $record === null) {
                                    return;
                                }

                                if ((int) $value === (int) $record->getKey()) {
                                    $fail(__('Kategori kendisinin üst kategorisi olamaz.'));
                                } elseif (Category::query()->where('parent_id', $record->getKey())->exists()) {
                                    $fail(__('Alt kategorileri olan bir kategori başka bir kategorinin altına taşınamaz.'));
                                }
                            },
                        ])
                        ->helperText(__('Kategoriler tek düzeylidir: Mum › Kokulu Mum.')),
                    TextInput::make('sort')->label(__('Sıralama'))->integer()->minValue(0)->maxValue(65535)->default(0),
                    Fields::translatableTextarea('lead', __('Giriş Cümlesi'), 300, 2),
                    Fields::translatableTextarea('description', __('Açıklama'), 2000, 4),
                    Toggle::make('is_active')->label(__('Mağazada görünür'))->default(true),
                ])
                ->columnSpanFull(),
            Section::make(__('Maket'))
                ->columns(2)
                ->schema([Fields::shape(), Fields::tone()])
                ->collapsible()
                ->columnSpanFull(),
        ];
    }

    /**
     * The guide and the questions, cleaned: rich text through the allow
     * list, a section without an anchor gets one from its title.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function prepare(array $data): array
    {
        if (array_key_exists('guide', $data)) {
            $guide = [];

            foreach ((array) $data['guide'] as $locale => $section) {
                $taken = [];
                $sections = [];

                foreach ((array) data_get($section, 'sections', []) as $row) {
                    $title = trim((string) data_get($row, 'title', ''));
                    $html = RichText::clean(data_get($row, 'html'));

                    if ($title === '' || $html === null) {
                        continue;
                    }

                    $id = trim((string) data_get($row, 'id', '')) ?: (Str::slug($title, '-', 'tr') ?: 'bolum');

                    for ($base = $id, $number = 2; isset($taken[$id]); $number++) {
                        $id = "{$base}-{$number}";
                    }

                    $taken[$id] = true;
                    $sections[] = ['id' => $id, 'title' => $title, 'html' => $html];
                }

                $guide[$locale] = [
                    'title' => trim((string) data_get($section, 'title', '')),
                    'intro' => RichText::clean(data_get($section, 'intro')),
                    'sections' => $sections,
                ];
            }

            $data['guide'] = ContentFields::prune($guide);
        }

        if (array_key_exists('faq', $data)) {
            $faq = [];

            foreach ((array) $data['faq'] as $locale => $rows) {
                $faq[$locale] = ContentFields::cleanFaq($rows);
            }

            $data['faq'] = ContentFields::prune($faq);
        }

        return $data;
    }
}
