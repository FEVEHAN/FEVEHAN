<?php

namespace App\Domain\Content\ServicePages;

/**
 * The words of the service pages, one source for the storefront
 * (ServicePage) and for the panel's form (İçerik › Hizmet Sayfaları, Kurumsal Sayfalar). Every
 * text is the Turkish one and the translation key; the panel's own text
 * replaces it.
 *
 * A page: title, description (meta), lead (the band), tokens (":points" =>
 * what stands there; a line whose token has no value now is left out),
 * sections and settings (the settings edited on the same page).
 *
 * A section: label (its name in the panel), help (a note under it, only in
 * the panel) and what it holds: heading,
 * intro, button, and rows with their fields (icon, title, text, extra,
 * note, state, link, shape, tone; the row's values in that order). names:
 * labels of the fields when the usual ones do not fit. optional: fields that
 * may stay empty, the row is then not printed; required: fields that are
 * usually free but must be filled here. always: cannot be hidden.
 */
final class ServicePageTexts
{
    private const PAIR = ['title', 'text'];

    private const ICON = ['icon', 'title', 'text'];

    private const QUESTION = ['title' => 'Soru', 'text' => 'Yanıt'];

    private const FIGURE = ['title' => 'Etiket', 'text' => 'Değer'];

    /** @return list<string> the pages, by route name, in the panel's order */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    /** @return array<string, mixed>|null */
    public static function of(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    /**
     * The Turkish sentences a page prints, for the panel's text lists
     * (Ayarlar › Sayfa Metinleri).
     *
     * @return list<string>
     */
    public static function sentences(string $key): array
    {
        $page = self::of($key);

        if ($page === null) {
            return [];
        }

        $found = [$page['title'], $page['description'], $page['lead']];

        foreach ($page['sections'] as $section) {
            array_push($found, $section['heading'] ?? '', $section['intro'] ?? '', $section['button'] ?? '');

            foreach ($section['rows'] ?? [] as $row) {
                foreach ($section['fields'] as $position => $field) {
                    $found[] = in_array($field, ServicePage::TEXTS, true) ? ($row[$position] ?? '') : '';
                }
            }
        }

        return array_values(array_unique(array_filter($found, fn (string $text): bool => preg_match('/\p{L}/u', $text) === 1)));
    }

    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        return [
            'services' => self::services(),
            'discovery-program' => self::discovery(),
            'refill-program' => self::refill(),
            'about' => self::about(),
            'sustainability' => self::sustainability(),
            'ingredients' => self::ingredients(),
            'loyalty-program' => self::loyalty(),
            'gift-wrapping' => self::giftWrapping(),
            'engraving' => self::engraving(),
            'gift-card-balance' => self::giftCardBalance(),
            'events' => self::events(),
            'corporate-gifts' => self::corporate(),
            'wholesale' => self::wholesale(),
            'space-scenting' => self::spaceScenting(),
            'box-builder' => self::boxBuilder(),
            'stockists' => self::stockists(),
            'recalls' => self::recalls(),
            'care-hub' => self::careHub(),
            'careers' => self::careers(),
            'faq' => self::faqPage(),
            'help' => self::help(),
            'agreements' => self::agreements(),
            'policies' => self::policies(),
            'press' => self::press(),
            'early-access' => self::earlyAccess(),
            'selection-guide' => self::selectionGuide(),
        ];
    }

    /** The choosing guide: four questions that end in a product (decision 0097). A product is named by its Turkish slug. */
    private static function selectionGuide(): array
    {
        return [
            'title' => 'Koku Seçim Rehberi',
            'description' => 'Odaya, ürün türüne, koku ailesine ve yoğunluğa göre mum ve difüzör seçimi; oda büyüklüğüne göre boy tablosu.',
            'lead' => 'Dört soruda doğru koku: nerede kullanacaksınız, hangi biçimde, hangi koku ailesinden ve ne kadar yoğun.',
            'tokens' => ['days' => 'Keşif kodunun süresi (gün)', 'amount' => '220 g mumda indirim'],
            'sections' => [
                'hero' => self::hero('Koku Bulucuyu Dene'),
                'rooms' => ['label' => 'Nerede: Odalar', 'heading' => '1. Nerede Kullanacaksınız?', 'intro' => 'Odanın büyüklüğü ve ne için kullanıldığı ürünü de kokuyu da belirler.',
                    'fields' => ['icon', 'title', 'note', 'text', 'extra', 'product'], 'names' => ['title' => 'Oda', 'note' => 'Büyüklük', 'text' => 'Ürün', 'extra' => 'Koku', 'product' => 'Önerilen Ürün'], 'rows' => [
                        ['home', 'Salon', '20–30 m²', '100 ml çubuklu oda kokusu', 'Meyveli', 'amber-ve-sedir'],
                        ['clock', 'Yatak Odası', '10–15 m²', '100 ml çubuklu oda kokusu', 'Çiçeksi, bitkisel', 'beyaz-kil'],
                        ['drop', 'Banyo', '5–10 m²', '100 ml çubuklu oda kokusu', 'Taze, temiz', 'kuru-gul'],
                        ['key', 'Antre', '5–10 m²', '100 ml çubuklu oda kokusu', 'Meyveli, ferah', 'sicak-amber'],
                        ['book', 'Çalışma Odası', '8–12 m²', '100 ml çubuklu oda kokusu', 'Pudralı', 'yesil-incir'],
                        ['sparkle', 'Yoga ve Dinlenme', 'Her boy', '100 ml çubuklu oda kokusu', 'Çiçeksi', 'beyaz-ada-cayi'],
                    ]],
                'formats' => ['label' => 'Hangi Biçim: Kartlar', 'heading' => '2. Hangi Biçimde?', 'intro' => 'Mum anı, difüzör günü kokulandırır, sprey odayı hemen tazeler; çoğu evde birkaçı birlikte kullanılır.',
                    'fields' => ['title', 'extra', 'note', 'unit', 'text'], 'names' => ['title' => 'Ürün Biçimi', 'extra' => 'Üst Başlık', 'note' => 'Büyük Değer', 'unit' => 'Boy', 'text' => 'Maddeler (her satıra bir madde)'], 'rows' => [
                        ['Kokulu Mum', 'Anı Kokulandırır', '45 saat', '220 g', "Işık ve atmosfer\nYakarken güçlü, söndürünce azalır\nAkşam ve misafir için\nGözetim ister"],
                        ['Çubuklu Difüzör', 'Sürekli Kokulandırır', '4–5 hafta', '100 ml', "Ateş yok, bakım yok\nGün boyu sabit ve hafif\nAntre, banyo, çalışma odası\nDolumla yenilenir"],
                        ['Oda Spreyi', 'Hızlı Tazeler', '700 sıkım', '100 ml', "Anında etki\nKısa süreli\nMisafirden önce\nHavaya, 30 cm’den sıkılır"],
                    ]],
                'families' => ['label' => 'Hangi Koku: Aileler', 'help' => 'Koku aileleri katalogdan kendiliğinden gelir.', 'heading' => '3. Hangi Koku?', 'intro' => 'Sevdiğiniz bir parfüm ya da çiçek varsa onun ailesinden başlayın.'],
                'strengths' => ['label' => 'Ne Kadar Yoğun: Örnekler', 'heading' => '4. Ne Kadar Yoğun?', 'intro' => 'Her ürün sayfasında yoğunluk aynı ölçekle yazar.',
                    'fields' => ['title', 'level', 'product'], 'names' => ['title' => 'Açıklama', 'product' => 'Örnek Ürün'], 'rows' => [
                        ['Yakınında hissedilir; küçük odalar ve kokuya hassas olanlar için.', '2', 'yesil-incir'],
                        ['Odayı doldurur ama başka odaya taşmaz; çoğu ev için doğru seçim.', '3', 'amber-ve-sedir'],
                        ['Geniş ve yüksek tavanlı salonlar için; küçük odada baş ağrıtabilir.', '4', 'siyah-tutun'],
                    ]],
                'sizes' => ['label' => 'Boy Tablosu', 'heading' => 'Oda Büyüklüğüne Göre Boy',
                    'fields' => ['title', 'note', 'extra', 'text'], 'names' => ['title' => 'Oda', 'note' => 'Büyüklük', 'extra' => 'Kokulu Mum', 'text' => 'Çubuklu Difüzör'], 'rows' => [
                        ['Banyo, Antre', '5–10 m²', '90 g', '100 ml, 5 çubuk'],
                        ['Yatak Odası', '10–15 m²', '90 g', '100 ml, 5 çubuk'],
                        ['Salon, Çalışma Odası', '20–30 m²', '220 g', '100 ml, 6 çubuk'],
                        ['Geniş Salon, Açık Mutfak', '30–40 m²', '450 g', '100 ml, 6 çubuk'],
                    ]],
                'band' => self::band('Hâlâ Kararsız mısınız?', 'Keşif Seti’nde beş kokunun deneme mumu; :days gün içinde büyüğünü alırsanız :amount indirim.', 'Önce Dene'),
            ],
        ];
    }

    /** @param  list<array{0: string, 1: string}>  $rows */
    private static function faq(array $rows): array
    {
        return ['label' => 'Sık Sorulan Sorular', 'heading' => 'Sıkça Sorulanlar', 'fields' => self::PAIR, 'names' => self::QUESTION, 'rows' => $rows];
    }

    /** @param  list<array{0: string, 1: string}>  $rows */
    private static function tiles(array $rows): array
    {
        return ['label' => 'Öne Çıkan Bilgiler', 'fields' => self::PAIR, 'names' => self::FIGURE, 'rows' => $rows];
    }

    /** The words of the button under the band. */
    private static function hero(string $button): array
    {
        return ['label' => 'Üstteki Düğme', 'button' => $button, 'always' => true];
    }

    private static function band(string $heading, string $intro, ?string $button = null): array
    {
        return ['label' => 'Kapanış Bandı', 'heading' => $heading, 'intro' => $intro, ...($button !== null ? ['button' => $button] : [])];
    }

    private static function agreements(): array
    {
        return [
            'title' => 'Sözleşmelerimiz',
            'description' => 'Mesafeli satış, ön bilgilendirme, üyelik, kullanım, kampanya, hediye kartı ve çekiliş koşulları tek sayfada.',
            'lead' => 'Alışverişte, üyelikte ve kampanyalarda geçerli olan sözleşmeler ve koşullar.',
            'tokens' => [],
            'sections' => [],
        ];
    }

    private static function policies(): array
    {
        return [
            'title' => 'Politikalarımız',
            'description' => 'Kişisel verileriniz, çerezler, ticari iletiler, yorum kuralları, erişilebilirlik ve ürün güvenliği metinlerimiz tek sayfada.',
            'lead' => 'Verilerinizi nasıl koruduğumuzu, hangi kurallara uyduğumuzu ve haklarınızı anlatan metinler.',
            'tokens' => [],
            'sections' => [],
        ];
    }

    private static function services(): array
    {
        return [
            'title' => 'Hizmetlerimiz',
            'description' => 'Hediye paketleme, kişiye özel etiket, dolum programı, kendi setinizi oluşturma, kurumsal hediye ve mekân kokulandırma.',
            'lead' => 'Ürünün ötesinde: hediye paketinden kişiye özel etikete, dolumdan mekân kokulandırmaya.',
            'tokens' => [
                'label_price' => 'Etiket ücreti', 'points' => 'Kap başına puan', 'percent' => 'Set indirimi',
                'count' => 'Kurumsal en az adet', 'days' => 'Etiketli ürünün hazırlık günü',
                'hours' => 'Çalışma saatleri',
            ],
            'sections' => [
                'cards' => [
                    'label' => 'Hizmet Kartları',
                    'fields' => ['title', 'text', 'extra', 'link', 'shape', 'tone'],
                    'names' => ['extra' => 'Rozet'],
                    'rows' => [
                        ['Hediye Paketleme', 'Her siparişte ücretsiz; fiyatsız gönderim ve not kartı.', 'Ücretsiz', 'gift-wrapping', 'box', 'wax'],
                        ['Kişiye Özel Etiket', 'Mum ve difüzör etiketine isim ya da kısa bir mesaj.', '+:label_price', 'engraving', 'jar', 'stone'],
                        ['Dolum Programı', 'Difüzörünüzü dolumla yenileyin, boş kabınızı gönderin.', 'Kap Başı :points Puan', 'refill-program', 'refill', 'wax'],
                        ['Kendi Setinizi Oluşturun', 'Üç ürün seçin, :percent indirimli ve hediye kutusunda gelsin.', ':percent İndirim', 'box-builder', 'box', 'clay'],
                        ['Kurumsal Hediye', 'Logolu etiket, toplu gönderim ve fatura kolaylığı.', ':count Adetten', 'corporate-gifts', 'box', 'stone'],
                        ['Düğün ve Özel Günler', 'Nikâh şekeri yerine mum: küçük boy, kişiye özel etiket.', '30 Adetten', 'events', 'jar', 'clay'],
                        ['Mekân Kokulandırma', 'Otel, ofis ve mağazalar için koku planı ve düzenli dolum.', 'Keşif Ücretsiz', 'space-scenting', 'diffuser', 'ink'],
                        ['Koku Danışmanlığı', 'Asistanımız ya da temsilcimizle birlikte koku seçin.', 'Ücretsiz', 'assistant', 'bottle', 'sage'],
                    ],
                ],
                'promises' => ['label' => 'Sözlerimiz', 'fields' => self::ICON, 'rows' => [
                    ['store', 'Atölyede Hazırlanır', 'Etiket, paket ve setler İstanbul’daki atölyemizde.'],
                    ['clock', ':days İş Gününde Kargoda', 'Kişiye özel ürünler dâhil.'],
                    ['headset', 'Gerçek Kişiler', 'Hafta içi :hours temsilcilerimiz yanıtlar.'],
                ]],
                'band' => self::band('Hangisi Size Uygun?', 'Bize ne için aradığınızı yazın; koku, boy ve hizmeti birlikte seçelim.'),
            ],
        ];
    }

