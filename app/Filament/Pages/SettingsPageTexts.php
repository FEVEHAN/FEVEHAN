<?php

namespace App\Filament\Pages;

use App\Domain\Content\TextOverrides;
use App\Filament\Support\Fields;
use App\Mail\Support\MailCatalog;
use App\Models\Page;
use App\Models\TextOverride;
use App\Support\Localization\Locales;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

/**
 * Ayarlar › Sayfa Metinleri: every sentence of a storefront page, in
 * Turkish and in English, as a field. A sentence the panel changes is
 * saved as a TextOverride and replaces the template's sentence on the
 * page at once (docs/40-blueprints/pages.md › Sayfa Metinleri); a field
 * left as the template wrote it (or emptied) removes the override.
 * Placeholders (:name) and tags (<0>…</0>) of the sentence must stay.
 */
class SettingsPageTexts extends SettingsPage
{
    /** Pages whose whole wording is a form in İçerik: they are not listed here. */
    private const EDITED_IN_CONTENT = ['content.selection-guide'];

    /** The folders of resources/views/pages and what the panel calls them. */
    private const GROUPS = [
        'content' => 'İçerik ve Hizmetler',
        'legal' => 'Yasal Sayfalar',
        'shop' => 'Mağaza',
        'account' => 'Hesabım',
        'auth' => 'Giriş ve Üyelik',
        'checkout' => 'Sepet ve Ödeme',
        'public' => 'Bağlantıyla Açılan Sayfalar',
        'system' => 'Sistem Sayfaları',
        'errors' => 'Hata Sayfaları',
        'shell' => 'Ortak Bileşenler',
        'mail' => 'E-postalar',
    ];

    /** The shared parts of every page: name in the panel, by file name. */
    private const SHELL_PARTS = [
        'announcement' => 'Duyuru Çubuğu',
        'back-to-top' => 'Başa Dön',
        'contact-channels' => 'İletişim Kanalları',
        'contact-section' => 'İletişim Bölümü',
        'cookie-banner' => 'Çerez Bandı',
        'cookie-settings' => 'Çerez Tercihleri',
        'dock' => 'Alt Çubuk',
        'footer' => 'Altbilgi',
        'locale-button' => 'Dil Düğmesi',
        'locale-dialog' => 'Dil ve Bölge Penceresi',
        'mega-promo' => 'Menü Kampanya Kutusu',
        'mega' => 'Açılır Menü',
        'quick-view-dialog' => 'Hızlı Bakış Penceresi',
        'search-palette' => 'Arama Paleti',
        'side-rail' => 'Yan Menü',
        'site-menu' => 'Ana Menü',
        'stock-alert-dialog' => 'Gelince Haber Ver Penceresi',
        'support-launcher' => 'Destek Düğmesi',
        'system-block' => 'Sistem Bildirim Bloğu',
        'system-help' => 'Sistem Yardım Metni',
        'system-panel' => 'Sistem Paneli',
        'tab-bar' => 'Sekme Çubuğu',
        'top-bar' => 'Üst Çubuk',
        'update-toast' => 'Yeni Sürüm Bildirimi',
    ];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLanguage;

    protected static ?int $navigationSort = 9;

    protected static ?string $slug = 'page-texts';

    /**
     * The fields as they were filled (language => sentence hash => text): a save writes only what differs from this.
     *
     * @var array<string, array<string, string>>
     */
    public array $loaded = [];

    public static function getNavigationLabel(): string
    {
        return __('Sayfa Metinleri');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Sayfa Metinleri');
    }

    protected function settingKeys(): array
    {
        return [];
    }

    public function mount(): void
    {
        $this->form->fill(['page' => request()->query('page')]);
        $this->fillTexts((string) request()->query('page'));
    }

