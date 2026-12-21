<?php

namespace App\Domain\Seo;

use App\Models\Author;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Campaign;
use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductQuestion;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Models\Scent;
use App\Models\ScentFamily;
use App\Models\ScentNote;
use App\Models\Setting;
use App\Models\TextOverride;
use Closure;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use WeakMap;

/**
 * The cache of the generated files (sitemaps, llms.txt, Markdown mirrors,
 * product feeds). Everything is kept under one version: saving or deleting
 * a record that a public page shows (MODELS) starts a new version, so the
 * next request builds the files again from the database. An entry carries
 * the version it was built under and is rebuilt in place when the version
 * moved on (no orphan rows in the database cache). Values are strings and
 * arrays only (config('cache.serializable_classes') is off).
 *
 * The listeners are registered once per event dispatcher with
 * SeoCache::listen() (AppServiceProvider::boot()).
 */
final class SeoCache
{
    /** How long a built file is kept without a change, in seconds. */
    public const TTL = 3600;

    /** Pages, products and everything else they show. */
    public const MODELS = [
        Product::class, ProductVariant::class, ProductImage::class, ProductQuestion::class, Review::class,
        Category::class, Scent::class, ScentFamily::class, ScentNote::class,
        BlogPost::class, BlogCategory::class, Author::class,
        Campaign::class, Page::class, Setting::class, TextOverride::class,
    ];

    private const VERSION_KEY = 'seo:version';

    /** @var WeakMap<Dispatcher, true>|null */
    private static ?WeakMap $listening = null;

    /**
     * The cached value, or the callback's value stored for $seconds (as
     * Cache::remember, under the current version; a closure is asked only
     * when the value is built).
     *
     * @template TValue of string|array|null
     *
     * @param  int|Closure(): int  $seconds
     * @param  Closure(): TValue  $callback
     * @return TValue
     */
    public static function remember(string $key, int|Closure $seconds, Closure $callback): mixed
    {
        $entry = Cache::get('seo:'.$key);

        if (is_array($entry) && ($entry['version'] ?? null) === self::version() && array_key_exists('value', $entry)) {
            return $entry['value'];
        }

        $value = $callback();
        self::put($key, $value, $seconds instanceof Closure ? $seconds() : $seconds);

        return $value;
    }

    /**
     * The value built under the current version, or null.
     *
     * @return string|array<array-key, mixed>|null
     */
    public static function get(string $key): string|array|null
    {
        $entry = Cache::get('seo:'.$key);

        return is_array($entry) && ($entry['version'] ?? null) === self::version() ? ($entry['value'] ?? null) : null;
    }

    /** @param  string|array<array-key, mixed>|null  $value */
    public static function put(string $key, string|array|null $value, int $seconds = self::TTL): void
    {
        Cache::put('seo:'.$key, ['version' => self::version(), 'value' => $value], $seconds);
    }

    /** Every generated file is built again on its next request. */
    public static function flush(): void
    {
        Cache::forever(self::VERSION_KEY, Str::random(20));
    }

    public static function version(): string
    {
        return (string) Cache::rememberForever(self::VERSION_KEY, fn (): string => Str::random(20));
    }

    /**
     * Flushes after a record of MODELS is saved or deleted (after the
     * transaction commits, so a rebuild never reads the old rows).
     */
    public static function listen(?Dispatcher $events = null): void
    {
        $events ??= app('events');
        self::$listening ??= new WeakMap;

        if (isset(self::$listening[$events])) {
            return;
        }

        self::$listening[$events] = true;

        $names = [];

        foreach (self::MODELS as $model) {
            $names[] = "eloquent.saved: {$model}";
            $names[] = "eloquent.deleted: {$model}";
        }

        $events->listen($names, function (): void {
            DB::afterCommit(fn () => self::flush());
        });
    }
}