    private static function discovery(): array
    {
        return [
            'title' => 'Önce Deneyin',
            'description' => 'Keşif setiyle beş kokuyu deneyin; :days gün içinde 220 g bir mum alırsanız :amount indirim.',
            'lead' => 'Beş kokunun 30 g’lık deneme mumu :price. :days gün içinde 220 g bir mum alırsanız :amount indirim sizin; kokuyu evinizde denemiş olursunuz.',
            'tokens' => [
                'price' => 'Keşif Seti fiyatı', 'burn_time' => 'Deneme mumunun yanma süresi', 'days' => 'Kodun süresi (gün)',
                'amount' => '220 g mumda indirim', 'large' => '450 g mumda indirim',
            ],
            'sections' => [
                'hero' => self::hero('Keşif Setini İncele'),
                'tiles' => self::tiles([
                    ['Keşif Seti', ':price'],
                    ['Deneme Süresi', ':burn_time'],
                    ['Sonraki 220 g Mumda', '−:amount'],
                    ['Kodun Süresi', ':days gün'],
                ]),
                'steps' => ['label' => 'Adımlar', 'heading' => 'Nasıl Çalışır?', 'fields' => self::PAIR, 'rows' => [
                    ['Keşif Setini Alın', 'Beş kokunun 30 g’lık deneme mumu, tek kutuda.'],
                    ['Evinizde Deneyin', 'Her birini bir iki akşam yakın; en sevdiğinizi seçin.'],
                    ['İndirimle Alın', ':days gün içinde 220 g mumda kodu kullanın: :amount indirim.'],
                ]],
                'scents' => ['label' => 'Setteki Kokular', 'heading' => 'Setteki Kokular', 'intro' => 'Beğendiğiniz kokunun 220 g ya da 450 g mumunu kodla indirimli alın.'],
                'code' => ['label' => 'Kod Kutusu', 'heading' => 'Kodunuz', 'intro' => 'Kodunuz Keşif Seti siparişinizin onay e-postasıyla gelir; tek kullanımlıktır ve siparişten sonraki :days gün geçerlidir.'],
                'faq' => self::faq([
                    ['İndirim başka bir boyda geçerli mi?', '220 g mumlarda :amount, 450 g mumlarda :large indirim uygulanır.'],
                    ['Seti hediye olarak alırsam kod kime gider?', 'Kod siparişi verenin e-postasına gider; isterseniz hediye notuna yazabilirsiniz.'],
                    ['Kod indirimli ürünlerde kullanılır mı?', 'Hayır; kod indirimdeki ürünlerde ayrıca geçerli değildir.'],
                ]),
            ],
        ];
    }

    private static function refill(): array
    {
        return [
            'title' => 'Dolum Programı',
            'description' => 'Difüzör dolumları ve boş mum kabı geri dönüşümü: her kap için :points puan, ücretsiz kargo.',
            'lead' => 'Kabı atmayın: difüzör şişenizi dolumla yenileyin, boş mum kaplarınızı bize gönderin. Bize ulaşan her boş kap için :points puan.',
            'tokens' => ['points' => 'Kap başına puan', 'saving' => 'Dolumun yeni şişeye göre indirimi', 'percent' => 'Abonelik indirimi', 'packaging' => 'Dolumla ambalaj azalması (Sürdürülebilirlik sayfasından)'],
            'sections' => [
                'hero' => self::hero('Boş Kap Gönder'),
                'tiles' => self::tiles([
                    ['Dolumla Daha Az Ambalaj', ':packaging'],
                    ['Dolum, Yeni Şişeden', ':saving uygun'],
                    ['Bu Yıl Geri Dönen Kap', '4.180'],
                    ['Boş Kap Başına', ':points puan'],
                ]),
                'ways' => ['label' => 'Katılma Yolları', 'heading' => 'İki Yolla Katılın'],
                'plan_refill' => ['label' => 'Kart: Difüzör Dolumu', 'heading' => 'Difüzör Dolumu', 'intro' => 'Şişeyi Atmayın', 'button' => 'Dolumları Gör', 'names' => ['intro' => 'Üst Başlık', 'title' => 'Madde'], 'fields' => ['title'], 'rows' => [
                    ['Yeni şişeden :saving daha ucuz'],
                    ['Yeni çubuklarla gelir'],
                    ['Aynı şişeye 3 kez doldurulabilir'],
                    ['Abonelikte :percent ek indirim'],
                ]],
                'plan_empty' => ['label' => 'Kart: Boş Kap Gönderimi', 'heading' => 'Boş Kap Gönderimi', 'intro' => 'Kabı Geri Gönderin', 'button' => 'Boş Kap Gönder', 'names' => ['intro' => 'Üst Başlık', 'title' => 'Madde'], 'fields' => ['title'], 'rows' => [
                    ['Her kap için :points puan'],
                    ['Ücretsiz kargo kodu'],
                    ['Kutu ve bant gerekmez'],
                    ['Kaplar geri dönüştürülür'],
                ]],
                'steps' => ['label' => 'Adımlar', 'heading' => 'Boş Kap Nasıl Gönderilir?', 'fields' => self::PAIR, 'rows' => [
                    ['Kargo Kodunu Alın', 'Hesabım › İadelerim sayfasından “Boş Kap Gönder”i seçin; ücretsiz kod gelsin.'],
                    ['Kapları Temizleyin', 'Mum artığını sıcak suyla çıkarın, kurulayın.'],
                    ['Şubeye Bırakın', 'Yurtiçi Kargo şubesinde kodu söyleyin; kapları poşetlemeniz yeter.'],
                    ['Puanınız Yüklensin', 'Kaplar bize ulaşınca her biri için :points puan hesabınızda.'],
                ]],
                'products' => ['label' => 'Ürünler', 'heading' => 'Dolumu Olan Ürünler'],
                'faq' => self::faq([
                    ['Mum kabımı yeniden doldurabilir misiniz?', 'Evet. “Mum Kabı Yenileme” hizmetini satın alın; boş kabınızı alır, temizler, yeniden doldurur ve size geri göndeririz.'],
                    ['Kırık ya da lekeli kap gönderebilir miyim?', 'Kırık camı göndermeyin; geri dönüşüm kutusuna atın. Lekeli kaplar kabul edilir; biz temizleriz.'],
                    ['Başka markaların kaplarını alıyor musunuz?', 'Şimdilik yalnızca bizim kaplarımızı kabul ediyoruz; etiketinden anlıyoruz.'],
                    ['Puanlar ne zaman yüklenir?', 'Kaplar atölyeye ulaştıktan sonra 2 iş günü içinde; e-postayla haber veririz.'],
                ]),
                'band' => self::band('Dolumu Unutmayın', 'Dolumu 1, 2 ya da 3 ayda bir gönderelim: :percent indirim, kargo ücretsiz, istediğiniz zaman iptal.', 'Abone Ol'),
            ],
        ];
    }

    private static function sustainability(): array
    {
        return [
            'title' => 'Sürdürülebilirlik ve Dolum',
            'description' => 'Dolum, cam kapların ikinci hayatı, yaptıklarımız ve yolda olanlar; her çevre iddiamızın kapsamı, yöntemi ve belgesi.',
            'lead' => 'Daha az ambalaj, daha uzun kullanılan ürünler. Neler yaptığımızı ve henüz yapamadıklarımızı yazıyoruz.',
            'tokens' => [
                'packaging' => 'Dolumla ambalaj azalması', 'recycled' => 'Kargo kutusunda geri dönüştürülmüş karton oranı',
                'saving' => 'Dolumun yeni şişeye göre indirimi', 'size' => 'Dolumun boyu', 'price' => 'Dolumun fiyatı', 'percent' => 'Abonelik indirimi',
            ],
            'settings' => ['sustainability'],
            'sections' => [
                'figures' => [
                    'label' => 'Rakamlar', 'heading' => 'Rakamlarla', 'intro' => '2026 üretim ve sevkiyat kayıtlarından. Her rakamın dayanağı sayfanın sonunda.',
                    'fields' => self::PAIR, 'names' => self::FIGURE, 'optional' => ['text'], 'rows' => [
                        ['Dolumla Daha Az Ambalaj', ':packaging'],
                        ['Dolum, Yeni Şişeden', ':saving uygun'],
                        ['Geri Dönüştürülmüş Kargo Kutusu', ':recycled'],
                        ['Kargo Dolgusunda Plastik', '0 g'],
                    ],
                ],
                'refill' => [
                    'label' => 'Dolum Nasıl Çalışır?', 'heading' => 'Dolum Nasıl Çalışır?',
                    'intro' => 'Difüzörlerimizin dolumu vardır. :size dolum :price; cam şişe yerine hafif bir kapta gelir; aynı şişeye dökersiniz.', 'button' => 'Dolumlar',
                    'fields' => self::PAIR, 'rows' => [
                        ['Dolumu Seçin', 'Kokunuzun dolumunu tek seferlik ya da abonelikle alın.'],
                        ['Şişeyi Boşaltın', 'Eski çubukları atın, şişeyi boşaltıp kurulayın; aynı kokuysa yıkamanız gerekmez.'],
                        ['Yeni Çubukları Takın', 'Her dolumla yeni çubuk gelir; koku 1–2 saatte odaya yayılır.'],
                    ],
                ],
                'glass' => [
                    'label' => 'Cam Kaplar', 'heading' => 'Cam Kaplara İkinci Hayat', 'intro' => 'Mum bittiğinde kabı atmayın. Sıcak suyla temizleyip yeniden kullanın.',
                    'fields' => self::ICON, 'rows' => [
                        ['leaf', 'Sukulent Saksısı', 'Dibine çakıl koyun, toprakla doldurun.'],
                        ['scissors', 'Masa Düzenleyici', 'Kalem, makas ve fırçalar için.'],
                        ['sparkle', 'Pamuk ve Takı Kabı', 'Banyoda ya da makyaj masasında.'],
                        ['clock', 'Kolay Temizlik', 'Kabı 2 saat dondurucuda bekletin; kalan mum tek parça çıkar.'],
                    ],
                ],
                'record' => [
                    'label' => 'Yaptıklarımız ve Yolda Olanlar', 'heading' => 'Yaptıklarımız ve Yolda Olanlar',
                    'names' => ['title' => 'Adım', 'text' => 'Tarih ve Not'], 'fields' => ['title', 'text', 'state'], 'rows' => [
                        ['Dolum Programı Başladı', 'Ocak 2026 · difüzör', 'complete'],
                        ['Kargo Kutuları :recycled Geri Dönüştürülmüş Kartona Geçti', 'Mart 2026', 'complete'],
                        ['Kargo Dolgusundan Plastik Kaldırıldı', 'Haziran 2026 · yerine kâğıt', 'complete'],
                        ['Tütsü Ambalajında Kâğıt Pencere', 'Bahar 2027 · baskı denemeleri sürüyor', 'current'],
                        ['Mum Kaplarını Geri Toplayıp Yeniden Doldurmak', 'Henüz yapamıyoruz: hijyenik temizlik için atölyemiz uygun değil', ''],
                    ],
                ],
                'basis' => [
                    'label' => 'İddiaların Dayanağı', 'heading' => 'İddialarımızın Dayanağı',
                    'intro' => 'Çevre beyanlarına ilişkin kurala göre her iddianın neyi kapsadığını, nasıl ölçüldüğünü ve belgesini yazıyoruz. “Doğa dostu”, “yeşil” gibi genel ifadeler kullanmıyoruz.',
                    'button' => 'Belgeleri E-postayla İste', 'always' => true,
                    'names' => ['title' => 'İddia', 'text' => 'Kapsam', 'extra' => 'Yöntem', 'note' => 'Belge'], 'required' => ['extra', 'note'],
                    'fields' => ['title', 'text', 'extra', 'note'], 'rows' => [
                        ['Dolumla :packaging Daha Az Ambalaj', 'Ambalaj aşaması; 250 ml dolum ile yeni şişe karşılaştırması', 'Ambalaj ağırlığı (g), 2026 üretim partileri', 'İç ölçüm raporu, Kasım 2026'],
                        [':recycled Geri Dönüştürülmüş Karton', 'Kargo kutusu', 'Tedarikçi beyanı', 'Tedarikçi sertifikası (FSC Recycled)'],
                        ['Plastik Dolgu Yok', 'Kargo dolgusu', 'Malzeme listesi', 'Satın alma kayıtları'],
                    ],
                ],
                'band' => self::band('Dolum Aboneliği', 'Dolumunuz seçtiğiniz aralıkla, :percent indirimle ve ücretsiz kargoyla gelir. İstediğiniz an erteleyin ya da durdurun.', 'Abone Ol'),
            ],
        ];
    }