    protected function components(): array
    {
        return [
            Section::make(__('Sayfa'))
                ->description(__('Bir sayfa seçin; sayfadaki her cümle açık olan her dilde aşağıda listelenir. Değiştirdiğiniz cümle kaydedince sayfada hemen görünür. Aynı cümle başka sayfalarda da geçiyorsa orada da değişir.'))
                ->schema([
                    Select::make('page')
                        ->label(__('Sayfa'))
                        ->options(fn (): array => self::pageOptions())
                        ->searchable()
                        ->native(false)
                        ->live()
                        ->afterStateUpdated(fn (?string $state) => $this->fillTexts((string) $state)),
                ]),
            Section::make(__('Cümleler'))
                ->visible(fn (Get $get): bool => filled($get('page')))
                ->schema(fn (Get $get): array => self::sentenceFields((string) $get('page'))),
        ];
    }

    /**
     * The storefront pages that have sentences: the folders of the page
     * templates and the error pages, grouped, with the address when the
     * page has a route of its own name.
     *
     * @return array<string, array<string, string>>
     */
    public static function pageOptions(): array
    {
        $titles = Page::query()->get()->mapWithKeys(fn (Page $page): array => [$page->key => (string) $page->title])->all();
        $options = [];

        foreach (self::GROUPS as $folder => $group) {
            $base = match ($folder) {
                'errors' => resource_path('views/errors'),
                'mail' => resource_path('views/mail'),
                'shell' => resource_path('views/components/shell'),
                default => resource_path('views/pages/'.$folder),
            };

            if (! File::isDirectory($base)) {
                continue;
            }

            foreach (in_array($folder, ['mail', 'shell'], true) ? File::files($base) : File::allFiles($base) as $file) {
                $name = str_replace('/', '.', substr($file->getRelativePathname(), 0, -10));

                if (str_contains($name, 'partials') || str_starts_with($name, 'programs.') || in_array($folder.'.'.$name, self::EDITED_IN_CONTENT, true) || ! str_ends_with($file->getFilename(), '.blade.php')) {
                    continue;
                }

                $view = match ($folder) {
                    'errors' => 'errors.'.$name,
                    'mail' => 'mail.'.$name,
                    'shell' => 'components.shell.'.$name,
                    default => 'pages.'.$folder.'.'.$name,
                };
                if ($folder === 'shell' && ! isset(self::SHELL_PARTS[$name])) {
                    continue;
                }

                $uri = Route::getRoutes()->getByName($name)?->uri();
                $address = $uri !== null && ! str_contains($uri, '{') ? ' · /'.$uri : '';
                $options[__($group)][$view] = $folder === 'shell'
                    ? __(self::SHELL_PARTS[$name])
                    : ($folder === 'mail' ? MailCatalog::label($name) : ($titles[$name] ?? str_replace(['-', '.'], [' ', ' › '], $name))).$address;
            }

            if ($folder === 'mail') {
                $options[__($group)]['mail.layouts.email'] = __('Ortak düzen: üst ve alt bilgi');
            }

            if (isset($options[__($group)])) {
                asort($options[__($group)]);
            }
        }

        return $options;
    }

    /**
     * One pair of fields (Türkçe, İngilizce) per sentence of the page.
     *
     * @return list<mixed>
     */
    private static function sentenceFields(string $view): array
    {
        $fields = [];

        foreach (TextOverrides::sentences($view) as $source) {
            $hash = TextOverrides::hash($source);
            $fields[] = Grid::make(['default' => 1, 'lg' => 2])->schema(array_map(
                fn (string $locale): Textarea => Textarea::make($locale.'.'.$hash)
                    ->label(Fields::localeLabel($locale))
                    ->rows(2)
                    ->autosize()
                    ->hint(isset(TextOverrides::for($locale)[$source]) ? __('Panelde değiştirildi') : null)
                    ->hintColor('warning')
                    ->helperText(self::tokenHint($source, $locale)),
                Locales::all(),
            ));
        }

        if ($fields === []) {
            $fields[] = Text::make(__('Bu sayfada kayıtlı cümle yok.'));
        }

        return $fields;
    }

