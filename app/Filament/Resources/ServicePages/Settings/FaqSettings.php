<?php

namespace App\Filament\Resources\ServicePages\Settings;

use App\Domain\Content\Faq;
use App\Filament\Pages\SettingsPage;
use App\Filament\Support\ContentFields;
use App\Filament\Support\Fields;
use App\Filament\Support\RichText;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Illuminate\Support\HtmlString;

/**
 * İçerik › Sıkça Sorulan Sorular: the questions (setting "faq",
 * App\Domain\Content\Faq). Until saved, the pages show the built-in
 * questions, so the form starts from them in both languages.
 */
final class FaqSettings
{
    private const ICONS = ['truck', 'return', 'leaf', 'card', 'award', 'device', 'help', 'flame', 'shield', 'wallet', 'refresh'];

    public static function component(): Section
    {
        return Section::make(__('Sıkça Sorulan Sorular'))
            ->description(__('Soruların sayfası, yardım merkezi ve alışveriş asistanı bunları kullanır. İlk grup yardım merkezinde “En Çok Sorulanlar” olarak görünür. Hazır sorulardaki rakamlar (iade günü, kargo ücreti gibi) kaydettiğiniz anda metne yazılır; sonradan ayar değişirse metni de güncelleyin. Tüm grupları silip kaydederseniz hazır sorulara dönülür.'))
            ->columnSpanFull()
            ->schema([
                Repeater::make(Faq::SETTING)
                    ->hiddenLabel()
                    ->schema([
                        TextInput::make('key')->label(__('Anahtar'))->required()->maxLength(30)->regex('/^[a-z0-9-]+$/')->distinct(),
                        Select::make('icon')->label(__('Simge'))->options(array_combine(self::ICONS, self::ICONS))->required()->native(false),
                        Fields::translatableText('title', __('Grup Adı'), 80, required: true),
                        Repeater::make('items')
                            ->label(__('Sorular'))
                            ->schema([
                                Fields::translatableText('question', __('Soru'), 200, required: true),
                                Fields::localeTabs('answer', fn (string $locale): array => [
                                    ContentFields::body("answer.{$locale}")->required($locale === 'tr'),
                                ]),
                            ])
                            ->itemLabel(fn (array $state): ?string => data_get($state, 'question.tr'))
                            ->reorderable()
                            ->collapsible()
                            ->collapsed()
                            ->minItems(1)
                            ->addActionLabel(__('Soru Ekle'))
                            ->columnSpanFull(),
                    ])
                    ->columns(['default' => 1, 'md' => 2])
                    ->itemLabel(fn (array $state): ?string => data_get($state, 'title.tr'))
                    ->reorderable()
                    ->collapsible()
                    ->collapsed()
                    ->defaultItems(0)
                    ->addActionLabel(__('Grup Ekle')),
            ]);
    }

    /** @return list<array<string, mixed>> */
    public static function form(mixed $value): array
    {
        return is_array($value) && $value !== [] ? array_map(self::groupForm(...), array_values(array_filter($value, 'is_array'))) : self::builtInFaq();
    }

    /** @return list<array<string, mixed>> */
    public static function setting(mixed $state): array
    {
        return array_values(array_filter(array_map(fn (array $group): array => [
            'key' => (string) $group['key'],
            'icon' => (string) $group['icon'],
            'title' => SettingsPage::text($group['title'] ?? null),
            'items' => array_values(array_map(fn (array $item): array => [
                'question' => SettingsPage::text($item['question'] ?? null),
                'answer' => SettingsPage::text(RichText::cleanTranslations((array) ($item['answer'] ?? []))),
            ], (array) ($group['items'] ?? []))),
        ], array_values((array) $state)), fn (array $group): bool => $group['items'] !== []));
    }

    /**
     * @param  array<string, mixed>  $group
     * @return array<string, mixed>
     */
    private static function groupForm(array $group): array
    {
        return [
            'key' => $group['key'] ?? 'group',
            'icon' => $group['icon'] ?? 'help',
            'title' => SettingsPage::textForm($group['title'] ?? null),
            'items' => array_map(fn (array $item): array => [
                'question' => SettingsPage::textForm($item['question'] ?? null),
                'answer' => SettingsPage::textForm($item['answer'] ?? null),
            ], array_values(array_filter((array) ($group['items'] ?? []), 'is_array'))),
        ];
    }

    /**
     * The built-in questions with both languages, group by group.
     *
     * @return list<array<string, mixed>>
     */
    private static function builtInFaq(): array
    {
        $faq = app(Faq::class);
        $built = [];

        $current = app()->getLocale();

        try {
            foreach (['tr', 'en'] as $locale) {
                app()->setLocale($locale);
                $built[$locale] = $faq->defaults();
            }
        } finally {
            app()->setLocale($current);
        }

        return array_map(fn (array $group, int $index): array => [
            'key' => $group[0],
            'icon' => $group[1],
            'title' => ['tr' => $group[2], 'en' => $built['en'][$index][2] ?? null],
            'items' => array_map(fn (array $item, int $position): array => [
                'question' => ['tr' => $item[0], 'en' => $built['en'][$index][3][$position][0] ?? null],
                'answer' => [
                    'tr' => (string) ($item[1] instanceof HtmlString ? $item[1]->toHtml() : $item[1]),
                    'en' => (string) (($english = $built['en'][$index][3][$position][1] ?? null) instanceof HtmlString ? $english->toHtml() : $english),
                ],
            ], $group[3], array_keys($group[3])),
        ], $built['tr'], array_keys($built['tr']));
    }
}
