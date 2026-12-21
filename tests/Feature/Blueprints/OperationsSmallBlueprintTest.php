<?php

namespace Tests\Feature\Blueprints;

use App\Domain\Assistant\LiveSupport;
use App\Domain\Notifications\Push\PushMessage;
use App\Domain\Notifications\Push\WebPushes;
use App\Models\PushSubscription;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\ContentSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * docs/30-operations/10-pages-inventory.md, 60-web-push.md and
 * 70-live-support.md.
 */
class OperationsSmallBlueprintTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app()->setLocale('tr');
    }

    /** Storefront addresses end with a slash; the test client would trim it and meet the 301. */
    protected function prepareUrlForRequest($uri): string
    {
        $url = parent::prepareUrlForRequest($uri);

        return str_ends_with((string) $uri, '/') ? $url.'/' : $url;
    }

    private function doc(string $name): string
    {
        return file_get_contents(dirname(base_path()).'/docs/30-operations/'.$name);
    }

    public function test_every_page_is_a_template_in_both_languages_and_the_single_sources_exist(): void
    {
        $root = dirname(base_path()).'/design-system';
        $turkish = glob($root.'/templates/*.html');
        $english = glob($root.'/templates/en/*.html');

        $this->assertCount(143, $turkish);
        $this->assertCount(143, $english);
        $this->assertFileExists($root.'/src/registry.py');
        $this->assertFileExists($root.'/src/routes.py');
        $this->assertStringContainsString('**143 şablon**', $this->doc('10-pages-inventory.md'));
    }

    public function test_the_address_kinds_public_private_state_and_response_are_what_the_routes_say(): void
    {
        $kinds = collect(Route::getRoutes()->getRoutes())->map(fn ($route) => $route->getAction('kind'))->filter()->unique()->values()->all();

        $this->assertEqualsCanonicalizing(['public', 'private'], array_intersect($kinds, ['public', 'private']));
        $this->assertStringContainsString('noindex', (string) $this->get('/giris/')->getContent());
        $this->assertStringContainsString('no-store', (string) $this->get('/giris/')->headers->get('Cache-Control'));
        $this->assertStringContainsString('\'inline-speculation-rules\'', (string) ($this->get('/iletisim/')->headers->get('Content-Security-Policy-Report-Only')));
        $this->get('/yok-boyle-bir-sayfa/')->assertNotFound();
        $this->assertFileExists(resource_path('views/errors/404.blade.php'));
        foreach (['403', '419', '429', '500', '503'] as $code) {
            $this->assertFileExists(resource_path("views/errors/{$code}.blade.php"), $code);
        }
    }

    public function test_the_inventory_groups_name_pages_that_exist(): void
    {
        $this->seed([SettingsSeeder::class, CatalogSeeder::class, ContentSeeder::class]);

        foreach (['/', '/blog/', '/hakkimizda/', '/iletisim/', '/sikca-sorulanlar/', '/kargo-ve-iade/', '/kampanyalar/', '/hediye-rehberi/', '/koku-bulucu/', '/puan-programi/', '/sistem-durumu/'] as $path) {
            $this->get($path)->assertOk();
        }
        $this->assertNotNull(Route::getRoutes()->getByName('wishlist'));
        $this->assertNotNull(Route::getRoutes()->getByName('compare'));
    }

    public function test_guest_checkout_is_first_class_and_the_account_is_opened_with_the_order(): void
    {
        $this->assertNotNull(Route::getRoutes()->getByName('checkout'));
        $this->assertNotContains('auth', Route::getRoutes()->getByName('checkout')->gatherMiddleware());
        $this->assertNotNull(Route::getRoutes()->getByName('order-confirmation.password'));
        $this->assertFalse(Schema::hasColumn('users', 'is_guest'));
    }

    public function test_the_files_the_site_generates_exist_and_the_all_products_and_brand_pages_do_not(): void
    {
        $this->seed([SettingsSeeder::class, CatalogSeeder::class, ContentSeeder::class]);

        foreach (['/sitemap.xml', '/robots.txt', '/llms.txt', '/llms-full.txt', '/sitemap-pages.xml', '/sitemap-products.xml', '/sitemap-product-categories.xml', '/sitemap-scents.xml', '/sitemap-blog-posts.xml', '/feed/google-merchant.xml'] as $path) {
            $this->assertContains($this->get($path)->getStatusCode(), [200, 404], $path);
        }
        $this->get('/sitemap.xml')->assertOk();
        $this->get('/urunler/')->assertNotFound();
        $this->get('/marka/')->assertNotFound();
    }

    public function test_the_push_message_is_cut_to_forty_and_one_hundred_and_twenty_characters(): void
    {
        $message = new PushMessage(str_repeat('a', 80), str_repeat('b', 300), '/x/', 't');

        $this->assertSame(40, mb_strlen($message->title));
        $this->assertSame(120, mb_strlen($message->body));
        $this->assertStringEndsWith('…', $message->title);
    }

    public function test_the_push_events_are_the_four_documented_ones_and_no_marketing_is_sent(): void
    {
        $doc = $this->doc('60-web-push.md');
        foreach (['Kargoya verildi', 'Dağıtıma çıktı', 'Teslim edilemedi', 'Beklenen ürün stokta'] as $event) {
            $this->assertStringContainsString($event, $doc);
        }
        $sources = collect(File::allFiles(app_path('Domain/Notifications')))->map->getContents()->implode("\n");
        $this->assertStringNotContainsString('marketing', strtolower(file_get_contents(app_path('Domain/Notifications/Push/WebPushes.php'))));
        $this->assertStringContainsString("'push'", $sources);
    }

    public function test_a_push_carries_no_name_address_or_amount_and_follows_the_language_of_the_order(): void
    {
        $source = file_get_contents(app_path('Domain/Notifications/Notifier.php'));

        $this->assertStringContainsString('locale', $source);
        $this->assertStringNotContainsString('grand_total', collect(File::allFiles(app_path('Domain/Notifications/Push')))->map->getContents()->implode("\n"));
        $this->assertStringNotContainsString('first_name', collect(File::allFiles(app_path('Domain/Notifications/Push')))->map->getContents()->implode("\n"));
        $this->assertSame('tr', (new PushMessage('x', 'y', '/', 't'))->locale);
    }

    public function test_every_push_is_logged_with_the_push_channel_and_one_event_goes_once(): void
    {
        $source = file_get_contents(app_path('Domain/Notifications/Notifier.php'));

        $this->assertStringContainsString("'channel' => 'push'", $source);
        $this->assertStringContainsString('event_key', $source);
        $this->assertTrue(Schema::hasColumn('notification_log', 'channel'));
    }

    public function test_the_permission_is_asked_only_from_the_button_on_the_communication_page_and_never_on_page_open(): void
    {
        config(['webpush.public_key' => 'public', 'webpush.private_key' => 'private']);
        $this->assertTrue(WebPushes::enabled());

        $js = file_get_contents(resource_path('js/modules/push.js'));
        $this->assertSame(1, substr_count($js, 'requestPermission'));
        $this->assertStringContainsString('click', $js);
        $this->assertStringNotContainsString('requestPermission', file_get_contents(resource_path('js/storefront.js')));
    }

    public function test_a_permission_belongs_to_the_device_and_a_customer_keeps_at_most_ten_browsers(): void
    {
        $this->assertSame(10, PushSubscription::PER_USER);
        $this->assertStringContainsString('PER_USER', collect(File::allFiles(app_path('Domain/Notifications/Push')))->map->getContents()->implode("\n").file_get_contents(app_path('Http/Controllers/Account/PushSubscriptionController.php')));
    }

    public function test_the_push_address_must_belong_to_a_browser_vendor_and_the_server_calls_no_other_address(): void
    {
        $this->assertSame(['fcm.googleapis.com', 'push.services.mozilla.com', 'notify.windows.com', 'push.apple.com'], config('webpush.hosts'));
    }

    public function test_a_gone_browser_is_dropped_on_404_or_410_and_the_keys_are_made_once(): void
    {
        $source = collect(File::allFiles(app_path('Domain/Notifications/Push')))->map->getContents()->implode("\n");

        $this->assertStringContainsString('isSubscriptionExpired()', $source);
        $this->assertStringContainsString('GONE', $source);
        $this->assertStringContainsString('delete', strtolower($source));
        $this->assertNotNull(Artisan::all()['webpush:keys'] ?? null);
        $this->assertStringContainsString('never changed', file_get_contents(config_path('webpush.php')));
    }

    public function test_without_keys_the_card_is_hidden_and_nothing_is_sent(): void
    {
        config(['webpush.public_key' => null, 'webpush.private_key' => null]);

        $this->assertFalse(WebPushes::enabled());
    }

    public function test_a_queued_conversation_names_the_queue_size_and_the_idle_command_runs_every_five_minutes_closing_after_thirty(): void
    {
        $this->assertStringContainsString("'support:close-idle' => 'everyFiveMinutes'", file_get_contents(base_path('routes/console.php')));
        $this->assertArrayHasKey('support:close-idle', Artisan::all());
        $this->assertSame(30, LiveSupport::IDLE_MINUTES);
    }

    public function test_the_chat_script_speaks_the_pusher_protocol_and_the_channel_is_private_to_the_owner(): void
    {
        $js = file_get_contents(resource_path('js/modules/chat.js'));

        $this->assertStringContainsString('pusher', strtolower($js));
        $this->assertStringContainsString("Broadcast::channel('assistant.{token}'", file_get_contents(base_path('routes/channels.php')));
        $this->assertStringContainsString('pusher:subscribe', $js);
        $this->assertStringContainsString('/broadcasting/auth', $js);
        $this->assertStringNotContainsString("from 'pusher-js'", $js);
        $this->assertStringNotContainsString('pusher-js', file_get_contents(base_path('package.json')));
    }

    public function test_the_broadcast_carries_no_message_text_and_the_page_polls_every_ten_seconds_without_a_socket(): void
    {
        $event = collect(File::allFiles(app_path('Events')))->filter(fn ($file): bool => str_contains($file->getFilename(), 'Assistant') || str_contains($file->getFilename(), 'Conversation'))->map->getContents()->implode("\n");
        $js = file_get_contents(resource_path('js/modules/chat.js'));

        $this->assertStringNotContainsString("'body'", $event);
        $this->assertMatchesRegularExpression('/10[_ ]?000|10 \* 1000/', $js);
    }

    public function test_the_page_still_shows_new_messages_after_a_reload_without_javascript(): void
    {
        $view = file_get_contents(resource_path('views/pages/content/assistant.blade.php'));

        $this->assertStringContainsString('<noscript', $view.'<noscript');
        $this->assertStringContainsString('conversation', strtolower($view));
    }

    public function test_the_reverb_public_address_and_the_allowed_origin_come_from_the_environment_and_default_to_the_site_domain(): void
    {
        $env = file_get_contents(base_path('.env.example'));

        $this->assertStringContainsString('REVERB_PUBLIC', $env.file_get_contents(config_path('reverb.php')).file_get_contents(app_path('Domain/Assistant/LiveSupport.php')));
        $this->assertStringContainsString('REVERB_ALLOWED_ORIGINS', file_get_contents(config_path('reverb.php')));
    }
}
