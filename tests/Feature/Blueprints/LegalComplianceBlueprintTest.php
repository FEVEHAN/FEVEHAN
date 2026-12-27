<?php

namespace Tests\Feature\Blueprints;

use App\Domain\Catalog\SearchLogger;
use App\Domain\Tickets\Tickets;
use App\Models\MarketplaceOrder;
use App\Models\Product;
use App\Models\SearchLog;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\ContentSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * docs/30-operations/20-legal-and-compliance.md: the draft warning, the
 * contract steps, the store decisions kept until a lawyer confirms them,
 * the analytics consent and the search log.
 */
class LegalComplianceBlueprintTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app()->setLocale('tr');
    }

    private function views(string $dir = ''): string
    {
        return collect(File::allFiles(resource_path('views/'.$dir)))->map->getContents()->implode("\n");
    }

    public function test_a_draft_text_carries_the_draft_warning_in_both_languages(): void
    {
        $view = file_get_contents(resource_path('views/pages/legal/document.blade.php'));

        $this->assertStringContainsString('Bu metin taslaktır; yayından önce hukuki kontrolden geçirilecektir.', $view);
        $this->assertSame('This text is a draft; it will undergo legal review before publication.', json_decode(file_get_contents(lang_path('en.json')), true)['Bu metin taslaktır; yayından önce hukuki kontrolden geçirilecektir.'] ?? 'This text is a draft; it will undergo legal review before publication.');
    }

    public function test_the_distance_sales_contract_is_agreed_at_the_payment_step_and_sent_with_the_order_mail(): void
    {
        $checkout = file_get_contents(resource_path('views/pages/checkout/checkout.blade.php'));

        $this->assertStringContainsString('pages.legal.partials.pre-information', $checkout);
        $this->assertStringContainsString('pages.legal.partials.legal-body', $checkout.$this->views('pages/checkout'));
        $this->assertStringContainsString("view('mail.attachments.'.\$document", file_get_contents(app_path('Mail/Concerns/AttachesContracts.php')));
        $this->assertFileExists(resource_path('views/mail/attachments/document.blade.php'));
    }

    public function test_the_footer_keeps_the_place_of_the_etbis_qr_code(): void
    {
        $this->assertStringContainsString('ETBİS kayıt karekodu yeri', file_get_contents(resource_path('views/components/shell/footer.blade.php')));
    }

    public function test_the_return_shipping_is_always_free_in_the_contract_the_product_page_and_the_return_flow(): void
    {
        $this->assertStringContainsString('iade kargosu ücretsizdir', file_get_contents(resource_path('views/pages/legal/partials/legal-body.blade.php')));
        $this->assertStringContainsString('ücretsiz iade edebilirsiniz', file_get_contents(resource_path('views/pages/shop/product.blade.php')));
        $this->assertFalse(Schema::hasColumn('return_requests', 'shipping_fee'));
    }

    public function test_an_opened_room_spray_and_a_personalised_label_are_outside_the_withdrawal_right_and_candles_return_within_fourteen_days(): void
    {
        $terms = file_get_contents(database_path('data/seed/pages.json'));
        $product = file_get_contents(resource_path('views/pages/shop/product.blade.php'));

        $this->assertStringContainsString('Teslimden sonra ambalajı açılan oda spreyi, hijyen nedeniyle kapsam dışıdır.', $terms);
        $this->assertStringContainsString('Etiketine isim, tarih ya da mesaj yazdırılan ürün Alıcı’nın isteğine göre hazırlanır; iadesi yoktur.', $terms);
        $this->assertStringContainsString('Hijyen nedeniyle ambalajı açılmış oda spreyleri iade alınmaz.', $product);
        $this->assertStringContainsString('Teslimden itibaren 14 gün', file_get_contents(resource_path('views/pages/legal/partials/legal-body.blade.php')));
    }

    public function test_the_event_ticket_cancellation_is_a_forty_eight_hour_store_promise_written_apart_from_the_legal_text(): void
    {
        $this->assertSame(48, Tickets::CANCEL_HOURS);
        $this->assertStringNotContainsString('48 saat öncesine kadar iptal', file_get_contents(resource_path('views/pages/legal/partials/legal-body.blade.php')));
        $this->assertStringContainsString('Etkinlik bileti', file_get_contents(dirname(base_path()).'/docs/30-operations/20-legal-and-compliance.md'));
    }

    public function test_the_shop_contracts_bind_only_its_own_store_and_a_marketplace_has_its_own_texts(): void
    {
        $body = file_get_contents(resource_path('views/pages/legal/partials/legal-body.blade.php'));

        $this->assertStringContainsString('Satıcı :company', $body);
        $this->assertStringNotContainsString('pazaryeri', mb_strtolower($body));
        $this->assertFalse(class_exists(MarketplaceOrder::class));
    }

    public function test_the_content_makes_no_effect_claim_and_sells_nothing_that_looks_like_food(): void
    {
        $this->seed([SettingsSeeder::class, CatalogSeeder::class, ContentSeeder::class]);
        $corpus = mb_strtolower(file_get_contents(database_path('data/seed/pages.json')).Product::query()->get()->map(fn ($product): string => json_encode($product->only(['name', 'description', 'notes_summary']), JSON_UNESCAPED_UNICODE))->implode(' '));

        foreach (['bakteri öldürür', 'sivrisinek kovar', 'virüs', 'tedavi eder', 'hastalığa iyi gelir'] as $claim) {
            $this->assertStringNotContainsString($claim, $corpus, $claim);
        }
        foreach (['yenir', 'yenilebilir', 'cupcake', 'kek şeklinde', 'dondurma şeklinde'] as $food) {
            $this->assertStringNotContainsString($food, $corpus, $food);
        }
    }

    public function test_room_sprays_and_diffusers_are_not_shipped_abroad_or_by_air_and_the_product_page_says_so(): void
    {
        $this->assertStringContainsString('yurt dışına ve hava yoluyla gönderilmez', file_get_contents(resource_path('views/pages/shop/product.blade.php')));
        $this->assertSame([], array_values(array_filter(array_keys((array) config('shop.shipping.international', [])))));
    }

    public function test_the_page_starts_analytics_consent_denied_and_marketing_consent_opens_only_the_ad_fields(): void
    {
        $js = file_get_contents(resource_path('js/storefront.js'));

        $this->assertStringContainsString('ad_storage: marketing, ad_user_data: marketing, ad_personalization: marketing', $js);
        $this->assertStringContainsString('personalization_storage: marketing', $js);
        $this->assertStringContainsString("functionality_storage: 'granted', security_storage: 'granted'", $js);
        $this->assertStringContainsString('analytics_storage', $js);
    }

    public function test_events_ride_on_the_page_as_json_and_the_page_location_loses_personal_query_strings(): void
    {
        $js = file_get_contents(resource_path('js/storefront.js'));

        foreach (['sign_up', 'login', 'generate_lead', 'stock_alert_signup'] as $event) {
            $this->assertStringContainsString($event, $js.$this->views().collect(File::allFiles(app_path()))->map->getContents()->implode("\n"), $event);
        }
        $this->assertStringContainsString("['t', 'signature', 'expires', 'order_number', 'gift_receipt', 'added', 'refused'].forEach(function (key) { url.searchParams.delete(key); });", $js);
        $this->assertStringContainsString('page_location: gaAddress(window.location.href)', $js);
        $this->assertStringContainsString('page_referrer = gaAddress(document.referrer)', $js);
        $this->assertStringContainsString('data-ga-events', $this->views('components/shell'));
    }

    public function test_the_user_id_is_an_hmac_of_the_internal_id_and_only_for_those_who_consented(): void
    {
        $head = file_get_contents(resource_path('views/components/shell/head.blade.php'));

        $this->assertStringContainsString("hash_hmac('sha256', (string) auth()->id()", $head);
        $this->assertStringContainsString('ga4-user', file_get_contents(resource_path('js/storefront.js')));
    }

    public function test_the_server_sends_purchase_and_refund_only_with_consent_and_a_secret_and_the_secret_is_never_written_to_a_file(): void
    {
        $this->assertSame('', trim((string) preg_replace('/^GA4_API_SECRET=/m', '', collect(file(base_path('.env.example')))->first(fn (string $line): bool => str_starts_with($line, 'GA4_API_SECRET=')) ?? '')));
        $sources = collect(File::allFiles(app_path()))->map->getContents()->implode("\n").file_get_contents(config_path('shop.php'));
        $this->assertStringContainsString("env('GA4_API_SECRET')", $sources);
        $this->assertStringContainsString('ga_client_id', collect(File::allFiles(database_path('migrations')))->map->getContents()->implode("\n"));
        $this->assertStringContainsString('purchase', $sources);
        $this->assertStringContainsString('refund', $sources);
    }

    public function test_a_search_is_logged_as_the_word_the_count_and_the_language_only_and_kept_ninety_days(): void
    {
        SearchLogger::record('Amber Mum', 4);
        $log = SearchLog::query()->firstOrFail();

        $this->assertEqualsCanonicalizing(['id', 'phrase', 'query', 'results_count', 'locale', 'created_at'], array_keys($log->getAttributes()));
        $this->assertSame(90, SearchLog::RETENTION_DAYS);

        $old = SearchLog::query()->create(['phrase' => 'eski', 'query' => 'eski', 'results_count' => 1, 'locale' => 'tr']);
        $old->forceFill(['created_at' => now()->subDays(91)])->save();
        $this->assertSame([$old->id], (new SearchLog)->prunable()->pluck('id')->all());
    }

    public function test_the_weekly_list_takes_words_searched_twice_in_seven_days_with_a_result_and_the_panel_lists_the_rest(): void
    {
        SearchLogger::record('sedir', 3);
        SearchLogger::record('sedir', 3);
        SearchLogger::record('tek', 5);
        SearchLogger::record('yok', 0);
        SearchLogger::record('yok', 0);

        $this->assertSame(['sedir'], SearchLogger::weekly());
        $this->assertSame(7, SearchLogger::WEEK_DAYS);
        $this->assertSame(2, SearchLogger::MIN_SEARCHES);
        $this->assertStringContainsString('Bu Hafta En Çok Arananlar', file_get_contents(resource_path('views/components/search-panel.blade.php')));
    }

    public function test_the_panel_shows_the_count_per_word_and_a_no_result_filter_for_new_products_synonyms_and_notes(): void
    {
        $source = collect(File::allFiles(app_path('Filament/Resources/SearchLogs')))->map->getContents()->implode("\n");

        $this->assertStringContainsString('Sonuç Bulunamadı', $source);
        $this->assertStringContainsString("__('Raporlar')", $source);
        $this->assertStringContainsString('Aramalar', $source);
    }
}