    private static function ingredients(): array
    {
        return [
            'title' => 'Malzemelerimiz ve Güvenlik',
            'description' => 'Soya ve hindistan cevizi mumu, kurşunsuz pamuk fitil, IFRA uyumlu kokular; alerjenler ve güvenli kullanım.',
            'lead' => 'Ne kullandığımızı, ne kullanmadığımızı ve ürünlerimizi güvenle nasıl kullanacağınızı açıkça yazıyoruz.',
            'tokens' => [],
            'sections' => [
                'what' => ['label' => 'İçinde Ne Var, Ne Yok', 'heading' => 'İçinde Ne Var, Ne Yok', 'intro' => 'Bir mumda yanan her şey, soluduğunuz havaya karışır. Bu yüzden listeyi iki yönlü tutuyoruz.'],
                'yes' => ['label' => 'Kullandıklarımız', 'heading' => 'Kullandıklarımız', 'always' => true, 'fields' => self::PAIR, 'rows' => [
                    ['Soya ve hindistan cevizi mumu', 'Bitkisel; düşük sıcaklıkta erir, kokuyu eşit yayar.'],
                    ['Kurşunsuz pamuk fitil', 'İşlenmemiş pamuk; her kap boyutu için ayrı denenir.'],
                    ['IFRA uyumlu koku yağları', 'Her bileşen, ürün türüne göre izin verilen oranın altında.'],
                    ['Geri dönüştürülebilir cam', 'Mum bitince yıkanıp yeniden kullanılır.'],
                ]],
                'no' => ['label' => 'Kullanmadıklarımız', 'help' => 'Ayarlar › Şirket Bilgileri › Ürün Beyanları’nda işaretlediğiniz beyan (Vegan, Ftalatsız) buraya kendiliğinden eklenir.', 'heading' => 'Kullanmadıklarımız', 'always' => true, 'fields' => self::PAIR, 'rows' => [
                    ['Parafin', 'Petrol türevi mum kullanmıyoruz.'],
                    ['Metal çekirdekli fitil', 'Kurşun ya da çinko çekirdekli fitil kullanmıyoruz.'],
                    ['Yapay boya ve sim', 'Mumun rengi, mumun ve kokunun kendi rengidir.'],
                ]],
                'candle' => [
                    'label' => 'Bir Mumun İçinde', 'heading' => 'Bir Mumun İçinde',
                    'intro' => 'Mumlarımız soya ve hindistan cevizi mumunun karışımıdır. Bitkisel mum daha düşük sıcaklıkta erir; koku daha eşit yayılır ve kap kenarında daha az kalıntı bırakır.',
                    'names' => self::FIGURE, 'optional' => ['text'], 'fields' => self::ICON, 'rows' => [
                        ['leaf', 'Mum Karışımı', 'Soya ve hindistan cevizi'],
                        ['flame', 'Fitil', 'Kurşunsuz pamuk'],
                        ['percent', 'Koku Oranı', 'Mumda %10, difüzörde %20'],
                        ['shield', 'Koku Yağları', 'IFRA standartlarına uygun'],
                        ['store', 'Üretim', 'İstanbul, küçük partiler'],
                        ['refresh', 'Kap', 'Geri dönüştürülebilir cam'],
                    ],
                ],
                'candle_more' => ['label' => 'Bir Mumun İçinde: İkinci Paragraf', 'intro' => 'Koku yağlarımız Uluslararası Koku Derneğinin (IFRA) güncel standartlarına uygundur. Fitilleri her boyut için ayrı ayrı deneriz: kabın kenarına kadar eşit eriyen, is yapmayan fitil.'],
                'allergens' => ['label' => 'Alerjenler', 'help' => 'Liste Ürünler’den gelir: her ürünün Alerjenler alanı. Alanı boş olan kokulu ürün “Ürünün etiketinde yazar.” notuyla görünür.', 'heading' => 'Alerjenler', 'intro' => 'Koku bileşenlerinden, etikette belirtilmesi gerekenler. Hassasiyetiniz varsa ürünü havalandırılan bir odada kullanın.', 'always' => true],
                'safe' => ['label' => 'Güvenli Kullanım', 'heading' => 'Güvenli Kullanım', 'always' => true, 'fields' => self::ICON, 'rows' => [
                    ['candle-unattended', 'Gözetimsiz Bırakmayın', 'Odadan çıkarken mumu ve tütsüyü söndürün.'],
                    ['child', 'Çocuklardan Uzak Tutun', 'Evcil hayvanların da ulaşamayacağı bir yerde yakın.'],
                    ['paw', 'Kuşlu Odada Yakmayın', 'Kuşların solunum yolları dumana ve kokuya çok hassastır.'],
                    ['pregnant', 'Hamilelikte Hafif Kullanın', 'Odayı havalandırın, kısa süre yakın; koku rahatsız ederse söndürün ve doktorunuza danışın.'],
                    ['lungs', 'Astım ve Koku Hassasiyeti', 'Solunum hassasiyeti olan birinin bulunduğu odada yakmayın; önce kısa süreyle deneyin.'],
                    ['wind', 'Hava Akımından Uzak', 'Pencere, klima ve vantilatör alevi büyütür, is yapar.'],
                    ['distance', 'Araya Mesafe Bırakın', 'Mumların arasında en az 10 cm, perde gibi yanıcı nesnelerle en az 30 cm olsun; düz, ısıya dayanıklı bir yüzey seçin.'],
                    ['hazard-exclamation', 'Yutmayın, Göze Kaçırmayın', 'Difüzör yağı ve oda spreyi yutulursa zararlıdır; yutulursa 114’ü arayın.'],
                ]],
                'certs' => ['label' => 'Belgeler', 'help' => 'Güvenlik Bilgi Formu kartı kendiliğinden eklenir: form yüklüyse bağlantılı, değilse “hazırlanıyor”. Vegan ve Ftalatsız beyanları Ayarlar › Şirket Bilgileri’nden gelir.', 'heading' => 'Belgeler', 'intro' => 'İddialarımızın dayanağı. Bağlantısı olanlar açık; diğerlerini e-postayla gönderiyoruz.', 'always' => true, 'fields' => self::ICON, 'rows' => [
                    ['verified', 'IFRA Uygunluk Belgesi', 'Her koku yağı için, tedarikçiden; isteğe bağlı gönderilir.'],
                    ['leaf', 'Bitkisel Mum Beyanı', 'Soya ve hindistan cevizi mumu, tedarikçi beyanı.'],
                ]],
                'sheets' => ['always' => true, 'label' => 'Kapanış Bandı: Form Yüklüyken', 'heading' => 'Güvenlik Bilgi Formları', 'intro' => 'Hazır olan formlar Ürün Güvenliği sayfasında. IFRA uygunluk belgesini e-postayla gönderiyoruz; ürün adını yazmanız yeterli.', 'button' => 'Belge İste'],
                'sheets_none' => ['always' => true, 'label' => 'Kapanış Bandı: Form Yokken', 'heading' => 'Güvenlik Bilgi Formları', 'intro' => 'Formlar hazırlanıyor; tamamlananları Ürün Güvenliği sayfasında yayınlayacağız. IFRA uygunluk belgesini e-postayla gönderiyoruz; ürün adını yazmanız yeterli.', 'button' => 'Belge İste'],
            ],
        ];
    }

    private static function about(): array
    {
        return [
            'title' => 'Hakkımızda',
            'description' => 'İstanbul’da küçük partilerle üretilen mum, tütsü ve oda kokuları: hikâyemiz, üretimimiz ve ekibimiz.',
            'lead' => ':year:year_suffix İstanbul’da küçük bir atölyede başladık. Amacımız basit: evde yavaşlamaya yardım eden, temiz yanan ve uzun süre kalan kokular üretmek.',
            'tokens' => [
                'year' => 'Kuruluş yılı', 'year_suffix' => 'Kuruluş yılının eki', 'founding' => 'Kuruluş yılı ve ilçe',
                'team' => 'Ekipteki kişi sayısı', 'people' => 'Ekip büyüklüğü (“5 kişi”)', 'notes' => 'Koku notası sayısı',
                'time' => 'Aynı gün kargo için son saat', 'time_suffix' => 'O saatin eki',
            ],
            'sections' => [
                'story' => ['label' => 'Hikâyemiz', 'heading' => 'Hikâyemiz', 'intro' => ':year yılının başında Kadıköy’de, eski bir matbaanın arka odasında ilk mumu döktük. Aradığımız şey basitti: temiz yanan, odayı boğmadan dolduran ve söndürdükten sonra da hafifçe kalan bir koku.'],
                'story_more' => ['label' => 'Hikâyemiz: İkinci Paragraf', 'intro' => 'Bugün :team kişiyiz ve hâlâ aynı odadayız. Her kokuyu aylarca deniyor, her partiyi elle döküyor ve her partiden bir mumu test için yakıyoruz. Büyük stoklar tutmuyoruz; mumlarınız rafta beklemeden, haftalık küçük partilerden gelir.'],
                'facts' => ['label' => 'Kısa Bilgiler', 'names' => self::FIGURE, 'optional' => ['text'], 'fields' => self::PAIR, 'rows' => [
                    ['Kuruluş', ':founding'],
                    ['Ekip', ':people'],
                    ['Koku Notası', ':notes'],
                    ['Üretim', 'Haftalık küçük partiler'],
                ]],
                'quote' => ['label' => 'Kurucunun Sözü', 'help' => 'Sözün altındaki ad, İçerik › Yazarlar’daki ekibin ilk kişisidir. Ekip yoksa bölüm görünmez.', 'intro' => 'Bir kokuyu satışa çıkarmadan önce kendi evimizde en az bir ay yakıyoruz. Bizi memnun etmeyen bir mum, sizin evinize de girmez.'],
                'steps' => ['label' => 'Bir Mum Nasıl Yapılır?', 'heading' => 'Bir Mum Nasıl Yapılır?', 'intro' => 'Bir kokunun fikirden kapınıza gelmesi aylar sürer; acele ettiğimiz tek adım kargo.', 'fields' => self::PAIR, 'rows' => [
                    ['Koku Tasarımı', '3–6 ay deneme; her formül evde en az bir ay yakılır.'],
                    ['Elle Döküm', 'Soya ve hindistan cevizi mumu, haftalık küçük partiler.'],
                    ['Dinlendirme', 'İki hafta beklenir; koku mumla bütünleşir.'],
                    ['Test Yakışı', 'Her partiden bir mum yakılır; alev, is ve koku yayılımı ölçülür.'],
                    ['Paket ve Kargo', 'Saat :time:time_suffix kadar verilen sipariş aynı gün yola çıkar.'],
                ]],
                'values' => ['label' => 'Neye İnanıyoruz?', 'heading' => 'Neye İnanıyoruz?', 'fields' => self::ICON, 'rows' => [
                    ['leaf', 'Bitkisel Mum', 'Soya ve hindistan cevizi mumu; parafin kullanmıyoruz.'],
                    ['drop', 'IFRA Uyumlu Kokular', 'Her koku yağının tedarikçi uygunluk belgesi elimizde.'],
                    ['refresh', 'Dolum ve Geri Dönüşüm', 'Cam kaplar yeniden kullanılır, difüzörlerin dolumu vardır.'],
                    ['store', 'Küçük Partiler', 'Stok değil sipariş; mumlarınız rafta bayatlamaz.'],
                ]],
                'team' => ['label' => 'Atölye Ekibi', 'help' => 'Kişiler İçerik › Yazarlar’daki ekip listesinden gelir. Ekip yoksa bölüm görünmez.', 'heading' => 'Atölye Ekibi', 'intro' => 'Sorularınıza yanıt veren, mumlarınızı döken ve paketleyen kişiler.'],
                'certs' => ['label' => 'Belgeler ve Kayıtlar', 'heading' => 'Belgeler ve Kayıtlar', 'fields' => ['icon', 'title', 'text', 'link'], 'rows' => [
                    ['shield', 'ETBİS’e Kayıtlı', 'Ticaret Bakanlığı Elektronik Ticaret Bilgi Sistemi; kayıt karekodu sayfanın altında.', ''],
                    ['lock', '3D Secure ile Ödeme', 'Kart bilgileriniz bankanızda doğrulanır; bizde saklanmaz.', ''],
                    ['leaf', 'IFRA Standartlarına Uygun Kokular', 'Her koku yağı için tedarikçinin uygunluk belgesi.', 'product-safety'],
                    ['paw', 'Hayvanlar Üzerinde Test Edilmez', 'Ürünlerde ve hammaddelerde.', ''],
                    ['award', 'Güvenlik Bilgi Formları', 'Ürün Güvenliği sayfasında yayınlanır; hazır olmayanlar “hazırlanıyor” görünür.', 'product-safety'],
                ]],
                'company' => ['label' => 'Şirket Bilgileri', 'help' => 'Unvan, MERSİS, vergi, adres, KEP, telefon ve e-posta Ayarlar › Şirket Bilgileri’nden gelir; burada yalnız başlık yazılır.', 'heading' => 'Şirket Bilgileri', 'always' => true],
                'more' => ['label' => 'Daha Fazlası', 'heading' => 'Daha Fazlası', 'optional' => ['link'], 'fields' => ['title', 'link'], 'rows' => [
                    ['Malzemelerimiz ve Güvenlik', 'ingredients'],
                    ['Sürdürülebilirlik ve Dolum', 'sustainability'],
                    ['Basın', 'press'],
                    ['Kariyer', 'careers'],
                    ['Satış Noktaları', 'stockists'],
                ]],
                'band' => self::band('Atölyemizi Görmek İster misiniz?', 'Ziyaretler randevuyla; mum dökümünü izleyebilir, yeni kokuları ilk siz deneyebilirsiniz.', 'Randevu İste'),
            ],
        ];
    }

