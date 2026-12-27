<?php

namespace Tests\Feature\Pages\Legal;

use App\Models\Page;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The fifteen legal texts (pages_legal.py › legal_doc): every page in both
 * languages with its title, heading, table of contents, last update,
 * version, history and breadcrumb; the draft notice, the summary, printing
 * and the PDF; the text cleaned before it is shown; and the pages that add
 * something of their own (withdrawal form, company details, emergency
 * notice, cookie settings, shortcuts switch).
 */
class LegalPagesTest extends LegalPageTestCase
{
    /**
     * @return array<string, array{string, string, string, string, string}>
     */
    public static function documents(): array
    {
        $pages = [
            'legal' => ['/mesafeli-satis-sozlesmesi/', 'Mesafeli Satış Sözleşmesi', '/en/distance-sales-agreement/', 'Distance Sales Agreement'],
            'pre-information' => ['/on-bilgilendirme-formu/', 'Ön Bilgilendirme Formu', '/en/pre-information-form/', 'Preliminary Information Form'],
            'membership-agreement' => ['/uyelik-sozlesmesi/', 'Üyelik Sözleşmesi', '/en/membership-agreement/', 'Membership Agreement'],
            'terms' => ['/kullanim-kosullari/', 'Kullanım Koşulları', '/en/terms-of-use/', 'Terms of Use'],
            'privacy' => ['/kvkk-aydinlatma-metni/', 'KVKK Aydınlatma Metni', '/en/privacy-notice/', 'Privacy Notice (KVKK)'],
            'cookie-policy' => ['/cerez-politikasi/', 'Çerez Politikası', '/en/cookie-policy/', 'Cookie Policy'],
            'cookie-preferences' => ['/cerez-tercihleri/', 'Çerez Tercihleri', '/en/cookie-preferences/', 'Cookie Preferences'],
            'privacy-policy' => ['/gizlilik-politikasi/', 'Gizlilik Politikası', '/en/privacy-policy/', 'Privacy Policy'],
            'marketing-consent' => ['/ticari-ileti-izni/', 'Ticari Elektronik İleti İzni', '/en/marketing-consent/', 'Consent to Commercial Electronic Messages'],
            'campaign-terms' => ['/kampanya-kosullari/', 'Kampanya Katılım Koşulları', '/en/promotion-terms/', 'Offer Terms and Conditions'],
            'gift-card-terms' => ['/hediye-karti-kosullari/', 'Hediye Kartı Kullanım Koşulları', '/en/gift-card-terms/', 'Gift Card Terms of Use'],
            'giveaway-terms' => ['/cekilis-kosullari/', 'Çekiliş Katılım Koşulları', '/en/giveaway-terms/', 'Giveaway Terms'],
            'review-rules' => ['/yorum-kurallari/', 'Değerlendirme ve Yorum Kuralları', '/en/review-guidelines/', 'Review Guidelines'],
            'information-society' => ['/bilgi-toplumu-hizmetleri/', 'Bilgi Toplumu Hizmetleri', '/en/company-information/', 'Company Information'],
            'accessibility-statement' => ['/erisilebilirlik-beyani/', 'Erişilebilirlik Beyanı', '/en/accessibility-statement/', 'Accessibility Statement'],
            'candidate-privacy' => ['/aday-aydinlatma-metni/', 'Çalışan Adayı Aydınlatma Metni', '/en/candidate-privacy-notice/', 'Job Applicant Privacy Notice'],
            'product-safety' => ['/urun-guvenligi/', 'Ürün Güvenliği', '/en/product-safety/', 'Product Safety'],
        ];

        $cases = [];

        foreach ($pages as $name => [$turkishPath, $turkishTitle, $englishPath, $englishTitle]) {
            $agreement = in_array($name, Page::AGREEMENTS, true);
            $cases["{$name} tr"] = [$name, 'tr', $turkishPath, $turkishTitle, $agreement ? '/sozlesmelerimiz/' : '/politikalarimiz/'];
            $cases["{$name} en"] = [$name, 'en', $englishPath, $englishTitle, $agreement ? '/en/our-agreements/' : '/en/our-policies/'];
        }

        return $cases;
    }

    /** @return array<string, array{string, string, string}> each document's key, language and address */
    public static function addresses(): array
    {
        return array_map(fn (array $document): array => array_slice($document, 0, 3), self::documents());
    }

