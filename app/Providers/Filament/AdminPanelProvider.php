<?php

namespace App\Providers\Filament;

use App\Domain\Settings\ShopSettings;
use App\Filament\Auth\EditProfile;
use App\Filament\Pages\Dashboard;
use App\Filament\Support\LocalAvatarProvider;
use App\Filament\Support\PageHelp;
use App\Http\Middleware\SetAdminLocale;
use App\Support\Localization\Locales;
use App\Support\PaidThemes;
use Filament\Actions\Action;
use Filament\Actions\DeleteBulkAction;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\MultiFactor\Email\EmailAuthentication;
use Filament\CompactTheme\CompactThemePlugin;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\MenuItem;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\SharpTheme\SharpThemePlugin;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Symfony\Component\HttpFoundation\Response;

/**
 * The admin panel (docs/20-architecture/10-stack.md › Panel teması). Colours
 * come from the design tokens (design-system/dist/design-tokens.tokens.json):
 * primary Orman (forest), gray Taş (stone), as OKLCH; forest 900 and 950
 * are not tokens and continue the scale. The status colours are the roles
 * --color-success, --color-danger, --color-warning and --color-info (shade 600)
 * with their -subtle background (shade 50); the shades between and after
 * continue the scale in OKLCH. The font is the design system's
 * system stack (theme.css), so no web font is loaded.
 */
class AdminPanelProvider extends PanelProvider
{
    /** @var array<int, string> */
    public const SUCCESS = [
        50 => 'oklch(0.964 0.013 152.604)',
        100 => 'oklch(0.920 0.021 152.405)',
        200 => 'oklch(0.831 0.036 152.008)',
        300 => 'oklch(0.742 0.050 151.612)',
        400 => 'oklch(0.653 0.065 151.215)',
        500 => 'oklch(0.564 0.080 150.818)',
        600 => 'oklch(0.475 0.095 150.421)',
        700 => 'oklch(0.401 0.090 150.421)',
        800 => 'oklch(0.326 0.078 150.421)',
        900 => 'oklch(0.268 0.067 150.421)',
        950 => 'oklch(0.203 0.055 150.421)',
    ];

    /** @var array<int, string> */
    public const DANGER = [
        50 => 'oklch(0.965 0.014 22.763)',
        100 => 'oklch(0.923 0.029 23.226)',
        200 => 'oklch(0.838 0.060 24.152)',
        300 => 'oklch(0.754 0.090 25.079)',
        400 => 'oklch(0.670 0.120 26.005)',
        500 => 'oklch(0.585 0.151 26.932)',
        600 => 'oklch(0.501 0.181 27.858)',
        700 => 'oklch(0.423 0.172 27.858)',
        800 => 'oklch(0.344 0.150 27.858)',
        900 => 'oklch(0.282 0.127 27.858)',
        950 => 'oklch(0.214 0.104 27.858)',
    ];

    /** @var array<int, string> */
    public const WARNING = [
        50 => 'oklch(0.971 0.028 88.748)',
        100 => 'oklch(0.929 0.035 87.344)',
        200 => 'oklch(0.845 0.050 84.535)',
        300 => 'oklch(0.760 0.064 81.725)',
        400 => 'oklch(0.676 0.079 78.916)',
        500 => 'oklch(0.592 0.093 76.107)',
        600 => 'oklch(0.508 0.108 73.298)',
        700 => 'oklch(0.429 0.103 73.298)',
        800 => 'oklch(0.349 0.089 73.298)',
        900 => 'oklch(0.286 0.076 73.298)',
        950 => 'oklch(0.217 0.062 73.298)',
    ];

    /** @var array<int, string> */
    public const INFO = [
        50 => 'oklch(0.964 0.010 247.933)',
        100 => 'oklch(0.918 0.017 247.942)',
        200 => 'oklch(0.825 0.031 247.961)',
        300 => 'oklch(0.733 0.046 247.980)',
        400 => 'oklch(0.640 0.060 247.999)',
        500 => 'oklch(0.548 0.074 248.018)',
        600 => 'oklch(0.455 0.088 248.037)',
        700 => 'oklch(0.384 0.083 248.037)',
        800 => 'oklch(0.313 0.072 248.037)',
        900 => 'oklch(0.256 0.061 248.037)',
        950 => 'oklch(0.194 0.051 248.037)',
    ];