    private static function press(): array
    {
        return [
            'title' => 'Basın',
            'description' => 'Basın iletişimi, basın kiti (logo, ürün ve atölye görselleri) ve hakkımızda yazılanlar.',
            'lead' => 'Haber, röportaj ve görsel talepleriniz için. Basın kitinde logo, ürün ve atölye görselleri var; ürün örneği için bize yazın.',
            'tokens' => [
                'legal' => 'Unvan', 'address' => 'Adres', 'year' => 'Kuruluş yılı', 'collections' => 'Koleksiyon sayısı',
                'families' => 'Koku sayısı', 'sizes' => 'Ürün çeşidi sayısı', 'brand' => 'Marka adı',
            ],
            'settings' => ['press_sets'],
            'sections' => [
                'hero' => self::hero('Basın İletişimi'),
                'facts' => ['label' => 'Kısaca Biz', 'heading' => 'Kısaca Biz', 'fields' => self::PAIR, 'names' => self::FIGURE, 'optional' => ['text'], 'rows' => [
                    ['Unvan', ':legal'],
                    ['Merkez', ':address'],
                    ['Ürünler', 'Kokulu mum, oda spreyi, çubuklu difüzör, tütsü, hediye seti'],
                    ['Üretim', 'İstanbul’daki atölyede, küçük partilerle'],
                ]],
                'numbers' => ['label' => 'Rakamlar', 'fields' => self::PAIR, 'names' => self::FIGURE, 'optional' => ['text'], 'rows' => [
                    ['Kuruluş', ':year'],
                    ['Koleksiyon', ':collections'],
                    ['Kokular', ':families'],
                    ['Ürün Çeşidi', ':sizes'],
                ]],
                'kit' => ['label' => 'Basın Kiti', 'help' => 'Logo ve uygulama ikonu kartları kendiliğinden gelir. Görsel setleri yukarıdaki “Basın Kiti Görsel Setleri” bölümündendir.', 'heading' => 'Basın Kiti', 'intro' => 'Görselleri haber ve yazılarınızda serbestçe kullanabilirsiniz; ticari kullanım için izin isteyin.'],
                'news' => ['label' => 'Hakkımızda Yazılanlar', 'help' => 'Yalnız gerçekten yayımlanmış haberleri ekleyin. Satır yokken bölüm sayfada görünmez.', 'heading' => 'Hakkımızda Yazılanlar', 'names' => ['title' => 'Alıntı', 'text' => 'Yayın', 'extra' => 'Yazının Adı ve Tarihi'], 'fields' => ['title', 'text', 'extra'], 'rows' => []],
                'contact' => ['label' => 'Basın İletişimi', 'heading' => 'Basın İletişimi', 'intro' => 'Haber, röportaj, görsel ve ürün örneği talepleriniz için. Hafta içi 1 iş günü içinde dönüyoruz.', 'button' => 'E-posta Gönder', 'always' => true],
                'logo' => ['label' => 'Logo Kullanımı', 'heading' => 'Logo Kullanımı', 'fields' => self::ICON, 'rows' => [
                    ['check', 'Kendi Renginde', 'Logoyu siyah ya da beyaz kullanın; zemine göre seçin.'],
                    ['ruler', 'Çevresinde Boşluk', 'Logonun çevresinde en az harf yüksekliği kadar boşluk bırakın.'],
                    ['close', 'Değiştirmeyin', 'Logoyu döndürmeyin, gölge ya da efekt eklemeyin, oranını bozmayın.'],
                    ['image', 'Görsellerde Kaynak', 'Ürün ve atölye görsellerinde “Fotoğraf: :brand” yazın.'],
                ]],
            ],
        ];
    }

    private static function careHub(): array
    {
        return [
            'title' => 'Bakım Rehberi',
            'description' => 'Kokulu mum, difüzör, oda spreyi ve tütsü bakımı: ilk yakış, fitil, çubuk çevirme, sorunlar ve güvenlik.',
            'lead' => 'Mumdan, difüzörden, spreyden ve tütsüden en iyi kokuyu en uzun süre almanız için kısa ve uygulanabilir adımlar.',
            'tokens' => ['points' => 'Kap başına puan', '<0>' => 'Ürün Güvenliği bağlantısının başı ve sonu (</0>)'],
            'settings' => ['care_articles'],
            'sections' => [
                'pick' => ['label' => 'Ürün Seçimi', 'heading' => 'Hangi Ürün İçin?'],
                'mum' => ['label' => 'Kokulu Mum: Tanıtım', 'heading' => 'Kokulu Mum', 'intro' => 'Doğru ilk yakış mumun ömrünü belirler; sonrası fitil bakımı.', 'button' => 'İlk yakış, fitil ve yakma süresi.', 'names' => ['button' => 'Seçim Kartındaki Cümle']],
                'mum_facts' => ['label' => 'Kokulu Mum: Bilgiler', 'fields' => self::PAIR, 'names' => self::FIGURE, 'rows' => [
                    ['Yanma Süresi', 'Yaklaşık 45 saat (220 g)'],
                    ['Bir Yakış', '2–4 saat'],
                    ['Fitil Boyu', '5 mm'],
                ]],
                'mum_steps' => ['label' => 'Kokulu Mum: Adımlar', 'heading' => 'Adım Adım', 'fields' => self::PAIR, 'rows' => [
                    ['İlk Yakışta 2 Saat', 'Yüzey kabın kenarına kadar erisin; mum tünel yapmaz.'],
                    ['Fitili 5 mm Kesin', 'Her yakıştan önce; is ve titrek alev olmaz.'],
                    ['En Fazla 4 Saat', 'Uzun yakışta fitil mantar yapar, kap ısınır.'],
                    ['1 cm Kalınca Bırakın', 'Kabı temizleyip yeniden kullanın ya da bize gönderin.'],
                ]],
                'mum_problems' => ['label' => 'Kokulu Mum: Sorunlar', 'heading' => 'Sorun mu Var?', 'fields' => ['title', 'text', 'extra'], 'names' => ['title' => 'Sorun', 'text' => 'Neden', 'extra' => 'Çözüm'], 'required' => ['extra'], 'rows' => [
                    ['Mum Tünel Yapıyor', 'İlk yakış kısa tutulmuş.', 'Kabın ağzını folyoyla sarıp bir saat yakın; kenardaki mum erir.'],
                    ['Kap Kararıyor, İs Yapıyor', 'Fitil uzun ya da cereyan var.', 'Fitili 5 mm kesin, mumu cereyandan uzak yakın.'],
                    ['Alev Çok Küçük', 'Fitil mumun içinde boğuluyor.', 'Söndürüp fazla mumu kâğıt havluyla alın, yeniden yakın.'],
                ]],
                'difuzor' => ['label' => 'Çubuklu Difüzör: Tanıtım', 'heading' => 'Çubuklu Difüzör', 'intro' => 'Ateşsiz ve sürekli; kokuyu çubukları çevirerek ayarlarsınız.', 'button' => 'Çubuk çevirme, yer seçimi ve dolum.', 'names' => ['button' => 'Seçim Kartındaki Cümle']],
                'difuzor_facts' => ['label' => 'Çubuklu Difüzör: Bilgiler', 'fields' => self::PAIR, 'names' => self::FIGURE, 'rows' => [
                    ['Kokma Süresi', '4–5 hafta (100 ml)'],
                    ['Çubuk Çevirme', 'Haftada bir'],
                    ['Dolum', '250 ml, yeni çubuklarla'],
                ]],
                'difuzor_steps' => ['label' => 'Çubuklu Difüzör: Adımlar', 'heading' => 'Adım Adım', 'fields' => self::PAIR, 'rows' => [
                    ['Çubukları Çevirin', 'İlk gün bir kez, sonra haftada bir; koku tazelenir.'],
                    ['Isıdan Uzak Tutun', 'Güneş ve kalorifer peteği sıvıyı hızlı buharlaştırır.'],
                    ['Dolumla Yeni Çubuk', 'Eski çubuk kokuyu iyi taşımaz; dolum yeni çubukla gelir.'],
                ]],
                'difuzor_problems' => ['label' => 'Çubuklu Difüzör: Sorunlar', 'heading' => 'Sorun mu Var?', 'fields' => ['title', 'text', 'extra'], 'names' => ['title' => 'Sorun', 'text' => 'Neden', 'extra' => 'Çözüm'], 'required' => ['extra'], 'rows' => [
                    ['Difüzörün Kokusu Azaldı', 'Çubuklar doydu.', 'Çubukları ters çevirin; dolumda yenileri gelir.'],
                    ['Sıvı Çabuk Bitiyor', 'Güneş alan ya da peteğe yakın bir yerde.', 'Gölge ve serin bir yere alın; çubuk sayısını azaltın.'],
                ]],
                'sprey' => ['label' => 'Oda Spreyi: Tanıtım', 'heading' => 'Oda Spreyi', 'intro' => 'Anında etki; misafirden önce ya da odayı tazelemek için.', 'button' => 'Doğru mesafe ve kumaş uyarısı.', 'names' => ['button' => 'Seçim Kartındaki Cümle']],
                'sprey_facts' => ['label' => 'Oda Spreyi: Bilgiler', 'fields' => self::PAIR, 'names' => self::FIGURE, 'rows' => [
                    ['Sıkım', 'Yaklaşık 700 (100 ml)'],
                    ['Mesafe', 'En az 30 cm'],
                    ['Açıldıktan Sonra', '12 ay'],
                ]],
                'sprey_steps' => ['label' => 'Oda Spreyi: Adımlar', 'heading' => 'Adım Adım', 'fields' => self::PAIR, 'rows' => [
                    ['Havaya Sıkın', 'Yüzünüzden uzağa, iki üç kez.'],
                    ['Kumaşa Sıkmayın', 'Kumaş ve ahşapta leke bırakabilir.'],
                    ['12 Ayda Kullanın', 'Açıldıktan sonra koku zamanla yumuşar.'],
                ]],
                'sprey_problems' => ['label' => 'Oda Spreyi: Sorunlar', 'heading' => 'Sorun mu Var?', 'fields' => ['title', 'text', 'extra'], 'names' => ['title' => 'Sorun', 'text' => 'Neden', 'extra' => 'Çözüm'], 'required' => ['extra'], 'rows' => [
                    ['Sprey Leke Bıraktı', 'Kumaşa yakın sıkıldı.', 'Havaya, en az 30 cm uzaktan sıkın.'],
                    ['Koku Çabuk Kayboluyor', 'Pencere ya da kapı açık, hava akımı var.', 'Kapıyı kapatıp iki üç kez sıkın; on dakika bekleyin.'],
                ]],
                'tutsu' => ['label' => 'Tütsü: Tanıtım', 'heading' => 'Tütsü', 'intro' => 'Kısa ve yoğun bir ritüel; tütsülük ve havalandırma şart.', 'button' => 'Yakma, tütsülük ve kül.', 'names' => ['button' => 'Seçim Kartındaki Cümle']],
                'tutsu_facts' => ['label' => 'Tütsü: Bilgiler', 'fields' => self::PAIR, 'names' => self::FIGURE, 'rows' => [
                    ['Bir Çubuk', 'Yaklaşık 30 dakika'],
                    ['Yakma', '10 saniye'],
                    ['Sonrası', 'Odayı havalandırın'],
                ]],
                'tutsu_steps' => ['label' => 'Tütsü: Adımlar', 'heading' => 'Adım Adım', 'fields' => self::PAIR, 'rows' => [
                    ['10 Saniye Yakın', 'Alevi üfleyerek söndürün; duman yükselsin.'],
                    ['Tütsülükte Kullanın', 'Isıya dayanıklı tabanda, havalandırılan odada.'],
                    ['Külü Soğuyunca Atın', 'Sıcak kül çöpte kıvılcım yapabilir.'],
                ]],
                'tutsu_problems' => ['label' => 'Tütsü: Sorunlar', 'heading' => 'Sorun mu Var?', 'fields' => ['title', 'text', 'extra'], 'names' => ['title' => 'Sorun', 'text' => 'Neden', 'extra' => 'Çözüm'], 'required' => ['extra'], 'rows' => [
                    ['Tütsü Kendiliğinden Sönüyor', 'Uç yeterince kızarmadan alev söndürülmüş.', 'Ucu 10 saniye yakın; alevi üfleyin, uç kor olarak kalsın.'],
                    ['Duman Çok Yoğun', 'Oda küçük ya da kapalı.', 'Kapıyı aralık bırakın; çubuğu cereyandan uzak tutun.'],
                ]],
                'safety' => ['label' => 'Güvenli Kullanım', 'heading' => 'Güvenli Kullanım', 'intro' => 'Ürüne özel uyarılar etiketinde ve ürün sayfasında yazar. <0>Ürün Güvenliği</0>', 'fields' => self::ICON, 'rows' => [
                    ['candle-unattended', 'Gözetimsiz Bırakmayın', 'Odadan çıkarken mumu ve tütsüyü söndürün.'],
                    ['child', 'Çocuklardan Uzak', 'Ulaşamayacakları yükseklikte kullanın.'],
                    ['paw', 'Evcil Hayvanlardan Uzak', 'Kuşların olduğu odada mum ve tütsü yakmayın.'],
                    ['wind', 'Havalandırın', 'Küçük odada yaktıktan sonra pencereyi açın.'],
                    ['distance', 'Yanıcıdan Uzak', 'Perde, kitap ve raftan en az 30 cm.'],
                    ['hazard-flame', 'Isıya Dayanıklı Zemin', 'Mumu ve tütsülüğü düz, ısıya dayanıklı yüzeye koyun.'],
                ]],
                'articles' => ['label' => 'Ayrıntılı Yazılar', 'help' => 'Hangi yazıların gösterileceği yukarıdaki “Ayrıntılı Yazılar” seçiminden gelir. Yayımlanmış yazı yoksa bölüm sayfada görünmez.', 'heading' => 'Ayrıntılı Yazılar'],
                'helpful' => ['label' => 'Değerlendirme Sorusu', 'heading' => 'Bu sayfa işinize yaradı mı?'],
                'band' => self::band('Mumunuz ya da Difüzörünüz Bitti mi?', 'Boş kabı ücretsiz kargoyla gönderin, her biri için :points puan kazanın; difüzörünüzü dolumla yenileyin.', 'Dolum Programı'),
            ],
        ];
    }