    #[DataProvider('addresses')]
    public function test_each_page_shows_the_text_written_in_the_panel(string $name, string $locale, string $path): void
    {
        $page = Page::findByKey($name);
        $page->setTranslation('body', $locale, '<h2 id="m1">1. Panelden</h2><p>Bu metin panelde yazıldı.</p>')->save();

        $this->get($path)->assertOk()
            ->assertSee('<div class="prose prose--legal"><h2 id="m1">1. Panelden</h2><p>Bu metin panelde yazıldı.</p></div>', false)
            ->assertSee('<li><a href="#m1">Panelden</a></li>', false);
    }

    #[DataProvider('documents')]
    public function test_each_legal_text_has_its_heading_contents_update_and_breadcrumb(string $name, string $locale, string $path, string $title, string $hub): void
    {
        $page = Page::findByKey($name);
        $version = (string) $page->version;
        $updated = $page->getTranslations('updated_label')[$locale];

        $response = $this->get($path);

        $response->assertOk()
            ->assertHeader('Cache-Control', 'max-age=0, public')
            ->assertSee('<h1 class="title-lg">'.e($title).'</h1>', false)
            ->assertSee('<link rel="canonical" href="'.shop_url($path).'">', false)
            ->assertSee('<nav class="toc" aria-labelledby="toc-t" data-toc><p class="toc__title" id="toc-t">'.e($this->translated($locale, 'İçindekiler')).'</p>', false)
            ->assertSee('<details class="accordion__item toc-mobile">', false)
            ->assertSee('<li><a href="#m1">', false)
            ->assertSee('<h2 id="m1">1. ', false)
            ->assertSee('<p class="byline"><span>'.e($this->translated($locale, 'Son güncelleme: :date', ['date' => $updated])).'</span><span>'.e($this->translated($locale, 'Sürüm :version', ['version' => $version])).'</span></p>', false)
            ->assertSee('<caption id="'.$name.'-versions-caption" class="visually-hidden">'.e($this->translated($locale, 'Sürüm Geçmişi')).'</caption>', false)
            ->assertSee('<th scope="row" role="rowheader">'.e($version).'</th>', false)
            ->assertSee('data-print>', false)
            ->assertSee('"@type": "BreadcrumbList"', false)
            ->assertSee('"item": "'.shop_url($hub).'"', false)
            ->assertSee('"name": "'.$title.'"', false);

        $this->assertTitle($response, $title);
    }

    public function test_the_table_of_contents_follows_the_numbered_headings_of_the_text(): void
    {
        $this->get('/mesafeli-satis-sozlesmesi/')
            ->assertSeeInOrder([
                '<nav class="toc"',
                '<li><a href="#m1">Taraflar</a></li>',
                '<li><a href="#m2">Konu, Dayanak, Kuruluş</a></li>',
                '<li><a href="#m10">Yürürlük, Kayıtların Saklanması</a></li>',
                'toc-mobile',
                '<h2 id="m1">1. Taraflar</h2>',
                '<h2 id="m10">10. Yürürlük, Kayıtların Saklanması</h2>',
            ], false);
    }

    public function test_a_draft_says_so_while_a_published_version_does_not(): void
    {
        Page::query()->where('key', 'legal')->update(['version' => '0.1', 'history' => null]);

        $this->get('/mesafeli-satis-sozlesmesi/')
            ->assertSee('<strong class="alert__title">Taslak Metin</strong><span>Bu metin taslaktır; yayından önce hukuki kontrolden geçirilecektir.</span>', false)
            ->assertSee('<td role="cell" data-label="Değişiklik">İlk taslak</td>', false);

        $this->get('/en/product-safety/')
            ->assertDontSee('Draft Text')
            ->assertSee('<td role="cell" data-label="Changes">First release</td>', false);
    }

    public function test_a_text_summarises_itself_only_when_it_has_a_summary(): void
    {
        $this->get('/mesafeli-satis-sozlesmesi/')
            ->assertSee('<h2 class="title-sm" id="brief">Kısaca</h2>', false)
            ->assertSee('<span class="value-list__title">14 Gün Cayma Hakkı</span>', false)
            ->assertSee('Bu özet kolay okumanız içindir; bağlayıcı olan aşağıdaki metindir.');

        Page::query()->where('key', 'product-safety')->update(['summary' => null]);

        $this->get('/en/product-safety/')->assertDontSee('id="brief"', false);
    }

    public function test_a_text_without_history_shows_its_current_version(): void
    {
        Page::query()->where('key', 'terms')->update(['history' => null, 'version' => '1.2']);

        $this->get('/kullanim-kosullari/')
            ->assertSee('<th scope="row" role="rowheader">1.2</th><td role="cell" data-label="Tarih">24 Aralık 2026</td><td role="cell" data-label="Değişiklik">İlk yayın</td>', false);
    }