    /** What a field says under it: the placeholders to keep, how a counted sentence is written, the template's own line when the panel changed it. */
    private static function tokenHint(string $source, string $locale): ?string
    {
        $tokens = TextOverrides::tokens($source);
        $base = self::base($locale, $source);

        $help = array_filter([
            $tokens === [] ? null : __('Korunacak: :tokens', ['tokens' => implode(' ', $tokens)]),
            self::counted($source, $locale) ? SettingsTranslations::choiceHint() : null,
            isset(TextOverrides::for($locale)[$source]) ? __('Şablondaki cümle: :text', ['text' => $base]) : null,
        ]);

        return $help === [] ? null : implode(' · ', $help);
    }

    /** A sentence chosen by a number in a language: the Turkish key says so, or the language's (else the English) line has several forms. */
    private static function counted(string $source, string $locale): bool
    {
        return TextOverrides::isChoice($source)
            || ($locale !== Locales::DEFAULT && (str_contains(self::base($locale, $source), '|') || str_contains(self::base('en', $source), '|')));
    }

    /** The fields of a page as they are now: the override, else the template's sentence and the English one. */
    private function fillTexts(string $view): void
    {
        $state = ['page' => $view !== '' ? $view : null, ...array_fill_keys(Locales::all(), [])];
        $this->loaded = [];

        if ($view !== '') {
            foreach (TextOverrides::sentences($view) as $source) {
                $hash = TextOverrides::hash($source);

                foreach (Locales::all() as $locale) {
                    $state[$locale][$hash] = TextOverrides::for($locale)[$source] ?? self::base($locale, $source);
                    $this->loaded[$locale][$hash] = (string) $state[$locale][$hash];
                }
            }
        }

        $this->form->fill($state);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $state = $this->form->getState();
        $view = (string) ($state['page'] ?? '');
        $errors = [];
        $changes = [];

        foreach (TextOverrides::sentences($view) as $source) {
            $hash = TextOverrides::hash($source);

            foreach (Locales::all() as $locale) {
                $base = self::base($locale, $source);
                $value = trim((string) ($state[$locale][$hash] ?? ''));

                /* Only what was edited on this screen is written: a field nobody touched keeps what another person saved meanwhile. */
                if (! isset($this->loaded[$locale][$hash]) || $value === trim($this->loaded[$locale][$hash])) {
                    continue;
                }

                $problems = $value !== '' && $value !== $base
                    ? TextOverrides::problems($source, $value, $locale, $locale === Locales::DEFAULT ? null : $base, $locale !== Locales::DEFAULT && str_contains(self::base('en', $source), '|'))
                    : [];

                if ($problems !== []) {
                    $errors['data.'.$locale.'.'.$hash] = implode(' ', $problems);
                }

                $changes[] = [$locale, $hash, $source, $value === '' || $value === $base ? null : $value];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($changes): void {
            foreach ($changes as [$locale, $hash, $source, $value]) {
                if ($value === null) {
                    TextOverride::query()->where('locale', $locale)->where('source_hash', $hash)->get()->each->delete();
                } else {
                    TextOverride::query()->updateOrCreate(['locale' => $locale, 'source_hash' => $hash], ['source' => $source, 'value' => $value]);
                }
            }
        });

        TextOverrides::forget();

        Notification::make()->success()->title(__('Sayfa metinleri kaydedildi.'))->send();

        $this->fillTexts($view);
    }

    /**
     * A sentence as the template ships it in a language (lang/<code>.json,
     * the sentence itself in Turkish or where the language has no line yet),
     * without the panel's changes.
     */
    private static function base(string $locale, string $source): string
    {
        static $files = [];

        if ($locale === Locales::DEFAULT) {
            return $source;
        }

        $files[$locale] ??= is_file(lang_path($locale.'.json')) ? (array) json_decode((string) file_get_contents(lang_path($locale.'.json')), true) : [];

        return (string) ($files[$locale][$source] ?? $source);
    }
}
