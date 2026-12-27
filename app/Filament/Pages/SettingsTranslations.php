<?php

namespace App\Filament\Pages;

use App\Domain\Content\SiteSentences;
use App\Domain\Content\TextOverrides;
use App\Domain\Settings\ShopSettings;
use App\Filament\Support\Fields;
use App\Models\TextOverride;
use App\Support\Localization\Locales;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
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
 *
 * A line the panel changed is marked and shows the built-in line under
 * it; "Yerleşik Çeviriye Dön" (or an emptied field) removes the change.
 * Only the fields that were edited are written, so two people working on
 * the same list do not undo each other. Records whose Turkish sentence is
 * no longer in the site, or that say what the built-in line now says, are
 * listed at the end and removed with one button.
 */
class SettingsTranslations extends SettingsPage
{
    /** Strings shown at a time. */
    private const PER_PAGE = 25;

    /** The list's filters: every sentence, the untranslated ones, the ones the panel changed. */
    private const SHOW_ALL = 'all';

    private const SHOW_MISSING = 'missing';

    private const SHOW_CHANGED = 'changed';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static ?int $navigationSort = 12;

    protected static ?string $slug = 'translations';

    /**
     * The fields as they were filled (sentence hash => text): a save writes only what differs from this.
     *
     * @var array<string, string>
     */
    public array $loaded = [];

    /** @var array<string, array<string, array{value: ?string, base: ?string, changed: bool}>> a language's lines, read once per request */
    private array $lines = [];

    /** @var array<string, string>|null sentence hash => sentence */
    private ?array $index = null;

    /** @var list<array{id: int, locale: string, source: string, value: string}>|null */
    private ?array $unused = null;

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
        $language = $others[0] ?? null;
        $progress = $language !== null ? $this->progress($language) : ['done' => 0, 'total' => 0];

