<?php

namespace App\Providers;

use App\Domain\Cart\CartService;
use App\Domain\Content\TextOverrides;
use App\Domain\Notifications\Push\PushGateway;
use App\Domain\Notifications\Push\WebPushGateway;
use App\Domain\Notifications\Sms\LogSmsSender;
use App\Domain\Notifications\Sms\NetgsmSender;
use App\Domain\Notifications\Sms\SmsSender;
use App\Domain\Seo\SeoCache;
use App\Filament\Support\FieldLabels;
use App\Support\Localization\LocalizedUrlGenerator;
use App\Support\Localization\OverridingLoader;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\TimePicker;
use Filament\Infolists\Components\Entry;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Translation\Loader;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->extend('translation.loader', fn (Loader $loader): OverridingLoader => new OverridingLoader($loader));

        $this->app->singleton('url', function ($app): LocalizedUrlGenerator {
            $routes = $app['router']->getRoutes();
            $app->instance('routes', $routes);

            return new LocalizedUrlGenerator(
                $routes,
                $app->rebinding('request', function ($app, $request): void {
                    $app['url']->setRequest($request);
                }),
                $app['config']['app.asset_url'],
            );
        });

        /* The SMS provider: automations.sms.driver ("log" or "netgsm"). */
        $this->app->bind(PushGateway::class, WebPushGateway::class);
        $this->app->bind(SmsSender::class, fn ($app): SmsSender => match (config('automations.sms.driver')) {
            'netgsm' => $app->make(NetgsmSender::class),
            default => $app->make(LogSmsSender::class),
        });

        /* One cart per request: the layout, the drawer and the page read the same one. */
        $this->app->scoped(CartService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(JobProcessing::class, fn () => TextOverrides::refresh());

        /* A rich editor's state nests deeper than Livewire's default of 10 (a list inside a category guide section):
           the form could not be saved. */
        config(['livewire.payload.max_nesting_depth' => 40]);

        /* The storefront asks for the CSP-safe script (SecurityHeaders; its address ends "-csp"): serve that file. */
        if (str_ends_with((string) request()->query('id'), '-csp')) {
            config(['livewire.csp_safe' => true]);
        }

        Model::shouldBeStrict(! $this->app->isProduction());
        Model::automaticallyEagerLoadRelationships();

        /* Istanbul time, the Turkish way (design system: Saat Dilimi Kuralları): 31.12.2026, 19:23 (24-hour clock). */
        $dates = fn ($component) => $component
            ->defaultDateDisplayFormat('d.m.Y')
            ->defaultDateTimeDisplayFormat('d.m.Y, H:i')
            ->defaultTimeDisplayFormat('H:i');
        Table::configureUsing($dates);
        Schema::configureUsing($dates);
        DateTimePicker::configureUsing(fn (DateTimePicker $picker) => $picker->displayFormat('d.m.Y H:i'));
        DatePicker::configureUsing(fn (DatePicker $picker) => $picker->displayFormat('d.m.Y'));
        TimePicker::configureUsing(fn (TimePicker $picker) => $picker->displayFormat('H:i'));

        /* Panel validation messages name the field as its label (Filament lower-cases it: “e-posta zaten kullanılıyor.”). */
        Field::configureUsing(function (Field $field): void {
            if (($label = FieldLabels::for($field->getName())) !== null) {
                $field->label($label);
            }

            $field->validationAttribute(fn (): string => (string) $field->getLabel());
        });

        /* An entry without a label of its own gets a Turkish one, never the field name read as English. */
        Entry::configureUsing(function (Entry $entry): void {
            if (($label = FieldLabels::for($entry->getName())) !== null) {
                $entry->label($label);
            }
        });

        /*
         * The kind of a storefront address (decision 0058): public pages are
         * indexed and cacheable, private ones (personal pages, flow steps)
         * are "noindex, nofollow" and "private, no-store".
         */
        Route::macro('kind', function (string $kind): Route {
            /** @var Route $this */
            $this->action['kind'] = $kind;

            return $this;
        });

        /* Sitemaps, llms.txt and feeds are rebuilt when a record changes. */
        SeoCache::listen();

        $this->configureRateLimiting();
    }

    /**
     * Rate limits (docs/20-architecture/50-security.md › Oturum ve istekler).
     */
    private function configureRateLimiting(): void
    {
        $key = fn (Request $request): string => $request->user()?->getAuthIdentifier() ?: $request->ip();

        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(20)->by($request->ip()),
        ]);
        RateLimiter::for('code', fn (Request $request) => Limit::perMinute(5)->by($key($request)));
        RateLimiter::for('resend', fn (Request $request) => Limit::perMinute(1)->by($key($request)));
        RateLimiter::for('password-reset', fn (Request $request) => Limit::perHour(5)->by($request->ip()));
        RateLimiter::for('contact', fn (Request $request) => Limit::perHour(5)->by($request->ip()));
        RateLimiter::for('newsletter', fn (Request $request) => Limit::perHour(10)->by($request->ip()));
        RateLimiter::for('discount', fn (Request $request) => Limit::perMinute(10)->by($key($request)));
        RateLimiter::for('locate', fn (Request $request) => Limit::perMinute(10)->by($key($request)));
        /* Order tracking: a number or a contact tried again and again is stopped from every address, not only from one. */
        RateLimiter::for('tracking', function (Request $request): array {
            $typed = fn (string $field): string => is_scalar($value = $request->input($field)) ? mb_strtolower(trim((string) $value)) : '';

            return [
                Limit::perMinute(20)->by('ip|'.$request->ip()),
                Limit::perHour(30)->by('number|'.$typed('order_number')),
                Limit::perHour(30)->by('contact|'.$typed('contact')),
            ];
        });
        RateLimiter::for('forms', fn (Request $request) => Limit::perMinute(20)->by($key($request)));
    }
}
