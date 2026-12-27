<?php

namespace App\Filament\Resources\Categories\Schemas;

use App\Domain\Content\EditorText;
use App\Filament\Support\ContentFields;
use App\Filament\Support\Fields;
use App\Filament\Support\Options;
use App\Filament\Support\RichText;
use App\Models\Category;
use Closure;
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
                            ContentFields::sections("guide.{$locale}.text", __('Rehber Metni')),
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
                    Toggle::make('is_active')->label(__('Mağazada görünür.'))->default(true),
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
     * The stored guide and questions as the editors show them: one text per
     * language, its sections under second-level headings.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function fill(array $data): array
    {
        foreach ((array) ($data['guide'] ?? []) as $locale => $guide) {
            $data['guide'][$locale] = [
                'title' => data_get($guide, 'title'),
                'text' => EditorText::join(data_get($guide, 'intro'), data_get($guide, 'sections')),
            ];
        }

        foreach ((array) ($data['faq'] ?? []) as $locale => $rows) {
            $data['faq'][$locale] = ContentFields::faqText($rows);
        }

        return $data;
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
                $text = EditorText::split(data_get($section, 'text'));
                $taken = [];
                $sections = [];

                foreach ($text['sections'] as $row) {
                    $id = preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $row['id']) === 1 ? $row['id'] : (Str::slug($row['title'], '-', 'tr') ?: 'bolum');

                    for ($base = $id, $number = 2; isset($taken[$id]); $number++) {
                        $id = "{$base}-{$number}";
                    }

                    $taken[$id] = true;
                    $sections[] = ['id' => $id, 'title' => $row['title'], 'html' => RichText::clean($row['html']) ?? ''];
                }

                $guide[$locale] = [
                    'title' => trim((string) data_get($section, 'title', '')),
                    'intro' => RichText::clean($text['intro']),
                    'sections' => $sections,
                ];
            }

            $data['guide'] = ContentFields::prune($guide);
        }

        if (array_key_exists('faq', $data)) {
            $faq = [];

            foreach ((array) $data['faq'] as $locale => $text) {
                $faq[$locale] = ContentFields::cleanFaq($text, "faq.{$locale}");
            }

            $data['faq'] = ContentFields::prune($faq);
        }

        return $data;
    }
}