    private static function careers(): array
    {
        return [
            'title' => 'Kariyer',
            'description' => 'Açık pozisyonlar ve açık başvuru: mum üretimi, müşteri deneyimi, paketleme.',
            'lead' => 'Küçük bir ekibiz; herkes hem kokuya hem müşteriye dokunuyor. Açık pozisyonlarımız aşağıda; uygun pozisyon yoksa açık başvuru yapabilirsiniz.',
            'tokens' => ['hours' => 'Çalışma saatleri', '<0>' => 'Çalışan Adayı Aydınlatma Metni bağlantısının başı ve sonu (</0>)'],
            'settings' => ['careers_jobs'],
            'sections' => [
                'hero' => self::hero('Açık Pozisyonlar'),
                'why' => ['label' => 'Bizimle Çalışmak', 'heading' => 'Bizimle Çalışmak', 'fields' => self::ICON, 'rows' => [
                    ['users', 'Küçük Ekip', 'Herkes ürünün tamamını görür; kararlar masada, birlikte alınır.'],
                    ['flame', 'Atölyede Üretim', 'Her parti elimizden geçer; yeni kokuları birlikte deneriz.'],
                    ['calendar', 'Hafta İçi Mesai', ':hours; yılbaşı dönemi dışında hafta sonu çalışma yok.'],
                    ['gift', 'Her Ay İki Ürün', 'Seçtiğiniz iki ürün sizin; çalışan indirimi tüm siparişlerde.'],
                ]],
                'jobs' => ['label' => 'Açık Pozisyonlar', 'help' => 'Pozisyonlar yukarıdaki “Açık Pozisyonlar” bölümündedir.', 'heading' => 'Açık Pozisyonlar', 'intro' => 'Şu an açık pozisyonumuz yok. Aşağıdan açık başvuru yapabilirsiniz; yeni bir pozisyon açıldığında ilk size döneriz.', 'names' => ['intro' => 'Pozisyon Yokken Yazılan'], 'always' => true],
                'process' => ['label' => 'Başvurudan Sonra', 'heading' => 'Başvurudan Sonra', 'fields' => self::PAIR, 'rows' => [
                    ['Başvuru', 'Özgeçmişiniz ve kısa bir not. Her başvuruya 2 hafta içinde yanıt veririz.'],
                    ['Tanışma Görüşmesi', '30 dakika, görüntülü; ekibi ve işi anlatırız, sizi dinleriz.'],
                    ['Atölye Günü', 'Yarım gün, ücretli; ekiple birlikte çalışırsınız.'],
                    ['Teklif', 'Atölye gününden sonra en geç 1 hafta içinde.'],
                ]],
                'band' => self::band('Açık Başvuru', 'Size uygun bir pozisyon yoksa özgeçmişinizi ve neden bizimle çalışmak istediğinizi yazın; yeni bir pozisyon açıldığında ilk size döneriz.', 'Açık Başvuru Yap'),
                'privacy' => ['label' => 'Kişisel Veri Notu', 'heading' => 'Kişisel Verileriniz', 'intro' => 'Başvurunuzdaki kişisel veriler yalnızca işe alım süreci için işlenir; başvurunuz olumsuz sonuçlanırsa 1 yıl saklanır ve sonra silinir. Ayrıntılar <0>Çalışan Adayı Aydınlatma Metninde</0>.', 'always' => true],
            ],
        ];
    }

    private static function faqPage(): array
    {
        return [
            'title' => 'Sıkça Sorulanlar',
            'description' => 'Kargo, iade, ödeme, puan ve ürünler hakkında sık sorulan sorular ve yanıtları.',
            'lead' => 'Kargo, iade, ödeme, puan ve ürünlerle ilgili en çok sorulanlar. Tüm konular için <0>yardım merkezi</0>.',
            'tokens' => ['hours' => 'Çalışma saatleri', '<0>' => 'Yardım Merkezi bağlantısının başı ve sonu (</0>)'],
            'settings' => ['faq'],
            'sections' => [
                'topics' => ['label' => 'Konu Listesi', 'heading' => 'Konular', 'always' => true],
                'helpful' => ['label' => 'Değerlendirme Sorusu', 'heading' => 'Bu sayfa işinize yaradı mı?'],
                'ask' => ['label' => 'Yanıt Bulamayanlar İçin', 'heading' => 'Yanıt Bulamadınız mı?', 'intro' => 'Ekibimiz hafta içi :hours arası burada.', 'button' => 'Bize Yazın'],
            ],
        ];
    }

    private static function help(): array
    {
        return [
            'title' => 'Yardım Merkezi',
            'description' => 'Sipariş, kargo, iade, ödeme, hesap, hediye kartı ve abonelik hakkında yardım; yasal metinler.',
            'lead' => 'Sorunuzu arayın ya da konuyu seçin. Çoğu işlemi hesabınızdan kendiniz yapabilirsiniz; yapamadığınızda hafta içi 1 iş günü içinde yanıt veriyoruz.',
            'tokens' => [],
            'settings' => ['help_center'],
            'sections' => [
                'search' => ['label' => 'Arama Kutusu', 'heading' => 'Örnek: iade kodu, fatura, taksit', 'button' => 'Ara', 'names' => ['heading' => 'Kutudaki Örnek Yazı'], 'always' => true],
                'quick' => ['label' => 'Hızlı Kartlar', 'help' => 'Kartlar yukarıdaki “Yardım Merkezi” bölümündedir.'],
                'topics' => ['label' => 'Konular', 'help' => 'Konular ve bağlantıları yukarıdaki “Yardım Merkezi” bölümündedir.', 'heading' => 'Konular'],
                'questions' => ['label' => 'En Çok Sorulanlar', 'help' => 'Sorular İçerik › Sıkça Sorulan Sorular’daki ilk gruptan gelir.', 'heading' => 'En Çok Sorulanlar', 'button' => 'Tüm Sorular'],
                'reach' => ['label' => 'İletişim Kanalları', 'heading' => 'Bize Ulaşın'],
                'legal' => ['label' => 'Yasal Metinler', 'heading' => 'Yasal Metinler', 'always' => true],
            ],
        ];
    }

