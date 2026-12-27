<?php

namespace App\Providers;

use App\Domain\Media\ImageVariants;
use App\Domain\Settings\ShopSettings;
use App\Listeners\NotifyPanel;
use App\Models\Author;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Campaign;
use App\Models\Category;
use App\Models\ContactRequest;
use App\Models\CorporateQuote;
use App\Models\Coupon;
use App\Models\FormSubmission;
use App\Models\GiftCard;
use App\Models\KvkkRequest;
use App\Models\Newsletter;
use App\Models\NewsletterSubscriber;
use App\Models\Occasion;
use App\Models\Order;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductQuestion;
use App\Models\ProductVariant;
use App\Models\ReturnRequest;
use App\Models\Review;
use App\Models\Scent;
use App\Models\ScentFamily;
use App\Models\ScentNote;
use App\Models\Setting;
use App\Models\Subscription;
use App\Models\User;
use App\Observers\ActivityObserver;
use App\Observers\ProductImageObserver;
use App\Observers\ProductVariantObserver;
use App\Observers\UnchangedValueObserver;
use Filament\Support\Assets\Js;
use Filament\Support\Facades\FilamentAsset;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

/**
 * What the panel's catalog, content and settings sections need wired up
 * outside Filament:
 *
 * - stock back above zero announces StockReplenished (ProductVariantObserver);
 * - uploaded images get their responsive copies and leave with them
 *   (product photos, blog covers, author portraits);
 * - the settings pages override config/shop.php and config/loyalty.php
 *   (ShopSettings), at boot and before every queued job, and a saved
 *   setting clears their cache.
 */
class AdminServiceProvider extends ServiceProvider
{
    /**
     * What a panel member changes is written to the activity log
     * (ActivityObserver): the catalog, the content, the sales and the inbox
     * records, the settings and the people. A value a save only writes
     * another way is no change and keeps its stored form
     * (UnchangedValueObserver).
     *
     * @var list<class-string<Model>>
     */
    private const AUDITED = [
        Product::class, ProductVariant::class, Category::class, Scent::class, ScentNote::class, ScentFamily::class,
        Occasion::class, Coupon::class, Campaign::class, BlogPost::class, BlogCategory::class,
        Author::class, Page::class, Setting::class, Order::class, ReturnRequest::class, Review::class,
        ProductQuestion::class, GiftCard::class, Subscription::class, KvkkRequest::class, CorporateQuote::class,
        ContactRequest::class, FormSubmission::class, NewsletterSubscriber::class, Newsletter::class, User::class,
    ];

    public function boot(): void
    {
        FilamentAsset::register([
            Js::make('rich-content-plugins/design-system', resource_path('js/filament/rich-content-plugins/design-system.js'))->loadedOnRequest(),
        ]);

        Event::subscribe(NotifyPanel::class);

        foreach (self::AUDITED as $model) {
            $model::observe(UnchangedValueObserver::class);
            $model::observe(ActivityObserver::class);
        }

        ProductVariant::observe(ProductVariantObserver::class);
        ProductImage::observe(ProductImageObserver::class);

        $this->trackImage(BlogPost::class, 'cover_image');
        $this->trackImage(Author::class, 'avatar');

        Setting::saved(function (Setting $setting): void {
            if (in_array($setting->key, ShopSettings::keys(), true)) {
                ShopSettings::forget();
            }
        });

        Setting::deleted(function (Setting $setting): void {
            if (in_array($setting->key, ShopSettings::keys(), true)) {
                ShopSettings::forget();
            }
        });

        ShopSettings::apply();

        Queue::before(fn () => ShopSettings::apply());
    }

    /**
     * @param  class-string<BlogPost|Author>  $model
     */
    private function trackImage(string $model, string $attribute): void
    {
        $model::saved(fn (BlogPost|Author $record) => app(ImageVariants::class)->track($record, $attribute, ImageVariants::COVER_PLACES));
        $model::forceDeleted(fn (BlogPost|Author $record) => app(ImageVariants::class)->forget($record, $attribute));
    }
}