        $this->form->fill([
            'language' => $language,
            'show' => $progress['done'] < $progress['total'] ? self::SHOW_MISSING : self::SHOW_ALL,
            'search' => '',
            'page' => 1,
        ]);
        $this->fillStrings();
    }

    protected function components(): array
    {
        return [
            Section::make(__('Dil'))
                ->description(__('Türkçe kaynak dildir; cümlenin Türkçesi yanında çevirisi yazılır. Çevirisi olmayan cümle sayfada Türkçe görünür. Açık olmayan dilin çevirileri de burada hazırlanabilir.')
                    .' '.__('Panelde değiştirdiğiniz cümle işaretlenir ve altında yerleşik çevirisi görünür; alanı boşaltıp kaydederseniz yerleşik çeviriye döner. Bir sayfanın cümlelerini Türkçesiyle birlikte Ayarlar › Sayfa Metinleri’nde de düzenleyebilirsiniz.')
                    .' '.__('Panelin kendi dili Türkçe ve İngilizcedir; öteki dillerde yalnız müşterinin gördüğü cümleler listelenir.'))
                ->columns(['default' => 1, 'md' => 4])
                ->schema([
                    Select::make('language')
                        ->label(__('Dil'))
                        ->options(fn (): array => collect(Locales::known())
                            ->reject(fn (string $code): bool => $code === Locales::DEFAULT)
                            ->mapWithKeys(fn (string $code): array => [$code => Fields::localeLabel($code).' · '.$this->progressText($code)])
                            ->all())
                        ->native(false)
                        ->live()
                        ->afterStateUpdated(fn () => $this->resetPage()),
                    TextInput::make('search')->label(__('Ara'))->live(debounce: 500)->afterStateUpdated(fn () => $this->resetPage()),
                    Select::make('show')
                        ->label(__('Göster'))
                        ->key(fn (Get $get): string => self::countedKey('show', $this->showOptions((string) $get('language'))))
                        ->options(fn (Get $get): array => $this->showOptions((string) $get('language')))
                        ->selectablePlaceholder(false)
                        ->native(false)
                        ->live()
                        ->afterStateUpdated(fn () => $this->resetPage()),
                    Select::make('page')
                        ->label(__('Sayfa'))
                        ->key(fn (Get $get): string => self::countedKey('page', $this->pageOptions((string) $get('language'), (string) $get('show'), (string) $get('search'))))
                        ->options(fn (Get $get): array => $this->pageOptions((string) $get('language'), (string) $get('show'), (string) $get('search')))
                        ->selectablePlaceholder(false)
                        ->native(false)
                        ->live()
                        ->afterStateUpdated(fn () => $this->fillStrings()),
                ]),
            Section::make(__('Cümleler'))
                ->visible(fn (Get $get): bool => filled($get('language')))
                ->schema(fn (Get $get): array => $this->fields((string) $get('language'), (string) $get('show'), (string) $get('search'), (int) ($get('page') ?: 1))),
            Section::make(__('Kullanılmayan Kayıtlar'))
                ->description(__('Türkçe cümlesi sitede artık geçmeyen ya da yerleşik çeviriyle aynı kalan panel kayıtları. Sitede hiçbir şeyi değiştirmezler; silmek listeyi temiz tutar.'))
                ->visible(fn (): bool => $this->unused() !== [])
                ->collapsed()
                ->schema(fn (): array => [
                    ...array_map(
                        fn (array $row): Text => Text::make(__(':language · :source → :value', ['language' => Fields::localeLabel($row['locale']), 'source' => $row['source'], 'value' => $row['value']])),
                        array_slice($this->unused(), 0, 50),
                    ),
                    Actions::make([
                        Action::make('prune')
                            ->label(__('Kullanılmayan Kayıtları Sil (:count)', ['count' => count($this->unused())]))
                            ->color('danger')
                            ->requiresConfirmation()
                            ->action(fn () => $this->prune()),
                    ]),
                ]),
        ];
    }

    /**
     * The key of a select whose labels carry counts. A drawn select keeps
     * the label it was drawn with, so its key follows its labels: when a
     * count changes (another language, a search, a save) it is drawn anew.
     *
     * @param  array<array-key, string>  $options
     */
    private static function countedKey(string $name, array $options): string
    {
        return $name.'.'.substr(md5(implode('|', $options)), 0, 12);
    }

    private function resetPage(): void
    {
        data_set($this->data, 'page', 1);
        $this->fillStrings();
    }

    /**
     * Every Turkish sentence that has a translation line: the keys of
     * lang/en.json (the full list of sentences), then the texts the team
     * types in Ayarlar that the pages pass through the translation helper.
     *
     * @return list<string>
     */
    private static function sources(): array
    {
        static $sources = [];

        $typed = self::typed();

        return $sources[implode("\n", $typed)] ??= array_values(array_unique([...array_map('strval', array_keys(self::file('en'))), ...$typed]));
    }

    /**
     * The sentences listed for a language. A language the panel itself is
     * written in (config/shop.php › panel_languages) has every sentence. Any
     * other language is read by customers only: it lists the customer's
     * sentences (SiteSentences), the texts typed in Ayarlar and the lines
     * the panel changed, so it is complete without the panel's own sentences.
     *
     * @return list<string>
     */
    private static function scope(string $locale): array
    {
        static $scopes = [];

        $sources = self::sources();

        if (in_array($locale, (array) config('shop.panel_languages'), true)) {
            return $sources;
        }

        $changed = array_map(strval(...), array_keys(TextOverrides::for($locale)));
        $wanted = array_flip([...SiteSentences::all(), ...self::typed(), ...$changed]);

        return $scopes[$locale.':'.count($sources).':'.implode("\n", $changed)] ??= array_values(array_filter($sources, fn (string $source): bool => isset($wanted[$source])));
    }

    /**
     * Texts typed in the panel as one Turkish text and translated on the
     * page: the popular searches (Ayarlar › Mağaza), the tiers' names and
     * benefits (Ayarlar › Puan Programı), the currencies' labels and names
     * (Ayarlar › Marka ve Bölge) and the carriers' names (Ayarlar › Kargo
     * ve Ödeme). A new one has no line in the language file, so it is
     * offered here.
     *
     * @return list<string>
     */
    private static function typed(): array
    {
        $texts = [...(array) config('shop.popular_searches'), ...array_values((array) config('shop.carriers'))];

        foreach ((array) config('loyalty.tiers') as $tier) {
            $texts = [...$texts, $tier['name'] ?? null, ...(array) ($tier['benefits'] ?? [])];
        }

        foreach (ShopSettings::allCurrencies() as $currency) {
            $texts = [...$texts, $currency['label'] ?? null, $currency['name'] ?? null];
        }

        return array_values(array_filter($texts, fn (mixed $text): bool => is_string($text) && preg_match('/\p{L}/u', $text) === 1));
    }

    /** @return array<string, string> sentence hash => sentence */
    private function index(): array
    {
        return $this->index ??= array_combine(array_map(TextOverrides::hash(...), self::sources()), self::sources());
    }

    /** @return array<string, string> */
    private static function file(string $locale): array
    {
        static $files = [];

        if (! isset($files[$locale])) {
            $path = lang_path($locale.'.json');
            $files[$locale] = is_file($path) ? (array) json_decode((string) file_get_contents($path), true) : [];
        }

        return $files[$locale];
    }

    /**
     * Every sentence in a language: the text in use (the panel's, else the
     * language file's; null when there is none), the built-in line, and
     * whether the panel changed it. A line the language file has, even one
     * that reads like the Turkish ("250 ml", "@fevehan"), is translated.
     *
     * @return array<string, array{value: ?string, base: ?string, changed: bool}>
     */
    private function lines(string $locale): array
    {
        if (isset($this->lines[$locale])) {
            return $this->lines[$locale];
        }

        $file = self::file($locale);
        $overrides = TextOverrides::for($locale);
        $lines = [];

        foreach (self::scope($locale) as $source) {
            $base = filled($file[$source] ?? null) ? (string) $file[$source] : null;
            $override = filled($overrides[$source] ?? null) ? (string) $overrides[$source] : null;
            $lines[$source] = ['value' => $override ?? $base, 'base' => $base, 'changed' => $override !== null && $override !== $base];
        }

        return $this->lines[$locale] = $lines;
    }

    /** @return array{done: int, total: int} */
    private function progress(string $locale): array
    {
        $lines = $this->lines($locale);

        return ['done' => count(array_filter($lines, fn (array $line): bool => $line['value'] !== null)), 'total' => count($lines)];
    }

    private function progressText(string $locale): string
    {
        $progress = $this->progress($locale);

        return __('%:percent çevrildi', ['percent' => $progress['total'] > 0 ? intdiv($progress['done'] * 100, $progress['total']) : 0]);
    }

    /** @return array<string, string> */
    private function showOptions(string $locale): array
    {
        $lines = $locale === '' ? [] : $this->lines($locale);
        $missing = count(array_filter($lines, fn (array $line): bool => $line['value'] === null));
        $changed = count(array_filter($lines, fn (array $line): bool => $line['changed']));

        return [
            self::SHOW_ALL => __('Tüm cümleler (:count)', ['count' => count($lines)]),
            self::SHOW_MISSING => __('Çevrilmemişler (:count)', ['count' => $missing]),
            self::SHOW_CHANGED => __('Panelde değiştirilenler (:count)', ['count' => $changed]),
        ];
    }

    /** @return list<string> the sentences the list shows, before paging */
    private function matching(string $locale, string $show, string $search): array
    {
        $needle = mb_strtolower(trim($search));
        $found = [];

        foreach ($this->lines($locale) as $source => $line) {
            if (($show === self::SHOW_MISSING && $line['value'] !== null) || ($show === self::SHOW_CHANGED && ! $line['changed'])) {
                continue;
            }

            if ($needle === '' || str_contains(mb_strtolower($source.' '.$line['value'].' '.$line['base']), $needle)) {
                $found[] = (string) $source;
            }
        }

        return $found;
    }

    /** @return array<int, string> */
    private function pageOptions(string $locale, string $show, string $search): array
    {
        if ($locale === '') {
            return [];
        }

        $count = count($this->matching($locale, $show, $search));
        $pages = max(1, (int) ceil($count / self::PER_PAGE));

        return collect(range(1, $pages))->mapWithKeys(fn (int $page): array => [$page => __(':from–:to / :total', ['from' => min($count, ($page - 1) * self::PER_PAGE + 1), 'to' => min($count, $page * self::PER_PAGE), 'total' => $count])])->all();
    }

    /** @return list<mixed> */
    private function fields(string $locale, string $show, string $search, int $page): array
    {
        /* The fields are the ones that were filled: a sentence saved a moment ago stays on the screen although it left the filter. */
        $index = $this->index();
        $sources = array_values(array_filter(array_map(fn (string $hash): ?string => $index[$hash] ?? null, array_keys($this->loaded))));
        $lines = $this->lines($locale);

        if ($sources === []) {
            return [Text::make($show === self::SHOW_MISSING ? __('Bu dilde çevrilmemiş cümle kalmadı.') : __('Bu süzgeçte cümle yok.'))];
        }

        $turkish = TextOverrides::for(Locales::DEFAULT);
        $english = self::file('en');

        return array_map(function (string $source) use ($lines, $turkish, $english, $locale): Textarea {
            $line = $lines[$source] ?? ['value' => null, 'base' => null, 'changed' => false];
            $hash = TextOverrides::hash($source);
            $tokens = TextOverrides::tokens($source);
            $counted = TextOverrides::isChoice($source) || str_contains((string) $line['base'], '|') || str_contains((string) ($english[$source] ?? ''), '|');

            $help = array_filter([
                $tokens === [] ? null : __('Korunacak: :tokens', ['tokens' => implode(' ', $tokens)]),
                $counted ? self::choiceHint() : null,
                isset($turkish[$source]) ? __('Sitede Türkçesi: :text', ['text' => $turkish[$source]]) : null,
                $line['changed'] ? ($line['base'] !== null ? __('Yerleşik çeviri: :text', ['text' => $line['base']]) : __('Yerleşik çevirisi yok.')) : null,
            ]);

            return Textarea::make('t.'.$hash)
                ->label($source)
                ->rows(2)
                ->autosize()
                ->hint($line['changed'] ? __('Panelde değiştirildi') : null)
                ->hintColor('warning')
                ->hintAction(
                    Action::make('restore')
                        ->label(__('Yerleşik Çeviriye Dön'))
                        ->visible($line['changed'])
                        ->action(function (Textarea $component) use ($locale, $source): void {
                            $component->state($this->restore($locale, $source));
                        }),
                )
                ->helperText($help === [] ? null : implode(' · ', $help));
        }, $sources);
    }

    /** What the panel tells about a sentence that changes with a number. */
    public static function choiceHint(): string
    {
        return __('Sayıya göre değişen cümle: süslü ayraçlı koşul o sayı, köşeli ayraçlı koşul o aralık içindir. Ayraçları ve dik çizgiyi silmeyin; yalnız yanlarındaki metni değiştirin.');
    }

    private function fillStrings(): void
    {
        $locale = (string) data_get($this->data, 'language', '');
        $state = [...(array) $this->data, 't' => []];
        $this->loaded = [];

        if ($locale !== '') {
            $lines = $this->lines($locale);
            $matching = $this->matching($locale, (string) ($state['show'] ?? self::SHOW_ALL), (string) ($state['search'] ?? ''));
            $state['page'] = max(1, min((int) ($state['page'] ?? 1), (int) ceil(count($matching) / self::PER_PAGE)));

            foreach (array_slice($matching, ($state['page'] - 1) * self::PER_PAGE, self::PER_PAGE) as $source) {
                $hash = TextOverrides::hash($source);
                $state['t'][$hash] = $lines[$source]['value'];
                $this->loaded[$hash] = (string) $lines[$source]['value'];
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
        $english = self::file('en');
        $typed = (array) ($state['t'] ?? []);
        $errors = [];
        $changes = [];

        $index = $this->index();

        foreach ($this->loaded as $hash => $loaded) {
            $source = $index[$hash] ?? null;

            /* Only what was edited on this screen is written: a field nobody touched keeps what another person saved meanwhile. */
            if ($source === null || ! array_key_exists($hash, $typed) || trim((string) $typed[$hash]) === trim((string) $loaded)) {
                continue;
            }

            $value = trim((string) $typed[$hash]);

            $base = filled($file[$source] ?? null) ? (string) $file[$source] : null;

            if ($value !== '' && $value !== $base) {
                $problems = TextOverrides::problems($source, $value, $locale, $base, str_contains((string) ($english[$source] ?? ''), '|'));

                if ($problems !== []) {
                    $errors['data.t.'.$hash] = implode(' ', $problems);
                }
            }

            $changes[] = [$hash, $source, $value === '' || $value === $base ? null : $value];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($changes, $locale): void {
            foreach ($changes as [$hash, $source, $value]) {
                if ($value === null) {
                    TextOverride::query()->where('locale', $locale)->where('source_hash', $hash)->get()->each->delete();
                } else {
                    TextOverride::query()->updateOrCreate(['locale' => $locale, 'source_hash' => $hash], ['source' => $source, 'value' => $value]);
                }
            }
        });

        $this->forgetLines();

        Notification::make()->success()->title(__('Çeviriler kaydedildi.'))->send();

        $lines = $this->lines($locale);

        foreach ($changes as [$hash, $source]) {
            data_set($this->data, 't.'.$hash, $lines[$source]['value']);
            $this->loaded[$hash] = (string) $lines[$source]['value'];
        }
    }

    /** Removes the panel's change of one sentence; returns the built-in line the field shows again. */
    public function restore(string $locale, string $source): ?string
    {
        abort_unless(static::canAccess(), 403);
        abort_unless(in_array($locale, Locales::known(), true) && $locale !== Locales::DEFAULT, 422);

        $hash = TextOverrides::hash($source);

        TextOverride::query()->where('locale', $locale)->where('source_hash', $hash)->get()->each->delete();
        $this->forgetLines();

        $base = self::file($locale)[$source] ?? null;
        $this->loaded[$hash] = (string) $base;

        Notification::make()->success()->title(__('Yerleşik çeviriye dönüldü.'))->send();

        return filled($base) ? (string) $base : null;
    }

    /**
     * The panel's records that change nothing: the Turkish sentence is not
     * in the site any more (a text was reworded in a new version), or the
     * record says what the language file now says.
     *
     * @return list<array{id: int, locale: string, source: string, value: string}>
     */
    private function unused(): array
    {
        if ($this->unused !== null) {
            return $this->unused;
        }

        $known = array_flip(self::sources());
        $unused = [];

        foreach (TextOverride::query()->toBase()->select(['id', 'locale', 'source', 'value'])->orderBy('locale')->orderBy('id')->cursor() as $row) {
            $base = $row->locale === Locales::DEFAULT ? $row->source : (self::file($row->locale)[$row->source] ?? null);

            if (! isset($known[$row->source]) || $row->value === $base) {
                $unused[] = ['id' => (int) $row->id, 'locale' => (string) $row->locale, 'source' => (string) $row->source, 'value' => (string) $row->value];
            }
        }

        return $this->unused = $unused;
    }

    public function prune(): void
    {
        abort_unless(static::canAccess(), 403);

        $ids = array_column($this->unused(), 'id');

        TextOverride::query()->whereIn('id', $ids)->get()->each->delete();
        $this->forgetLines();

        Notification::make()->success()->title(trans_choice(':count kayıt silindi.', count($ids)))->send();
    }

    /** After a write: the next reader of the lines sees the stored state. */
    private function forgetLines(): void
    {
        TextOverrides::forget();
        $this->lines = [];
        $this->unused = null;
    }
}