    private static function loyalty(): array
    {
        return [
            'title' => 'Puan Programı',
            'description' => 'Her alışverişte puan: 100 puan :value; :silver seviyede ücretsiz kargo, :gold seviyede erken erişim.',
            'lead' => 'Her alışverişte puan kazanın; 100 puan :value. Üyelik ücretsizdir, puanlar :months ay geçerlidir.',
            'tokens' => [
                'value' => '100 puanın karşılığı', 'silver' => 'İkinci seviyenin adı', 'gold' => 'Üçüncü seviyenin adı', 'months' => 'Puanın ömrü (ay)',
                'min' => 'En düşük puan oranı', 'max' => 'En yüksek puan oranı', 'least' => 'En az kullanılacak puan', 'most' => 'En çok kullanım sınırı',
                'days' => 'İade süresi (gün)', 'notice' => 'Süre dolmadan önceki uyarı (gün)', 'grace' => 'İadeyle dönen puanın ek süresi (gün)',
                'window' => 'Seviye hesabının süresi (ay)', 'points' => 'Hoş geldin puanı', 'shopping' => 'Seviyelere göre alışveriş puanı', 'birthday' => 'Seviyelere göre doğum günü puanı',
                'referral' => 'Davet puanı', 'referral_cap' => 'Yılda en çok davet', 'container' => 'Kap başına puan',
                'review' => 'Değerlendirme puanı', 'photo' => 'Fotoğraflı değerlendirme puanı', 'review_cap' => 'Ayda en çok değerlendirme',
                'before' => 'Sürenin dolmasından önceki ay', 'exact' => 'Örnekteki küsuratlı puan', 'earned' => 'Örnekte kazanılan puan',
            ],
            'sections' => [
                'hero' => self::hero('Ücretsiz Üye Ol'),
                'tiles' => self::tiles([
                    ['100 Puan', ':value'],
                    ["Her 10\u{00A0}TL’ye", ':min–:max puan'],
                    ['Puanların Süresi', ':months ay'],
                    ['En Az Kullanım', ':least puan'],
                ]),
                'earn' => [
                    'label' => 'Puan Kazanma Yolları',
                    'heading' => 'Nasıl Kazanılır?',
                    'intro' => 'Alışveriş puanı önce bekler; :days günlük iade süresi bitince kullanılabilir olur.',
                    'fields' => ['title', 'text', 'extra'],
                    'names' => ['title' => 'Nasıl?', 'text' => 'Kaç Puan?', 'extra' => 'Ne Zaman Kullanılır?'],
                    'rows' => [
                        ['Alışveriş', ':shopping', 'Sipariş kesinleşince: teslimden :days gün sonra'],
                        ['Hoş Geldin', ':points puan', 'İlk siparişiniz kesinleşince'],
                        ['Doğum Günü', ':birthday', 'Doğum gününüzde, hemen'],
                        ['Arkadaş Daveti', 'Her arkadaş için :referral puan, yılda en çok :referral_cap arkadaş', 'Arkadaşınızın ilk siparişi kesinleşince'],
                        ['Boş Kap', 'Kap başına :container puan', 'Kaplar atölyeye ulaşıp kontrol edilince'],
                        ['Değerlendirme', 'Yayınlanan her değerlendirme için :review puan, fotoğraflıysa :photo puan; ayda en çok :review_cap değerlendirme', 'Değerlendirme yayınlanınca'],
                    ],
                ],
                'calc' => ['label' => 'Puan Hesabı', 'heading' => 'Puan Nasıl Hesaplanır?', 'fields' => self::ICON, 'rows' => [
                    ['wallet', 'Ödediğiniz Ürün Tutarı', 'Kupon ve puanla ödenen kısım düşülür; kargo ve hediye paketi eklenmez.'],
                    ['percent', 'Küsurat Atılır', 'Puan sipariş başına tam sayıdır; :exact puan :earned puan olur.'],
                    ['award', 'Sipariş Günündeki Seviye', 'Seviyeniz siparişten sonra yükselse de o siparişin oranı değişmez.'],
                ]],
                'yes' => ['label' => 'Puan Kazandıranlar', 'heading' => 'Puan Kazandırır', 'always' => true, 'fields' => self::PAIR, 'rows' => [
                    ['Ürün Tutarı', 'İndirimli ürünler ve setler dâhil.'],
                    ['Abonelik Gönderileri', 'Her gönderi ayrı bir sipariştir.'],
                    ['Hediye Kartıyla Ödenen Tutar', 'Kart nakit gibi sayılır.'],
                ]],
                'no' => ['label' => 'Puan Kazandırmayanlar', 'heading' => 'Puan Kazandırmaz', 'always' => true, 'fields' => self::PAIR, 'rows' => [
                    ['Kargo ve Hediye Paketi', 'Hizmet bedelleridir.'],
                    ['Hediye Kartı Alımı', 'Puan, kartla alışveriş yapıldığında kazanılır.'],
                    ['Puanla Ödenen Tutar', 'Puan, puan kazandırmaz.'],
                    ['Toptan ve Kurumsal Siparişler', 'Ayrı fiyat listesiyle satılır.'],
                ]],
                'life' => ['label' => 'Puanın Yolculuğu', 'heading' => 'Bir Puanın Yolculuğu', 'intro' => 'Her kazanım kendi tarihinden itibaren sayılır; harcarken en eski puan önce kullanılır.', 'fields' => self::PAIR, 'rows' => [
                    ['Sipariş Verildi', 'Puan hesaplanır, hesabınızda “bekliyor” görünür.'],
                    ['Teslim Edildi', ':days günlük iade süresi başlar.'],
                    ['Sipariş Kesinleşti', 'Puan kullanılabilir olur; tutar son :window ay harcamanıza eklenir.'],
                    [':before. Ay', 'Süresi dolacak puanlar için :notice gün önce e-posta.'],
                    [':months. Ay', 'Kullanılmayan puanın süresi dolar.'],
                ]],
                'tiers' => ['label' => 'Üyelik Seviyeleri', 'heading' => 'Üyelik Seviyeleri', 'intro' => 'Seviye, son :window ayda kesinleşen siparişlerinizin ürün tutarıyla belirlenir. Sınırı geçtiğiniz gün seviyeniz yükselir ve ertesi yılın 31 Aralık’ına kadar geçerli kalır.'],
                'spend' => ['label' => 'Puan Harcama Adımları', 'heading' => 'Puan Nasıl Harcanır?', 'fields' => self::PAIR, 'rows' => [
                    ['Sepete Ekleyin', 'Puanlar her üründe geçerli; indirimli ürünler dâhil.'],
                    ['“Bu Siparişte Kullan”ı İşaretleyin', 'Sepette ya da ödeme adımında; indirim hemen tutara yansır.'],
                    ['Kalan Puan Durur', 'Kullanmadığınız puanlar süresi dolana kadar hesabınızda kalır.'],
                ]],
                'limits' => ['label' => 'Puan Harcama Sınırları', 'fields' => self::PAIR, 'names' => self::FIGURE, 'rows' => [
                    ['En Az', ':least puan'],
                    ['En Çok', ':most'],
                    ['Birlikte', 'Kupon ve hediye kartıyla'],
                    ['Sıra', 'En eski puan önce'],
                ]],
                'returns' => ['label' => 'İade ve İptal', 'heading' => 'İade ve İptalde Puan', 'fields' => self::ICON, 'rows' => [
                    ['close', 'Sipariş İptali', 'Harcadığınız puanların tamamı geri döner; bekleyen puan silinir.'],
                    ['return', 'Ürün İadesi', 'İade edilen ürünün bekleyen puanı düşer; o ürüne harcadığınız puanın payı geri döner.'],
                    ['clock', 'Süresi Geçmiş Puan', 'Geri dönen puan eski süresiyle döner; süresi geçmişse ya da :grace günden az kaldıysa iadeden itibaren :grace gün geçerli olur.'],
                    ['award', 'Seviye Harcaması', 'İade edilen tutar son :window ay harcamanızdan düşer; seviyeniz yıl içinde bu yüzden düşmez.'],
                ]],
                'faq' => self::faq([
                    ['Hesap açmadan verdiğim sipariş puan kazandırır mı?', 'Evet; ilk siparişinizle hesabınız kendiliğinden açılır ve puan bu hesaba yazılır. E-postanıza gelen bağlantıdan şifrenizi belirleyince puanlarınızı görürsünüz.'],
                    ['Puanların süresi doluyor mu?', 'Evet; her kazanım kendi tarihinden :months ay sonra sona erer. Süresi dolmadan :notice gün önce e-postayla hatırlatırız.'],
                    ['Seviyem düşer mi?', 'Yıl içinde düşmez. Seviyenizin süresi bittiğinde, 1 Ocak’ta son :window ay harcamanıza göre yeniden belirlenir; sınırın altında kaldıysanız uygun seviyeye geçersiniz. Puanlarınız silinmez.'],
                    ['Puanları nakde çevirebilir ya da devredebilir miyim?', 'Hayır; puanlar yalnız sizin hesabınızdaki alışverişte kullanılır.'],
                    ['Hesabımı silersem puanlarım ne olur?', 'Hesapla birlikte silinir ve geri getirilemez; silmeden önce kullanmanızı öneririz.'],
                    ['Program koşulları değişirse?', 'Değişikliği en az 30 gün önce e-postayla ve bu sayfada duyururuz; kazandığınız puanlar korunur.'],
                ]),
                'band' => self::band('Puanlarınız İlk Siparişte Başlasın', 'Üyelik ücretsiz; ilk siparişiniz kesinleşince :points puan hoş geldin hediyesi.', 'Ücretsiz Üye Ol'),
            ],
        ];
    }

    private static function giftWrapping(): array
    {
        $names = ['intro' => 'Açıklama', 'title' => 'Madde'];

        return [
            'title' => 'Hediye Paketleme',
            'description' => 'Her siparişte ücretsiz hediye paketi ve not kartı; fiyatsız gönderim, ahşap kutu seçeneği.',
            'lead' => 'Her siparişte ücretsiz hediye paketi ve not kartı. Paketin içine fiyat ve fatura konmaz; hediyeyi doğrudan alıcıya gönderebilirsiniz.',
            'tokens' => ['chars' => 'Not kartının harf sınırı', 'days' => 'Hediye değişim süresi (gün)', 'season_answer' => 'Teslim günü yanıtı (mevsime göre kendiliğinden yazılır)'],
            'sections' => [
                'options' => ['label' => 'Paket Seçenekleri', 'heading' => 'Paket Seçenekleri', 'intro' => 'Paketi sepette seçersiniz; her ürün için ayrı paket isteyebilirsiniz.'],
                'standard' => ['label' => 'Kart: Standart Paket', 'heading' => 'Standart Hediye Paketi', 'intro' => 'Her siparişte seçebileceğiniz kraft kutu.', 'names' => $names, 'fields' => ['title'], 'rows' => [
                    ['Kraft kutu ve pamuk kurdele'], ['Basılı not kartı'], ['Fiyatsız irsaliye'],
                ]],
                'wooden' => ['label' => 'Kart: Ahşap Kutu', 'heading' => 'Ahşap Kutu', 'intro' => 'Yeniden kullanılabilir ahşap kutu; mum ve difüzörler için.', 'names' => $names, 'fields' => ['title'], 'rows' => [
                    ['Sürgülü kapaklı ahşap kutu'], ['Pamuk kurdele ve not kartı'], ['Kutu sonra saklama kabı olur'],
                ]],
                'inside' => ['label' => 'Her Pakette', 'heading' => 'Her Pakette', 'fields' => self::ICON, 'rows' => [
                    ['gift', 'Elle Bağlanan Kurdele', 'Atölyede, ürünle birlikte paketlenir.'],
                    ['message', 'Not Kartı', 'Notunuz basılır; el yazısı taklit edilmez.'],
                    ['lock', 'Fiyat Yazmaz', 'Fatura ve fiyat pakete konmaz; e-postanıza gelir.'],
                    ['leaf', 'Plastiksiz Dolgu', 'Kâğıt dolgu ve geri dönüştürülmüş kutu.'],
                ]],
                'steps' => ['label' => 'Adımlar', 'heading' => 'Nasıl Çalışır?', 'fields' => self::PAIR, 'rows' => [
                    ['Sepette Seçin', 'Ürünün altındaki “Hediye Paketi” kutusunu işaretleyin.'],
                    ['Notunuzu Yazın', 'En fazla :chars karakter; hazır mesajlardan da seçebilirsiniz.'],
                    ['Alıcının Adresini Girin', 'Fatura adresiniz ayrı kalır; alıcıya fiyatsız gönderilir.'],
                    ['Alıcıya Haber Verelim', 'İsterseniz alıcıya kargo takibi e-postayla gider, fiyat yazmaz.'],
                ]],
                'note' => ['label' => 'Örnek Not Kartı', 'heading' => 'Mutlu yıllar! Bu kış evin hep böyle güzel koksun.', 'intro' => 'Deniz', 'names' => ['heading' => 'Not', 'intro' => 'İmza'], 'always' => true],
                'faq' => self::faq([
                    ['Faturayı kime keserim?', 'Fatura sizin adınıza kesilir ve e-postanıza gönderilir; pakete konmaz.'],
                    ['Hediye paketli ürün iade edilebilir mi?', 'Evet. Alıcı ürünü :days gün içinde hediye fişiyle değiştirebilir ya da iade edebilir; size haber verilmez.'],
                    ['Teslim tarihini seçebilir miyim?', ':season_answer'],
                ]),
                'band' => self::band('Kime, Hangi Koku?', 'Bütçeye ve kişiye göre seçilmiş hediyeler; kararsızsanız hediye kartı.', 'Hediye Rehberi'),
            ],
        ];
    }

