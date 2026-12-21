<?php

namespace App\Filament\Pages;

use App\Domain\Content\TextOverrides;
use App\Models\TextOverride;
use App\Support\Localization\Locales;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ayarlar › Çeviriler: the strings of the site in one language, Turkish
 * beside the translation, with how much of the language is done. A
 * language's own file is lang/<kod>.json (Turkish sentence => translation);
 * what the panel writes here is saved as a TextOverride, the same layer as
 * Ayarlar › Sayfa Metinleri, so it shows on the page at once and survives
 * a deploy. A string without a translation shows in Turkish.
 */
class SettingsTranslations extends SettingsPage
{
    /** Strings shown at a time. */
    private const PER_PAGE = 25;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static ?int $navigationSort = 12;

    protected static ?string $slug = 'translations';

    public static function getNavigationLabel(): string
    {
        return __('Çeviriler');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Çeviriler');
    }

    protected function settingKeys(): array
    {
        return [];
    }

    public function mount(): void
    {
        $others = array_values(array_diff(Locales::known(), [Locales::DEFAULT]));
        $this->form->fill(['language' => $others[0] ?? null, 'missing' => true, 'search' => '', 'page' => 1]);
        $this->fillStrings();
    }

    protected function components(): array
    {
        return [
            Section::make(__('Dil'))
                ->description(__('Türkçe kaynak dildir; cümlenin Türkçesi yanında çevirisi yazılır. Çevirisi olmayan cümle sayfada Türkçe görünür. Açık olmayan dilin çevirileri de burada hazırlanabilir.'))
                ->columns(['default' => 1, 'md' => 4])
                ->schema([
                    Select::make('language')
                        ->label(__('Dil'))
                        ->options(fn (): array => collect(Locales::known())
                            ->reject(fn (string $code): bool => $code === Locales::DEFAULT)
                            ->mapWithKeys(fn (string $code): array => [$code => Locales::name($code).' · '.self::progressText($code)])
                            ->all())
                        ->native(false)
                        ->live()
                        ->afterStateUpdated(fn () => $this->resetPage()),
                    TextInput::make('search')->label(__('Ara'))->live(debounce: 500)->afterStateUpdated(fn () => $this->resetPage()),
                    Toggle::make('missing')->label(__('Yalnız çevrilmemişler'))->inline(false)->live()->afterStateUpdated(fn () => $this->resetPage()),
                    Select::make('page')
                        ->label(__('Sayfa'))
                        ->options(fn (Get $get): array => self::pageOptions((string) $get('language'), (bool) $get('missing'), (string) $get('search')))
                        ->native(false)
                        ->live()
                        ->afterStateUpdated(fn () => $this->fillStrings()),
                ]),
            Section::make(__('Cümleler'))
                ->visible(fn (Get $get): bool => filled($get('language')))
                ->schema(fn (Get $get): array => self::fields((string) $get('language'), (bool) $get('missing'), (string) $get('search'), (int) ($get('page') ?: 1))),
        ];
    }

    private function resetPage(): void
    {
        data_set($this->data, 'page', 1);
        $this->fillStrings();
    }

    /** The language's translation of every Turkish sentence of lang/en.json (the full list of sentences). */
    private static function sources(): array
    {
        static $sources;

        return $sources ??= array_keys((array) json_decode((string) file_get_contents(lang_path('en.json')), true));
    }

    /** @return array<string, string> */
    private static function file(string $locale): array
    {
        $path = lang_path($locale.'.json');

        return is_file($path) ? (array) json_decode((string) file_get_contents($path), true) : [];
    }

    /** The current translation of a sentence: the override, else the language file; null when there is none. */
    private static function current(string $locale, string $source, array $file, array $overrides): ?string
    {
        $value = $overrides[$source] ?? $file[$source] ?? null;

        /* A line the language file has, even one that reads like the Turkish ("250 ml", "@fevehan"), is translated. */
        return filled($value) ? (string) $value : null;
    }

    /** @return array{done: int, total: int} */
    private static function progress(string $locale): array
    {
        $file = self::file($locale);
        $overrides = TextOverrides::for($locale);
        $done = 0;

        foreach (self::sources() as $source) {
            $done += self::current($locale, $source, $file, $overrides) !== null ? 1 : 0;
        }

        return ['done' => $done, 'total' => count(self::sources())];
    }