    /** @var array<int, string> */
    public const FOREST = [
        50 => 'oklch(0.976 0.009 161.355)',
        100 => 'oklch(0.944 0.015 164.721)',
        200 => 'oklch(0.886 0.030 164.215)',
        300 => 'oklch(0.790 0.045 164.289)',
        400 => 'oklch(0.511 0.058 165.070)',
        500 => 'oklch(0.478 0.060 163.914)',
        600 => 'oklch(0.323 0.040 164.000)',
        700 => 'oklch(0.273 0.038 163.569)',
        800 => 'oklch(0.222 0.033 164.499)',
        900 => 'oklch(0.182 0.028 164.499)',
        950 => 'oklch(0.138 0.023 164.499)',
    ];

    /** @var array<int, string> */
    public const STONE = [
        50 => 'oklch(0.967 0.003 84.559)',
        100 => 'oklch(0.941 0.005 78.297)',
        200 => 'oklch(0.902 0.008 80.720)',
        300 => 'oklch(0.831 0.011 81.793)',
        400 => 'oklch(0.701 0.013 79.767)',
        500 => 'oklch(0.564 0.014 79.746)',
        600 => 'oklch(0.462 0.011 78.220)',
        700 => 'oklch(0.380 0.009 80.684)',
        800 => 'oklch(0.298 0.006 78.235)',
        900 => 'oklch(0.224 0.005 67.572)',
        950 => 'oklch(0.183 0.003 67.664)',
    ];

    public function boot(): void
    {
        // A tab in the address is its name alone (?sekme=sayfa-yazilari), not Filament’s “name::data::tab”.
        Tab::configureUsing(fn (Tab $tab) => $tab->key(fn (Tab $component): string => Str::slug(Str::transliterate((string) $component->getLabel(), strict: true)), isInheritable: false));

        // A form in a window keeps what was typed when a click lands outside it.
        Action::configureUsing(fn (Action $action): Action => $action->closeModalByClickingAway(false));

        // A bulk delete says its count and lists the records; it never asks for a name to be typed.
        DeleteBulkAction::configureUsing(fn (DeleteBulkAction $action): DeleteBulkAction => $action
            ->modalHeading(fn (Collection $records): string => trans_choice(':count kaydı sil', $records->count()))
            ->modalDescription(fn (Collection $records, $livewire): string => __('Seçilen kayıtlar silinir: :names', ['names' => $records->take(10)->map(fn ($record): string => (string) ($livewire->getTable()->getRecordTitle($record) ?: $record->getKey()))->implode(', ')]).($records->count() > 10 ? ' '.__('… ve :count kayıt daha.', ['count' => $records->count() - 10]) : ''))
            ->modalSubmitActionLabel(fn (Collection $records): string => trans_choice(':count kaydı sil', $records->count())));

        Table::configureUsing(fn (Table $table): Table => $table
            ->defaultPaginationPageOption(25)
            ->paginationPageOptions([10, 25, 50, 100])
            ->extremePaginationLinks()
            ->persistInSession()
            ->searchOnBlur()
            ->selectCurrentPageOnly()
            ->maxSelectableRecords(100)
            ->emptyStateHeading(fn (Table $table): string => __('Henüz :label yok', ['label' => in_sentence($table->getPluralModelLabel())]))
            ->reorderableColumns());
    }