    private static function engraving(): array
    {
        return [
            'title' => 'Kişiye Özel Etiket',
            'description' => 'Mum ya da difüzör etiketine isim, tarih veya kısa bir mesaj; etiket atölyede basılır, ürün :days iş gününde kargoda.',
            'lead' => 'Mumun ve difüzörün etiketine bir isim, bir tarih ya da kısa bir mesaj. Etiket atölyemizde basılır, ürün :days iş günü sonra kargoda.',
            'tokens' => ['days' => 'Hazırlık süresi (iş günü)', 'price' => 'Etiket ücreti', 'tier' => 'Etiketi ücretsiz bastıran üyelik seviyesi (yoksa satır görünmez)'],
            'sections' => [
                'facts' => ['label' => 'Bilmeniz Gerekenler', 'fields' => self::ICON, 'rows' => [
                    ['clock', ':days İş Günü', 'Etiketli ürünler sipariş sonrası :days iş günü içinde kargoya verilir.'],
                    ['return', 'İade Edilemez', 'Kişiye özel hazırlanan ürünler cayma hakkı dışındadır (Mesafeli Sözleşmeler Yönetmeliği, madde 15).'],
                    ['check', 'Önce Siz Onaylarsınız', 'Metin sepete eklenmeden önce yazım için bir kez daha gösterilir.'],
                ]],
                'steps' => ['label' => 'Adımlar', 'heading' => 'Nasıl Hazırlanır?', 'fields' => self::PAIR, 'rows' => [
                    ['Metni Yazın', 'Ön izlemede etiketin nasıl görüneceğini anında görürsünüz.'],
                    ['Yazı Biçimini Seçin', 'Klasik, modern ya da el yazısı; üçü de aynı fiyat.'],
                    ['Atölyede Basılır', 'Etiket kağıda basılır, kabın önüne elle yapıştırılır.'],
                    [':days İş Gününde Kargoda', 'Hediye paketiyle birlikte, fiyatsız gönderilebilir.'],
                ]],
                'products' => ['label' => 'Ürünler', 'heading' => 'Etiket Yapılabilen Ürünler', 'intro' => '220 g ve 450 g mumlar ile 100 ml difüzörler.'],
                'faq' => self::faq([
                    ['Türkçe karakterler basılıyor mu?', 'Evet; ç, ğ, ı, ö, ş ve ü dâhil tüm Türkçe harfler basılır.'],
                    ['Logo ya da görsel ekleyebilir miyim?', 'Tekli siparişte yalnız metin basılır. Logo için kurumsal hediye sayfasından teklif isteyin.'],
                    ['Etiket suya dayanıklı mı?', 'Etiket mat lamineli kâğıttır; nemli bezle silinebilir, suya batırılmamalıdır.'],
                    [':tier üyelere etiket ücretli mi?', 'Hayır; :tier üyeler etiketi ücretsiz bastırır. Diğer siparişlerde etiket :price.'],
                ]),
            ],
        ];
    }

    private static function giftCardBalance(): array
    {
        return [
            'title' => 'Hediye Kartı Bakiyesi',
            'description' => 'Hediye kartı bakiyenizi ve son kullanma tarihini kodla sorgulayın.',
            'lead' => 'Kartınızdaki kodu yazın; kalan bakiyeyi ve son kullanma tarihini görün. Bakiyeniz ödeme adımında kodla kullanılır.',
            'tokens' => [],
            'sections' => [
                'empty' => ['label' => 'Sorgudan Önceki Kutu', 'heading' => 'Kalan Bakiye', 'intro' => 'Kodu yazdığınızda kalan bakiye, son kullanma tarihi ve kartın hareketleri burada görünür.', 'always' => true],
                'use' => ['label' => 'Bakiyenin Kullanımı', 'heading' => 'Bakiyeniz Nasıl Kullanılır?', 'fields' => self::ICON, 'rows' => [
                    ['bag', 'Her Üründe Geçerli', 'İndirimli ürünler ve dolum aboneliği dâhil.'],
                    ['wallet', 'Parça Parça Harcanır', 'Kalan tutar karttaki son kullanma tarihine kadar durur.'],
                    ['card', 'Kartla Birlikte', 'Bakiye yetmezse farkı kartla ya da havaleyle ödersiniz.'],
                    ['return', 'İadede Karta Döner', 'Hediye kartıyla ödenen tutar iade edilirse bakiyeye yüklenir.'],
                ]],
            ],
        ];
    }

    private static function events(): array
    {
        return [
            'title' => 'Düğün ve Özel Günler',
            'description' => 'Düğün, nişan ve özel günler için kişiye özel etiketli küçük mumlar; 30 adetten itibaren teklif.',
            'lead' => 'Nikâh şekeri yerine küçük bir mum: konuklarınıza adınız ve tarihiniz yazan etiketle, kurdeleli kutuda.',
            'tokens' => [],
            'settings' => ['events_packages'],
            'sections' => [
                'hero' => self::hero('Teklif İste'),
                'packages' => ['label' => 'Paketler Başlığı', 'heading' => 'Paketler', 'intro' => 'Fiyatlara etiket, kutu ve tek adrese kargo dâhildir; 100 adetten sonra %10 indirim.'],
                'labels' => ['label' => 'Etiket Örnekleri', 'heading' => 'Etiketiniz', 'intro' => 'İsimler ve tarih; tasarımı birlikte onaylarız. Üç yazı biçimi de aynı fiyat.'],
                'plan' => ['label' => 'Takvim', 'heading' => 'Takvim', 'intro' => 'Etkinlik gününden geriye doğru: 8 hafta önce yazarsanız her şey rahat yetişir.', 'fields' => self::PAIR, 'names' => ['title' => 'Aşama', 'text' => 'Ne Zaman?'], 'rows' => [
                    ['Teklif ve Örnek Kutu', '8 hafta önce'],
                    ['Etiket Onayı', '6 hafta önce'],
                    ['Atölyede Üretim', '4 hafta önce'],
                    ['Teslim', '2 hafta önce'],
                ]],
                'aside' => ['label' => 'Formun Yanındaki Kutu', 'heading' => 'Doğrudan Ulaşın', 'intro' => 'Etkinlik ekibi iki iş günü içinde dönüş yapar; örnek kutu isterseniz ücretsiz gönderilir.', 'fields' => self::PAIR, 'names' => self::FIGURE, 'rows' => [
                    ['En Az', '30 adet'], ['Hazırlık', '4 hafta'], ['Örnek Kutu', 'Ücretsiz'],
                ]],
                'faq' => self::faq([
                    ['30 adetten az sipariş verebilir miyim?', 'Etkinlik paketleri 30 adetten başlar. Daha az adet için ürün sayfasından kişiye özel etiketli mum seçebilirsiniz.'],
                    ['Masalara ayrı ayrı isim yazılabilir mi?', 'Evet; isim listesini gönderin, her etikete ayrı isim basarız. Fiyat değişmez.'],
                    ['Teslimden sonra kalan mumlar iade edilir mi?', 'Kişiye özel etiketli ürünler iade edilemez; adedi örnek kutudan sonra kesinleştirmenizi öneririz.'],
                ]),
            ],
        ];
    }

    private static function corporate(): array
    {
        return [
            'title' => 'Kurumsal Hediye',
            'description' => 'Kurumsal hediye ve toplu sipariş: :count adetten başlayan fiyatlar, logolu etiket, adreslere tek tek gönderim.',
            'lead' => 'Çalışanlarınıza ve müşterilerinize atölyemizde hazırlanan kokular. :count adetten başlayan fiyatlar, logolu etiket, listenizdeki adreslere tek tek gönderim.',
            'tokens' => ['count' => 'En az adet', 'units' => 'En az adet, birimiyle', 'percent' => 'En yüksek indirim', 'suffix' => 'İndirimin eki (’e, ’a …)', 'hours' => 'Çalışma saatleri'],
            'sections' => [
                'hero' => self::hero('Teklif İste'),
                'tiles' => self::tiles([
                    ['En Az Sipariş', ':units'],
                    ['Teklif Süresi', '1 iş günü'],
                    ['Adede Göre İndirim', ':percent:suffix kadar'],
                    ['Logo Baskısı', '50 adetten ücretsiz'],
                ]),
                'why' => ['label' => 'Neden Bizimle?', 'heading' => 'Neden Bizimle?', 'fields' => self::ICON, 'rows' => [
                    ['tag', 'Logolu Etiket ve Kutu', 'Kutuya, etikete ve not kartına markanız basılır.'],
                    ['map-pin', 'Her Adrese Ayrı Gönderim', 'Adres listenizi gönderin; her paket ayrı takip numarasıyla çıkar.'],
                    ['card', 'Kurumsal Fatura', 'e-Fatura ya da e-Arşiv Fatura; havale ya da kartla ödeme.'],
                    ['store', 'Atölyede Üretim', 'İstanbul’daki atölyemizde, sipariş üzerine dökülür.'],
                ]],
                'steps' => ['label' => 'Adımlar', 'heading' => 'Nasıl Çalışır?', 'fields' => self::PAIR, 'rows' => [
                    ['Formu Doldurun', '1 iş günü içinde size özel teklifle dönüyoruz.'],
                    ['Birlikte Seçelim', 'Ürünleri, kutuyu ve not kartı metnini seçiyoruz; isterseniz örnek gönderiyoruz.'],
                    ['Atölyede Hazırlanır', 'Onay ve ödemeden sonra tek adrese ya da listenizdeki adreslere gönderiyoruz.'],
                    ['Faturanız ve Takip Listeniz', 'e-Fatura ya da e-Arşiv Fatura; tüm gönderimlerin takip listesi e-postanıza gelir.'],
                ]],
                'tiers' => ['label' => 'İndirim Tablosu Başlığı', 'heading' => 'Adede Göre İndirim', 'intro' => 'İndirim liste fiyatından düşer; hazırlık süresi onaydan sonra başlar.'],
                'aside' => ['label' => 'Formun Yanındaki Kutu', 'heading' => 'Doğrudan Ulaşın', 'intro' => 'Kurumsal satış ekibi hafta içi :hours arasında yanıt verir.', 'fields' => self::PAIR, 'names' => self::FIGURE, 'rows' => [
                    ['Teklif Yanıtı', '1 iş günü'], ['Ücretsiz Örnek Kutu', '100 adetten'], ['Pakette Fiyat', 'Yazmaz'],
                ]],
                'faq' => self::faq([
                    ['En az kaç adet sipariş verebilirim?', 'Kurumsal fiyatlar :count adetten başlar. Daha az adet için ürün sayfasından sipariş verebilir, hediye paketini ücretsiz seçebilirsiniz.'],
                    ['Örnek ürün gönderiyor musunuz?', '100 adet ve üzeri tekliflerde seçtiğiniz kokulardan bir örnek kutuyu ücretsiz gönderiyoruz.'],
                    ['Fiyat bilgisi pakete konuyor mu?', 'Hayır. Fatura size ayrıca gönderilir; paketlerde fiyat ve fatura bulunmaz.'],
                ]),
            ],
        ];
    }

    private static function wholesale(): array
    {
        return [
            'title' => 'Toptan Satış',
            'description' => 'Mağazalar için toptan satış: en az sipariş, fiyat ve ödeme koşulları; başvuru formu.',
            'lead' => 'Ürünlerimizi mağazanızda satın: ilk siparişte en az 24 ürün, sonrasında 12 ürün. Toptan fiyat listesi başvuru onayından sonra hesabınızda görünür.',
            'tokens' => [],
            'sections' => [
                'hero' => self::hero('Başvur'),
                'tiles' => self::tiles([
                    ['İlk Siparişte En Az', '24 ürün'],
                    ['Perakende Fiyatın', '%40 altı'],
                    ['Onaylı Bayide Vade', '30 gün'],
                    ['Ücretsiz Kargo', "3.000\u{00A0}TL üzeri"],
                ]),
                'why' => ['label' => 'Neden Bizi Satmalısınız?', 'heading' => 'Neden Bizi Satmalısınız?', 'fields' => self::ICON, 'rows' => [
                    ['store', 'Atölye Üretimi', 'Küçük partiler, sipariş üzerine; rafta bayatlamaz.'],
                    ['box', 'Karışık Koli', 'Kokuları ve boyları karıştırarak sipariş verin.'],
                    ['image', 'Satış Malzemeleri', 'Raf kartı, deneme şişesi ve fotoğraflar ücretsiz.'],
                    ['shield', 'Yetkili Satıcı Listesi', 'Mağazanız Satış Noktaları sayfasında yer alır.'],
                ]],
                'steps' => ['label' => 'Adımlar', 'heading' => 'Başvuru Nasıl İlerler?', 'fields' => self::PAIR, 'rows' => [
                    ['Formu Gönderin', 'Firma ve mağaza bilgileriniz yeterli.'],
                    ['3 İş Gününde Yanıt', 'Mağazanızı inceliyor, gerekirse görüntülü görüşüyoruz.'],
                    ['Toptan Hesabınız Açılır', 'Fiyat listesi ve sipariş ekranı hesabınızda görünür.'],
                    ['İlk Siparişiniz', 'Satış malzemeleriyle birlikte 5 iş gününde kargoda.'],
                ]],
                'aside' => ['label' => 'Formun Yanındaki Kutu', 'heading' => 'Başvuru Koşulları', 'fields' => self::PAIR, 'names' => self::FIGURE, 'rows' => [
                    ['İlk Sipariş', '24 ürün'], ['Sonraki Siparişler', '12 ürün'], ['Yanıt', '3 iş günü'], ['Vade', '30 gün, onaylı bayide'],
                ]],
                'faq' => self::faq([
                    ['Çevrim içi mağazalar başvurabilir mi?', 'Evet; pazar yerlerinde satış yapılmaması koşuluyla kendi sitenizde satabilirsiniz.'],
                    ['Bölge koruması var mı?', 'Aynı semtte en fazla iki yetkili satıcıyla çalışırız.'],
                    ['Satılmayan ürünler iade edilir mi?', 'Toptan siparişlerde iade yoktur; kusurlu ürünleri değiştiririz.'],
                ]),
            ],
        ];
    }

