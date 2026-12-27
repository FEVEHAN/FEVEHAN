<?php

namespace Tests\Feature\Shell;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ScentFamily;
use App\Models\Setting;
use App\Models\User;
use App\Providers\ViewServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * The error, maintenance, launch and offline pages
 * (design-system/src/pages_system.py; templates 404, 500, maintenance,
 * coming-soon, offline): their words, their actions and their robots.
 */
class SystemPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->register(ViewServiceProvider::class);
        $this->withoutVite();
        app()->setLocale('tr');
    }

    /** Storefront addresses end with a slash; the test client would trim it and meet the 301. */
    protected function prepareUrlForRequest($uri): string
    {
        $url = parent::prepareUrlForRequest($uri);

        return str_ends_with((string) $uri, '/') ? $url.'/' : $url;
    }

    public function test_a_missing_address_answers_404_in_the_store_layout(): void
    {
        $response = $this->get('/tutsu/beyaz-ada-cayi-20li/');

        $response->assertNotFound()
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('<title>Sayfa Bulunamadı · '.config('shop.brand').'</title>', false)
            ->assertSee('Bu Sayfa Buhar Olup Uçmuş')
            ->assertSee('Başka Bir Şey mi Arıyorsunuz?')
            ->assertSee('value="beyaz ada cayi 20li"', false)
            ->assertSee('Kokunuzu Birlikte Bulalım')
            ->assertSee('class="app-shell"', false)
            ->assertSee('id="site-menu"', false)
            ->assertDontSee('rel="canonical"', false)
            ->assertDontSee('application/ld+json', false);
    }

    public function test_the_404_follows_the_scent_of_the_missing_address(): void
    {
        config(['scout.driver' => 'database']);
        $this->catalogue();

        $this->get('/tutsu/beyaz-ada-cayi/')
            ->assertNotFound()
            ->assertSeeInOrder([
                '<h2 class="title-md" id="nf-match">Bunu mu Arıyordunuz?</h2>',
                '<p class="spotlight__eyebrow">Adresteki Kelimelere En Yakın Ürün</p>',
                'Beyaz Ada Çayı Tütsüsü',
                'value="beyaz ada cayi"',
                '<h2 class="title-sm" id="nf-similar">Benzer Kokular</h2>',
                'Amber Tütsüsü',
                'Sedir Tütsüsü',
                '<h2 class="title-md" id="nf-families">Kokunun İzini Sürün</h2>',
                '<span class="family-tile__name">Odunsu</span>',
                '<h2 class="title-md" id="nf-finder">Kokunuzu Birlikte Bulalım</h2>',
            ], false)
            ->assertDontSee('id="nf-best"', false);
    }

    public function test_the_404_best_sellers_leave_out_what_is_already_shown(): void
    {
        config(['scout.driver' => 'database']);
        $category = $this->catalogue();
        $this->product($category, null, 'Lavanta Tütsüsü', 'lavanta-tutsusu', 5);

        $this->get('/tutsu/beyaz-ada-cayi/')
            ->assertNotFound()
            ->assertSeeInOrder(['<h2 class="title-md" id="nf-best">Çok Satanlar</h2>', 'Lavanta Tütsüsü'], false);
    }

    public function test_without_a_search_engine_the_best_seller_stands_in(): void
    {
        config(['scout.driver' => null]);
        $this->catalogue();

        $this->get('/tutsu/beyaz-ada-cayi/')
            ->assertNotFound()
            ->assertSeeInOrder(['<p class="spotlight__eyebrow">Çok Satan</p>', 'Amber Tütsüsü'], false);
    }

    public function test_the_shell_lists_the_categories_and_their_best_sellers(): void
    {
        $category = $this->catalogue();

        $this->get('/olmayan-sayfa/')
            ->assertSee('href="'.route('collection', $category).'" data-mega-show="mega-tutsu" data-active><span>Tütsü</span><span class="mega__count">3</span>', false)
            ->assertSee('Tütsü: Çok Satanlar')
            ->assertSee('3 Ürünün Tümünü Gör')
            ->assertSee('3 ürün');
    }

    public function test_the_shell_shows_the_products_picked_in_the_panel_before_the_best_sellers(): void
    {
        $this->catalogue();
        Setting::put('mega', ['products' => ['tutsu' => ['beyaz-ada-cayi-tutsusu', 'artik-satilmayan-tutsu']]]);

        $this->get('/olmayan-sayfa/')
            ->assertSeeInOrder(['Tütsü: Öne Çıkanlar', '<span class="mega-product__name">Beyaz Ada Çayı Tütsüsü</span>', '<span class="mega-product__name">Amber Tütsüsü</span>', '<span class="mega-product__name">Sedir Tütsüsü</span>'], false)
            ->assertDontSee('Tütsü: Çok Satanlar');
    }

    public function test_a_missing_english_address_answers_in_english(): void
    {
        $this->get('/en/no-such-page/')
            ->assertNotFound()
            ->assertSee('<html lang="en"', false);
    }

    public function test_server_error_offers_a_retry_and_the_support_record(): void
    {
        $html = (string) $this->view('errors.500');

        $this->assertStringContainsString('<meta name="robots" content="noindex, nofollow">', $html);
        $this->assertStringContainsString('<h1 class="title-lg" id="sp-title">Bir Sorun Oluştu</h1>', $html);
        $this->assertStringContainsString('<span class="status status--info">Ekibimiz haberdar</span>', $html);
        $this->assertStringContainsString('Hata kodu: 500', $html);
        $this->assertStringContainsString('Tekrar Dene', $html);
        $this->assertStringContainsString('İçiniz Rahat Olsun', $html);
        $this->assertStringContainsString('Sorun Sürerse Bize Yazın', $html);
        $this->assertStringContainsString('class="contact-channels contact-channels--row"', $html);
    }

    public function test_forbidden_shows_the_signed_in_account_and_logs_out_with_a_post(): void
    {
        $user = User::factory()->make(['email' => 'ayse@fevehan.com']);

        $html = (string) $this->actingAs($user)->view('errors.403');

        $this->assertStringContainsString('Bu Sayfayı Görüntüleme İzniniz Yok', $html);
        $this->assertStringContainsString('Şu an <strong>ayse@fevehan.com</strong> hesabıyla giriştesiniz.', $html);
        $this->assertStringContainsString('<form action="'.route('logout').'" method="post">', $html);
        $this->assertStringContainsString('Başka Hesapla Giriş Yap', $html);
        $this->assertStringContainsString('Siparişimi Takip Et', $html);
    }

    public function test_forbidden_asks_a_guest_to_sign_in_and_come_back(): void
    {
        $html = (string) $this->view('errors.403');

        $this->assertStringContainsString('Giriş Yapmadınız', $html);
        $this->assertStringContainsString(e(route('login', ['redirect' => url()->current()])), $html);
        $this->assertStringNotContainsString('Başka Hesapla Giriş Yap', $html);
    }

    public function test_session_expired_goes_back_instead_of_resending(): void
    {
        $html = (string) $this->view('errors.419');

        $this->assertStringContainsString('Oturumunuzun Süresi Doldu', $html);
        $this->assertStringContainsString('<span class="status status--warning">Form gönderilmedi</span>', $html);
        $this->assertStringContainsString('Formu Yeniden Gönderin', $html);
        $this->assertStringContainsString('<ol class="care-list" role="list">', $html);
        $this->assertStringContainsString('Hata kodu: 419', $html);
    }

    public function test_too_many_attempts_counts_down_the_retry_after(): void
    {
        Carbon::setTestNow('2026-12-18 14:32:00');

        $exception = new ThrottleRequestsException('', null, ['Retry-After' => 900, 'X-RateLimit-Limit' => 5]);
        $html = (string) $this->view('errors.429', ['exception' => $exception]);

        $this->assertStringContainsString('Çok Fazla Deneme Yaptınız', $html);
        $this->assertStringContainsString('<span data-until="900">15 dk</span>', $html);
        $this->assertStringContainsString('14:47', $html);
        $this->assertStringContainsString('0 / 5', $html);
        $this->assertStringContainsString('Şifremi Unuttum', $html);
    }

    public function test_maintenance_reads_its_record_and_links_nowhere_on_the_site(): void
    {
        Carbon::setTestNow('2026-12-18 04:30:00');
        Setting::put('maintenance', [
            'starts_at' => '2026-12-18 02:00:00',
            'ends_at' => '2026-12-18 06:00:00',
            'steps' => [
                ['title' => 'Bakım Başladı', 'meta' => '02:00', 'state' => 'complete'],
                ['title' => 'Yedekler Alındı', 'meta' => '02:20', 'state' => 'complete'],
                ['title' => 'Altyapı Güncelleniyor', 'meta' => 'Sürüyor · tahmini bitiş 05:00', 'state' => 'current'],
                ['title' => 'Son Kontroller ve Açılış', 'meta' => 'Saat 06:00', 'state' => null],
            ],
        ]);

        $html = (string) $this->view('errors.503', ['exception' => new HttpException(503, '', null, ['Retry-After' => 5400])]);

        $this->assertStringContainsString('<p class="hero-slider__eyebrow">Planlı Bakım · 18 Aralık 2026, 02:00–06:00</p>', $html);
        $this->assertStringContainsString('Kısa Bir Bakımdayız, 06:00’da Yeniden Açılıyoruz', $html);
        $this->assertStringContainsString('<span data-until="2026-12-18T06:00:00+03:00">1 sa 30 dk</span>', $html);
        $this->assertStringContainsString('2 / 4 adım', $html);
        $this->assertStringContainsString('<progress class="progress__bar" max="4" value="2" aria-label="Bakımın ilerlemesi">2 / 4</progress>', $html);
        $this->assertStringContainsString('Yedekler Alındı', $html);
        $this->assertStringContainsString('https://www.araskargo.com.tr', $html);
        $this->assertStringContainsString('Acil Bir Durum mu Var?', $html);
        $this->assertStringNotContainsString('<form', $html);
    }

    public function test_coming_soon_signs_up_for_the_launch_list(): void
    {
        $html = (string) $this->view('pages.system.coming-soon');

        $this->assertStringContainsString('<h1 class="hero-slider__title" id="cs-hero-title-1">Evin Kokusu Yolda</h1>', $html);
        $this->assertStringContainsString('action="'.route('newsletter.store').'"', $html);
        $this->assertStringContainsString('Açılış ve kampanya e-postaları almak istiyorum.', $html);
        $this->assertStringContainsString('Açılış listesinde 0 kişi var.', $html);
        $this->assertStringContainsString('Davetli misiniz? Mağaza şifresiyle girin', $html);
        $this->assertStringContainsString('autocomplete="current-password"', $html);
    }

    public function test_offline_page_is_served_with_its_script(): void
    {
        $this->get(route('offline'))
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('İnternet Bağlantınız Yok')
            ->assertSee('<p class="empty-state__meta" role="status">', false)
            ->assertSee('data-connection', false)
            ->assertSee('data-reload', false)
            ->assertSee('data-offline-list', false)
            ->assertSee(asset('js/offline.js'), false)
            ->assertSee('Bizi Arayın')
            ->assertSee('<ul class="contact-channels" role="list">', false);
    }

    /** One category (Tütsü), one scent family (Odunsu) and three incenses, the amber selling best. */
    private function catalogue(): Category
    {
        $family = ScentFamily::create(['key' => 'woody', 'name' => ['tr' => 'Odunsu', 'en' => 'Woody'], 'notes' => ['tr' => 'Sedir, sandal', 'en' => 'Cedar, sandalwood'], 'sort' => 1]);
        $category = Category::create(['name' => ['tr' => 'Tütsü', 'en' => 'Incense'], 'slug' => ['tr' => 'tutsu', 'en' => 'incense'], 'shape' => 'sticks', 'tone' => 'clay']);

        $this->product($category, $family, 'Beyaz Ada Çayı Tütsüsü', 'beyaz-ada-cayi-tutsusu', 10);
        $this->product($category, $family, 'Sedir Tütsüsü', 'sedir-tutsusu', 20);
        $this->product($category, $family, 'Amber Tütsüsü', 'amber-tutsusu', 90);

        return $category;
    }

    private function product(Category $category, ?ScentFamily $family, string $name, string $slug, int $sales): Product
    {
        $product = Product::create([
            'category_id' => $category->id,
            'scent_family_id' => $family?->id,
            'type' => 'incense',
            'name' => ['tr' => $name, 'en' => $name],
            'slug' => ['tr' => $slug, 'en' => $slug],
            'shape' => 'sticks',
            'tone' => 'clay',
            'sales_90d' => $sales,
            'published_at' => now()->subDay(),
        ]);
        ProductVariant::create(['product_id' => $product->id, 'sku' => strtoupper($slug), 'name' => ['tr' => '20’li', 'en' => '20 sticks'], 'price' => 24900, 'stock' => 10, 'is_default' => true]);

        return $product;
    }
}