    public function panel(Panel $panel): Panel
    {
        ShopSettings::apply();
        PaidThemes::unpack();

        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->brandName(fn (): string => (string) config('shop.brand'))
            ->favicon(asset('favicon.ico'))
            ->viteTheme('resources/css/filament/admin/theme.css')
            // The paid themes arrive encrypted (PaidThemes): the panel runs without them if they cannot be unpacked.
            ->plugins(array_map(
                fn (string $plugin) => $plugin::make(),
                array_values(array_filter([SharpThemePlugin::class, CompactThemePlugin::class], class_exists(...))),
            ))
            ->login()
            ->passwordReset()
            ->profile(EditProfile::class, isSimple: false)
            ->emailChangeVerification()
            ->multiFactorAuthentication([
                AppAuthentication::make()->recoverable()->brandName((string) config('shop.brand')),
                EmailAuthentication::make(),
            ])
            ->databaseNotifications()
            ->databaseNotificationsPolling('30s')
            ->databaseTransactions()
            ->spa()
            ->topbar(false)
            ->defaultAvatarProvider(LocalAvatarProvider::class)
            ->unsavedChangesAlerts()
            ->maxContentWidth(Width::Full)
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->globalSearchDebounce('400ms')
            ->globalSearchFieldKeyBindingSuffix()
            ->userMenuItems([
                ...array_map(
                    fn (string $code): MenuItem => MenuItem::make('language-'.$code)
                        ->label(fn (): string => Locales::name($code))
                        ->icon(Heroicon::OutlinedLanguage)
                        ->visible(fn (): bool => Locales::hasPanel($code) && app()->getLocale() !== $code)
                        ->postAction(fn (): string => route('admin-locale', ['locale' => $code])),
                    (array) config('shop.panel_languages'),
                ),
                MenuItem::make()
                    ->label(fn (): string => __('Mağazayı Aç'))
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->url(fn (): string => url('/'), shouldOpenInNewTab: true),
            ])
            ->authenticatedRoutes(fn (): mixed => Route::post('keep-alive', fn (): Response => response()->noContent())->name('keep-alive'))
            /* What the section is for, in plain words, under every page heading. */
            ->renderHook(PanelsRenderHook::PAGE_HEADER_HEADING_AFTER, fn (array $scopes): HtmlString => PageHelp::render($scopes))
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => Blade::render('<x-admin.session-timeout />'))
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_BEFORE, fn (): string => Blade::render('<x-admin.environment />'))
            ->registerErrorNotification(
                title: fn (): string => __('Sayfa bulunamadı'),
                body: fn (): string => __('Aradığınız kayıt silinmiş ya da adresi değişmiş olabilir.'),
                statusCode: 404,
            )
            ->registerErrorNotification(
                title: fn (): string => __('Oturumun süresi doldu'),
                body: fn (): string => __('Sayfayı yenileyip işlemi yeniden deneyin. Yazdıklarınız kaybolmadıysa kaydedin.'),
                statusCode: 419,
            )
            ->registerErrorNotification(
                title: fn (): string => __('Bir sorun oluştu'),
                body: fn (): string => __('İşlem tamamlanamadı. Birkaç dakika sonra yeniden deneyin; sürerse sistem yöneticisine haber verin.'),
                statusCode: 500,
            )
            ->colors([
                'primary' => self::FOREST,
                'gray' => self::STONE,
                'danger' => self::DANGER,
                'info' => self::INFO,
                'success' => self::SUCCESS,
                'warning' => self::WARNING,
            ])
            ->font('system-ui', provider: LocalFontProvider::class)
            ->sidebarCollapsibleOnDesktop()
            ->navigationGroups(array_map(
                fn (string $group): NavigationGroup => NavigationGroup::make(fn (): string => __($group)),
                ['Satış', 'Katalog', 'Müşteriler', 'Destek', 'Pazarlama', 'İçerik', 'Raporlar', 'Ayarlar'],
            ))
            ->navigationItems([
                NavigationItem::make(__('Kuyruk (Horizon)'))
                    ->group(__('Ayarlar'))
                    ->icon(Heroicon::OutlinedQueueList)
                    ->sort(20)
                    ->url(fn (): string => url(config('horizon.path')), shouldOpenInNewTab: true)
                    ->visible(fn (): bool => config('queue.default') === 'redis' && Gate::allows('viewHorizon')),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverClusters(in: app_path('Filament/Clusters'), for: 'App\Filament\Clusters')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                SetAdminLocale::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->persistentMiddleware([
                SetAdminLocale::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
