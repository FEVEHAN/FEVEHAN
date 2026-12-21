<?php

namespace App\Providers;

use App\View\Composers\ErrorLocaleComposer;
use App\View\Composers\NotFoundComposer;
use App\View\Composers\StorefrontComposer;
use App\View\Storefront;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Throwable;

/**
 * The storefront shell's view wiring: the shared shell data (one instance
 * per request), its composers, the component API's short names of shell
 * parts, and the module addresses on the core script tag.
 */
class ViewServiceProvider extends ServiceProvider
{
    /**
     * Shell parts the component API names without the shell. prefix
     * (<x-site-menu />, <x-search-palette />, …); the files live in
     * resources/views/components/shell/.
     */
    public const ALIASES = ['site-menu', 'locale-button', 'locale-dialog', 'search-palette', 'support-launcher', 'quick-view-dialog'];

    /** The core script's on-demand modules (vite.config.js › storefrontModules). */
    public const MODULES = ['address', 'chat', 'content', 'facets', 'fields', 'gallery', 'passkey', 'push', 'quickview', 'search', 'slider'];

    /** The core script's Vite entry. */
    public const CORE = 'resources/js/storefront.js';

    /** The Context key of a reported error's support record (“7f3a-2c91”). */
    public const SUPPORT_RECORD = 'support_record';

    public function register(): void
    {
        $this->app->scoped(Storefront::class);
    }

    public function boot(): void
    {
        View::composer([
            'components.layouts.*',
            'components.shell.*',
            'pages.system.*',
        ], StorefrontComposer::class);

        /* Laravel renders a status page as errors::404; a test or a controller may name it errors.404. */
        View::composer(['errors::*', 'errors.*'], ErrorLocaleComposer::class);
        View::composer(['errors::404', 'errors.404'], NotFoundComposer::class);

        foreach (self::ALIASES as $alias) {
            Blade::component('components.shell.'.$alias, $alias);
        }

        /*
         * Vite gives built files hashed names and loads entries as modules
         * (no currentScript), so the core script's tag says where each
         * module lives: data-module-urls='{"fields":"/build/assets/fields-….js"}'.
         */
        Vite::useScriptTagAttributes(fn (string $src): array => $src === self::CORE
            ? ['data-module-urls' => e(json_encode(self::moduleUrls(), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR))]
            : []);

        /*
         * The 500 page's support record (pages_system.py › server_error):
         * a short id given to every reported error, written into its log
         * entry (Context travels with the log) and shown on the page, so
         * the customer can quote it and the team finds the error at once.
         */
        $this->callAfterResolving(ExceptionHandler::class, function (ExceptionHandler $handler): void {
            if ($handler instanceof Handler) {
                $handler->reportable(function (Throwable $exception): void {
                    Context::addIf(self::SUPPORT_RECORD, implode('-', str_split(bin2hex(random_bytes(4)), 4)));
                });
            }
        });
    }

    /** @return array<string, string> */
    public static function moduleUrls(): array
    {
        $urls = [];

        foreach (self::MODULES as $module) {
            $urls[$module] = Vite::asset('resources/js/modules/'.$module.'.js');
        }

        return $urls;
    }
}