    public function test_the_pdf_is_offered_only_when_the_version_has_one(): void
    {
        Storage::fake('local');

        $this->get('/mesafeli-satis-sozlesmesi/')
            ->assertSee('Yazdır')
            ->assertDontSee('PDF Olarak İndir');
        $this->get('/mesafeli-satis-sozlesmesi/?format=pdf')->assertNotFound();

        Storage::disk('local')->put('legal/legal/1.0/tr.pdf', '%PDF-1.7 sözleşme');

        $this->get('/mesafeli-satis-sozlesmesi/')
            ->assertSee('<a class="button button--tertiary" href="'.route('legal', ['format' => 'pdf']).'">', false)
            ->assertSee('PDF Olarak İndir');
        $this->get('/en/distance-sales-agreement/')->assertDontSee('Download as PDF');

        $download = $this->get('/mesafeli-satis-sozlesmesi/?format=pdf');

        $download->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload('mesafeli-satis-sozlesmesi-1.0.pdf');
        $this->assertSame('%PDF-1.7 sözleşme', $download->streamedContent());
    }

    public function test_an_unpublished_text_is_not_found(): void
    {
        Page::query()->where('key', 'giveaway-terms')->update(['is_published' => false]);

        $this->get('/cekilis-kosullari/')->assertNotFound();
    }

    public function test_the_text_is_cleaned_before_it_is_shown(): void
    {
        Page::query()->where('key', 'terms')->firstOrFail()->update(['body' => [
            'tr' => '<h2 id="m1" onclick="steal()">1. Kapsam</h2><p>Geçerli koşullar.<script>alert(1)</script></p>'
                .'<p><a href="javascript:alert(1)">tıkla</a><iframe src="https://example.com"></iframe></p>',
        ]]);

        $this->get('/kullanim-kosullari/')
            ->assertOk()
            ->assertSee('<div class="prose prose--legal"><h2 id="m1">1. Kapsam</h2><p>Geçerli koşullar.</p><p><a>tıkla</a></p></div>', false)
            ->assertSee('<li><a href="#m1">Kapsam</a></li>', false)
            ->assertDontSee('alert(1)', false)
            ->assertDontSee('onclick', false)
            ->assertDontSee('<iframe', false);
    }

    public function test_the_pre_information_form_ends_with_the_withdrawal_form_addressed_to_the_company(): void
    {
        config(['shop.company.legal' => 'Mum Atölyesi AŞ', 'shop.company.email' => 'info@fevehan.com']);

        $this->get('/on-bilgilendirme-formu/')
            ->assertSeeInOrder(['<div class="prose prose--legal">', '<h3 class="title-sm">Cayma Formu</h3>', 'Sürüm Geçmişi'], false)
            ->assertSee('<p class="text-sm">Kime: Mum Atölyesi AŞ, Moda Cad. No.: 1, Kadıköy / İstanbul, info@fevehan.com<br>Bu formla aşağıdaki ürünlerin satışına ilişkin sözleşmeden caydığımı bildiririm.<br>Sipariş numarası ve tarihi:<br>', false);
    }