    private static function spaceScenting(): array
    {
        return [
            'title' => 'Mekân Kokulandırma',
            'description' => 'Otel, ofis, mağaza ve klinikler için koku planı, cihaz kurulumu ve aylık dolum.',
            'lead' => 'Otel lobisi, ofis, mağaza ya da klinik: mekânınıza özel koku planı, cihaz ve düzenli dolum. Kokuyu ziyaretçileriniz hatırlar.',
            'tokens' => [],
            'settings' => ['space_packages'],
            'sections' => [
                'hero' => self::hero('Keşif Görüşmesi Planla'),
                'tiles' => self::tiles([
                    ['Keşif ve Ölçüm', 'Ücretsiz'],
                    ['Deneme', '2 koku, 2 hafta'],
                    ['Dolum ve Bakım', 'Ayda bir'],
                    ['Kurulum', '1 gün'],
                ]),
                'for' => ['label' => 'Kimler İçin?', 'heading' => 'Kimler İçin?', 'fields' => self::ICON, 'rows' => [
                    ['store', 'Mağaza ve Showroom', 'Markanızla birlikte hatırlanan bir koku.'],
                    ['home', 'Otel ve Konut Projesi', 'Lobi, koridor, asansör ve spa.'],
                    ['users', 'Ofis', 'Toplantı odası ve karşılama alanı; çalışanları yormayan hafif kokular.'],
                    ['shield', 'Klinik', 'Kokuya hassas ziyaretçiler için çok hafif ve alerjen bildirimi yapılmış kokular.'],
                ]],
                'steps' => ['label' => 'Adımlar', 'heading' => 'Nasıl Çalışırız?', 'fields' => self::PAIR, 'rows' => [
                    ['Keşif', 'Mekânınızı geziyor; metrekareyi, tavan yüksekliğini ve havalandırmayı ölçüyoruz.'],
                    ['Deneme', 'İki koku iki hafta boyunca mekânınızda; ekibiniz ve ziyaretçileriniz seçsin.'],
                    ['Kurulum', 'Cihazlar havalandırmaya ya da duvara takılır; yoğunluk saat saat ayarlanır.'],
                    ['Bakım', 'Dolumlar ayda bir getirilir; cihazların bakımı bizden.'],
                ]],
                'packages' => ['label' => 'Paketler Başlığı', 'heading' => 'Paketler', 'intro' => 'Fiyatlara KDV, cihaz kirası, dolum ve bakım dâhildir.'],
                'safety' => ['label' => 'Güvenlik ve Mevzuat', 'heading' => 'Güvenlik ve Mevzuat', 'fields' => self::ICON, 'rows' => [
                    ['shield', 'IFRA Uyumlu', 'Tüm kokular IFRA 51. değişiklik standartlarına uygundur.'],
                    ['book', 'Güvenlik Bilgi Formu', 'Her koku için Türkçe GBF teslim edilir.'],
                    ['alert', 'Alerjen Listesi', 'Kokudaki alerjenler etiket ve formda yazılıdır.'],
                ]],
                'faq' => self::faq([
                    ['Sözleşme süresi ne kadar?', '12 ay; ilk ayın sonunda memnun kalmazsanız cihazları ücretsiz sökeriz.'],
                    ['Markamıza özel koku yapabilir misiniz?', 'Evet; Büyük Alan paketinde ya da ayrı bir çalışma olarak, iki üç deneme turuyla.'],
                    ['Cihazlar elektrik mi kullanıyor?', 'Duvar tipi cihazlar prize takılır ve sessiz çalışır; havalandırmaya bağlı sistem binanın elektriğini kullanır.'],
                ]),
                'band' => self::band('Mekânınızı Görelim', 'Keşif görüşmesi ücretsiz; ölçüm ve iki koku önerisiyle dönüyoruz.', 'Keşif Görüşmesi Planla'),
            ],
        ];
    }

    private static function boxBuilder(): array
    {
        return [
            'title' => 'Kendi Setinizi Oluşturun',
            'description' => 'Mum, difüzör, sprey ve tütsüden üç ürün seçin; :percent indirimli, tek hediye kutusunda ve not kartıyla gelsin.',
            'lead' => 'Üç ürün seçin: :percent indirimli, tek hediye kutusunda ve not kartıyla gelsin.',
            'tokens' => ['percent' => 'Set indirimi', 'days' => 'İade süresi (gün)'],
            'settings' => ['box_builder'],
            'sections' => [
                'promises' => ['label' => 'Setin Sözleri', 'fields' => self::ICON, 'rows' => [
                    ['percent', 'Üç Üründe :percent', 'İndirim üç ürünün toplamına uygulanır.'],
                    ['gift', 'Fiyatsız Gönderim', 'Fatura e-postanıza gelir, pakette fiyat yazmaz.'],
                    ['return', 'Tek Tek İade', 'Setten beğenmediğiniz ürünü :days gün içinde iade edebilirsiniz.'],
                ]],
            ],
        ];
    }

    private static function stockists(): array
    {
        return [
            'title' => 'Satış Noktaları',
            'description' => 'Ürünlerimizi deneyebileceğiniz mağazalar ve yetkili satıcılar: İstanbul, Ankara, İzmir.',
            'lead' => 'Ürünlerimizi kokusunu alarak deneyebileceğiniz mağazalar ve yetkili satıcılarımız.',
            'tokens' => ['domain' => 'Sitenin alan adı', '<0>…</0>' => 'Arası “Ürün Güvenliği” iletişim formuna bağlantı olur'],
            'settings' => ['stockists'],
            'tab' => 'Mağazalar',
            'sections' => [
                'only' => ['label' => 'Yetkili Satıcı Uyarısı', 'help' => 'Sayfada mağaza listesinin altında görünür.', 'heading' => 'Yalnız Yetkili Satıcılar', 'intro' => 'Ürünlerimizi yalnızca bu sitede ve yukarıdaki mağazalarda satıyoruz. Başka sitelerde ve pazar yerlerinde satılan ürünlerin orijinalliğini ve saklama koşullarını garanti edemeyiz; bu ürünlerde iade ve değişim yapamayız. <0>Şüpheli Satıcıyı Bildirin</0>'],
                'fake' => ['label' => 'Sahte Siteler', 'help' => 'Uyarının altındaki “Sahte Sitelerden Korunun” maddeleri.', 'heading' => 'Sahte Sitelerden Korunun', 'intro' => 'Adımızı ve görsellerimizi kullanan siteler olabilir. Alışverişten önce bu dört şeye bakın.', 'fields' => self::ICON, 'rows' => [
                    ['lock', 'Adres Çubuğu', 'Tek adresimiz :domain. Benzer yazılan ya da sonu farklı adresler bize ait değildir.'],
                    ['phone', 'Kart Bilgisi İstemeyiz', 'Telefonla, mesajla ya da e-postayla kart bilgisi, şifre ve SMS kodu sormayız.'],
                    ['tag', 'Fazla Ucuz Fiyat', 'Bütün ürünlerde yüzde 70 gibi bir indirim görürseniz önce bu siteden kontrol edin.'],
                    ['shield', 'Şüphelendiyseniz', '<0>Bize yazın</0>; sahte siteyi kapattırmak için başvururuz. Ödeme yaptıysanız bankanızı hemen arayın.'],
                ]],
                'band' => [...self::band('Mağazanızda Satmak İster misiniz?', 'Konsept mağazalar, hediyelik ve ev dekorasyonu mağazalarıyla çalışıyoruz; ilk sipariş 24 ürün.', 'Toptan Satış Başvurusu'), 'help' => 'Sayfanın en altındaki toptan satış çağrısı.'],
            ],
        ];
    }

    private static function recalls(): array
    {
        return [
            'title' => 'Güvenlik Duyuruları',
            'description' => 'Ürün güvenliği duyuruları ve geri çağırmalar: açık duyurular, geçmiş duyurular, sorun bildirme.',
            'lead' => 'Bir üründe güvenlik sorunu fark edersek burada ve alıcılara e-postayla duyururuz. Bildirimleri Ticaret Bakanlığının ürün güvenliği sistemine de yaparız.',
            'tokens' => [],
            'settings' => ['recalls'],
            'sections' => [
                'none' => ['label' => 'Açık Duyuru Yokken', 'heading' => 'Şu Anda Açık Duyuru Yok', 'intro' => 'Satıştaki ürünlerimizin hiçbiri için güvenlik duyurusu bulunmuyor. Bu sayfa her iş günü kontrol edilir.', 'always' => true],
                'open' => ['label' => 'Açık Duyurular Başlığı', 'heading' => 'Açık Duyurular', 'intro' => 'Bu ürünlerden birini aldıysanız kullanmayı bırakın; değişim ve iade kargosu bizden.', 'always' => true],
                'how' => ['label' => 'Duyuru Nasıl Ulaşır?', 'heading' => 'Bir Duyuru Size Nasıl Ulaşır?', 'fields' => self::ICON, 'rows' => [
                    ['mail', 'E-posta', 'Ürünü alan herkese, sipariş e-postasına aynı gün.'],
                    ['bell', 'Bu Sayfa', 'Duyuru kapanana kadar burada en üstte.'],
                    ['shield', 'Bakanlık Bildirimi', 'Ticaret Bakanlığının ürün güvenliği sistemine kayıt.'],
                    ['refresh', 'Ücretsiz Değişim', 'Ürün kargosu bizden; iade ya da değişim seçimi sizin.'],
                ]],
                'report' => ['label' => 'Sorun Bildirme', 'heading' => 'Bir Sorun mu Fark Ettiniz?', 'intro' => 'Ürünlerimizden birinde güvenlik sorunu fark ederseniz kullanmayı bırakın ve bize yazın. Fotoğraf ve sipariş numarası işimizi hızlandırır.', 'button' => 'Sorun Bildir', 'always' => true],
                'emergency' => ['label' => 'Acil Durum', 'heading' => 'Acil Durumda', 'intro' => 'Yanık, zehirlenme ya da yangında önce acil yardımı arayın; bize sonra yazın.', 'always' => true],
            ],
        ];
    }

    private static function earlyAccess(): array
    {
        return [
            'title' => 'Erken Erişim: :name',
            'description' => ':tier üyelere :hours saat erken erişim: :name :date:suffix satışta.',
            'lead' => ':tier üyeler yeni kokuları herkesten :hours saat önce alır. Koleksiyon herkese :opens:opens_suffix açılır.',
            'tokens' => [
                'name' => 'Koleksiyonun adı', 'tier' => 'Erken alan üyelik seviyesi', 'hours' => 'Kaç saat önce', 'date' => 'Üyelere açılış günü', 'suffix' => 'O günün eki',
                'opens' => 'Herkese açılış tarihi', 'opens_suffix' => 'O tarihin eki', 'days' => 'İade süresi (gün)',
            ],
            'settings' => ['early_access'],
            'sections' => [
                'when' => ['label' => 'Takvim Başlığı', 'heading' => 'Ne Zaman?'],
                'notify' => ['label' => 'Haber Verme Kutusu', 'heading' => 'Satışa Çıkınca Haber Verelim', 'intro' => 'Satış başladığında tek bir e-posta gönderilir; kampanya iletisi değildir.', 'button' => 'Bana Haber Ver', 'always' => true],
                'items' => ['label' => 'Koleksiyon', 'heading' => 'Koleksiyondaki Ürünler', 'intro' => 'Sınırlı sayıda; tükenen koku yeniden üretilmez.'],
                'rules' => ['label' => 'Kurallar', 'heading' => 'Kurallar', 'fields' => self::ICON, 'rows' => [
                    ['award', 'Yalnız :tier Üyeler', 'Erken satışta giriş yapan :tier üyeler sepete ekleyebilir.'],
                    ['bag', 'Kişi Başı 2 Adet', 'Her kokudan en fazla iki; herkese yetsin diye.'],
                    ['lock', 'Aynı Fiyat', 'Erken erişimde fiyat değişmez; ek ücret yoktur.'],
                    ['return', 'Aynı İade Hakkı', ':days gün içinde iade, her siparişte olduğu gibi.'],
                ]],
            ],
        ];
    }
}