    private static function progressText(string $locale): string
    {
        $progress = self::progress($locale);

        return __('%:percent çevrildi', ['percent' => $progress['total'] > 0 ? intdiv($progress['done'] * 100, $progress['total']) : 0]);
    }

    /** @return list<string> the sentences the list shows, before paging */
    private static function matching(string $locale, bool $onlyMissing, string $search): array
    {
        $file = self::file($locale);
        $overrides = TextOverrides::for($locale);
        $needle = mb_strtolower(trim($search));

        return array_values(array_filter(self::sources(), function (string $source) use ($locale, $onlyMissing, $needle, $file, $overrides): bool {
            $value = self::current($locale, $source, $file, $overrides);

            if ($onlyMissing && $value !== null) {
                return false;
            }

            return $needle === '' || str_contains(mb_strtolower($source.' '.$value), $needle);
        }));
    }

    /** @return array<int, string> */
    private static function pageOptions(string $locale, bool $onlyMissing, string $search): array
    {
        if ($locale === '') {
            return [];
        }

        $count = count(self::matching($locale, $onlyMissing, $search));
        $pages = max(1, (int) ceil($count / self::PER_PAGE));

        return collect(range(1, $pages))->mapWithKeys(fn (int $page): array => [$page => __(':from–:to / :total', ['from' => ($page - 1) * self::PER_PAGE + 1, 'to' => min($count, $page * self::PER_PAGE), 'total' => $count])])->all();
    }

    /** @return list<mixed> */
    private static function fields(string $locale, bool $onlyMissing, string $search, int $page): array
    {
        $sources = array_slice(self::matching($locale, $onlyMissing, $search), ($page - 1) * self::PER_PAGE, self::PER_PAGE);

        if ($sources === []) {
            return [Text::make(__('Bu süzgeçte cümle yok.'))];
        }

        return array_map(function (string $source): Textarea {
            $tokens = TextOverrides::tokens($source);

            return Textarea::make('t.'.TextOverrides::hash($source))
                ->label($source)
                ->rows(2)
                ->autosize()
                ->helperText($tokens === [] ? null : __('Korunacak: :tokens', ['tokens' => implode(' ', $tokens)]));
        }, $sources);
    }

    private function fillStrings(): void
    {
        $locale = (string) data_get($this->data, 'language', '');
        $state = [...(array) $this->data, 't' => []];

        if ($locale !== '') {
            $file = self::file($locale);
            $overrides = TextOverrides::for($locale);

            foreach (self::matching($locale, (bool) ($state['missing'] ?? false), (string) ($state['search'] ?? '')) as $i => $source) {
                if (intdiv($i, self::PER_PAGE) + 1 === (int) ($state['page'] ?? 1)) {
                    $state['t'][TextOverrides::hash($source)] = self::current($locale, $source, $file, $overrides);
                }
            }
        }

        $this->form->fill($state);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $state = $this->form->getState();
        $locale = (string) ($state['language'] ?? '');

        abort_unless(in_array($locale, Locales::known(), true) && $locale !== Locales::DEFAULT, 422);

        $file = self::file($locale);
        $errors = [];
        $changes = [];

        foreach (self::sources() as $source) {
            $hash = TextOverrides::hash($source);

            if (! array_key_exists($hash, (array) ($state['t'] ?? []))) {
                continue;
            }

            $value = trim((string) $state['t'][$hash]);
            $missing = array_diff(TextOverrides::tokens($source), TextOverrides::tokens($value));

            if ($value !== '' && $missing !== []) {
                $errors['data.t.'.$hash] = __('Cümlede şunlar kalmalı: :tokens', ['tokens' => implode(' ', $missing)]);
            }

            $base = $file[$source] ?? null;
            $changes[] = [$hash, $source, $value === '' || $value === $base ? null : $value];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($changes, $locale): void {
            foreach ($changes as [$hash, $source, $value]) {
                $row = TextOverride::query()->where('locale', $locale)->where('source_hash', $hash)->first();

                if ($value === null) {
                    $row?->delete();
                } elseif ($row === null) {
                    TextOverride::query()->create(['locale' => $locale, 'source_hash' => $hash, 'source' => $source, 'value' => $value]);
                } elseif ($row->value !== $value) {
                    $row->update(['value' => $value]);
                }
            }
        });

        TextOverrides::forget();

        Notification::make()->success()->title(__('Çeviriler kaydedildi'))->send();

        $this->fillStrings();
    }
}