    public function test_the_company_registry_comes_from_the_shop_settings(): void
    {
        config(['shop.company.mersis' => '0123456789000015', 'shop.company.kep' => 'atolye@hs02.kep.tr']);

        $this->get('/bilgi-toplumu-hizmetleri/')
            ->assertSeeInOrder(['<li><a href="#m1">Künye: Kimlik, Sicil Kayıtları</a></li>', '<li><a href="#m2">Resmî İletişim Adresleri</a></li>', '<li><a href="#m3">Başvuru Yolları: Şikâyet Nasıl İletilir?</a></li>', '<li><a href="#m4">Yasal Yayınlar</a></li>', '<li><a href="#m5">Bu Bilgiler Hangi Mevzuata Dayanır?</a></li>'], false)
            ->assertSeeInOrder(['<h2 id="m1">1. Künye: Kimlik, Sicil Kayıtları</h2>', '<h3>Bu kayıtlar nerede işinize yarar?</h3>', '<h2 id="m2">2. Resmî İletişim Adresleri</h2>', '<h3>Hangi konuda hangi kanal kullanılır?</h3>', '<h2 id="m3">3. Başvuru Yolları: Şikâyet Nasıl İletilir?</h2>', '<caption class="visually-hidden">Konulara Göre Yetkili Kurumlar</caption>', '<h2 id="m4">4. Yasal Yayınlar</h2>', '<p>Şu anda ilan edilmiş bir belge bulunmuyor.</p>', '<h2 id="m5">5. Bu Bilgiler Hangi Mevzuata Dayanır?</h2>'], false)
            ->assertSee('<caption id="is-identity-caption" class="visually-hidden">Kimlik ve Sicil Bilgileri</caption>', false)
            ->assertSee('<th scope="row">MERSİS Numarası</th><td><span class="cluster cluster--xs cluster--nowrap"><span translate="no">0123456789000015</span><button class="button button--tertiary button--sm js-only" type="button" data-copy="0123456789000015" aria-label="MERSİS numarasını kopyala">', false)
            ->assertSee('data-copy="atolye@hs02.kep.tr" aria-label="KEP adresini kopyala"', false)
            ->assertSee('<a href="tel:+908500000000">0850&nbsp;000&nbsp;00&nbsp;00</a>', false)
            ->assertSee('<li><a href="/iletisim/">İletişim sayfası</a>: konu seçerek yazılan mesaj doğrudan ilgili ekibe düşer.</li>', false)
            ->assertSee('<li><a href="/kvkk-basvuru-formu/">KVKK başvuru formu</a>:', false)
            ->assertSee('Geri çağırma kararları <a href="/guvenlik-duyurulari/">güvenlik duyuruları</a> sayfasında ilan edilir.', false)
            ->assertSee('tescili izleyen <strong>en geç beş gün içinde</strong> buraya işlenir.', false)
            ->assertSee('<a href="/politikalarimiz/">politikalarımız</a> başlığındaki metinlerin işidir.', false)
            ->assertSee('<th scope="row">Meslek Odası</th><td>İstanbul Ticaret Odası</td>', false)
            ->assertDontSee('en az 5 yıl')
            ->assertDontSee('7 gün içinde işlenir')
            ->assertDontSee('Yayına girişte eklenecek')
            ->assertDontSee('Taslak Metin');

        $this->get('/en/company-information/')
            ->assertSee('<th scope="row">Trade Registry</th><td>Istanbul Trade Registry Office, registration number 000000</td>', false)
            ->assertSee('<h2 id="m2">2. Official Contact Addresses</h2>', false)
            ->assertSee('<h2 id="m5">5. On Which Legislation Does This Information Rest?</h2>', false);
    }

    public function test_product_safety_opens_with_the_emergency_numbers(): void
    {
        $this->get('/urun-guvenligi/')
            ->assertSeeInOrder(['<p class="byline">', '<div class="alert alert--danger">', 'Acil Durumda 114’ü Arayın', 'toc-mobile', '<ul class="safety-list" role="list">'], false)
            ->assertSee('Ulusal Zehir Danışma Merkezini arayın; günün her saati yanıt verir. Yangında 112’yi arayın.')
            ->assertSee('<a class="button button--sm" href="tel:114">', false)
            ->assertSee('<a class="button button--sm" href="tel:112">', false);
    }

    public function test_a_sheet_that_has_no_file_is_not_offered(): void
    {
        $this->get('/urun-guvenligi/')
            ->assertDontSee('?gbf=', false)
            ->assertSee('Hazırlanıyor');
    }

    public function test_a_safety_data_sheet_is_downloaded_when_it_exists(): void
    {
        Storage::fake('local');

        $this->get('/urun-guvenligi/?gbf=mum')->assertNotFound();
        $this->get('/urun-guvenligi/?gbf=../../.env')->assertNotFound();

        Storage::disk('local')->put('legal/gbf/mum.pdf', '%PDF-1.7 GBF');

        $this->get('/urun-guvenligi/?gbf=mum')
            ->assertOk()
            ->assertDownload('gbf-mum.pdf');
    }

    public function test_the_cookie_policy_opens_the_cookie_settings_of_the_layout(): void
    {
        $this->get('/cerez-politikasi/')
            ->assertSee('<p><button class="button" type="button" command="show-modal" commandfor="cookie-settings" aria-haspopup="dialog">Çerez Ayarlarını Aç</button></p>', false)
            ->assertSee('<dialog class="dialog" id="cookie-settings"', false)
            ->assertSee('<code translate="no">fevehan_session</code>', false);
    }

    public function test_the_accessibility_statement_keeps_the_shortcuts_switch(): void
    {
        $this->get('/erisilebilirlik-beyani/')
            ->assertSee('<div data-shortcuts-toggle hidden><label class="switch">', false)
            ->assertSee('<input class="switch__input" type="checkbox" role="switch" name="shortcuts" value="1" id="a11y-shortcuts" checked>', false);
    }
}
