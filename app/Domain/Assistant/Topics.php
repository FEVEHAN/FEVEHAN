<?php

namespace App\Domain\Assistant;

use App\Domain\Content\Faq;
use App\Support\Format;

/**
 * Subjects the assistant answers in a sentence or two, each with the page
 * to read. The facts are those of the pages they link to (Bakım Rehberi,
 * Koku Seçim Rehberi, Kargo ve İade, Ürün Güvenliği); a subject the FAQ
 * answers gives the FAQ's own answer, so a text changed in the panel
 * changes here too.
 *
 * A subject is asked about when the question mentions a word of every one
 * of its groups. A word matches at the start of a word (“çubuk” finds
 * “çubuklarını”); three letters or fewer, or “$” at the end, match whole.
 */
final class Topics
{
    /** Swallowed, in the eye: before everything else. */
    private const EMERGENCY = [['yuttu', 'yutmuş', 'yutul', 'göze kaç', 'gözüme', 'gözüne', 'zehirlen', 'swallow', 'poison', 'in my eye', 'in the eye']];

    /** @var array<string, list<list<string>>> subject => groups of words, the more particular first */
    private const SUBJECTS = [
        'damaged' => [['hasarlı', 'kırık', 'kırıl', 'çatlak', 'eksik ürün', 'eksik gel', 'eksik çık', 'yanlış ürün', 'yanlış gel', 'damaged', 'broken', 'wrong product', 'wrong item', 'missing item']],
        'cancel' => [['iptal', 'vazgeçtim', 'cancel']],
        'abroad' => [['yurt dışı', 'yurtdışı', 'abroad', 'international', 'overseas']],
        'delivery' => [['kargo', 'teslim', 'sipariş', 'paket', 'delivery', 'shipping'], ['kaç gün', 'kaç iş', 'ne kadar sür', 'süresi', 'süreleri', 'how long', 'how many days']],
        'fee' => [['kargo', 'shipping', 'delivery'], ['ücret', 'bedava', 'kaç tl', 'kaç lira', 'kaç para', 'parası', 'free', 'cost', 'fee']],
        'card-balance' => [['hediye kart', 'gift card'], ['bakiye', 'kaldı', 'balance']],
        'wrapping' => [['hediye paket', 'hediye not', 'gift wrap', 'gift note']],
        'instalments' => [['taksit', 'instalment', 'installment']],
        'payment' => [['kapıda', 'havale', 'eft', 'ödeme yöntem', 'nasıl ödeyebil', 'kredi kart', 'cash on', 'bank transfer', 'payment method', 'credit card']],
        'invoice' => [['fatura', 'invoice']],
        'points' => [['puan', 'points']],
        'discount' => [['indirim', 'kupon', 'kampanya', 'promosyon', 'discount', 'coupon', 'promo']],
        'close-account' => [['hesab', 'üyeli', 'account', 'membership'], ['sil$', 'silme', 'silin', 'siler', 'kapat', 'delete', 'close']],
        'password' => [['şifre', 'parola', 'password']],
        'wholesale' => [['toptan', 'bayi$', 'bayilik', 'wholesale', 'reseller']],
        'corporate' => [['kurumsal', 'şirket hediye', 'corporate']],
        'stores' => [['mağaza', 'satış nokta', 'showroom', 'physical store', 'your store', 'stockist']],
        'contact' => [['çalışma saat', 'kaçta aç', 'kaça kadar', 'telefon numara', 'iletişim', 'whatsapp', 'opening hours', 'phone number', 'contact']],
        'health' => [['hamile', 'emzir', 'alerj', 'astım', 'bebek', 'pregnan', 'breastfeed', 'allerg', 'asthma', 'baby'], ['kullan', 'zarar', 'güven', 'var$', 'yan', 'oda', 'alerj', 'olur', 'use', 'safe', 'have', 'allerg', 'room']],
        'pets' => [['kedi', 'köpek', 'kuşum', 'evcil', 'cat$', 'cats', 'dog', 'pet$', 'pets']],
        'tunnel' => [['tünel', 'kenarı erimiyor', 'kenarlar', 'eşit yanmıyor', 'tunnel']],
        'soot' => [['karar', 'isli', 'is yap', 'duman', 'soot', 'smoke', 'smoking'], ['mum', 'kap', 'kavanoz', 'cam', 'candle', 'jar']],
        'flame' => [['alev', 'fitil boğul', 'flame'], ['küçük', 'sön', 'zayıf', 'small', 'weak', 'goes out']],
        'incense' => [['tütsü', 'incense'], ['yakıl', 'yakma', 'yakar', 'nasıl', 'sön', 'kaç dakika', 'duman', 'burn', 'how', 'smoke']],
        'spray' => [['sprey', 'spray'], ['nasıl', 'kullanıl', 'leke', 'sıkım', 'sıkıl', 'mesafe', 'kumaş', 'how', 'stain', 'fabric']],
        'diffuser' => [['difüzör', 'çubuk', 'diffuser', 'reed'], ['değiş', 'çevir', 'azal', 'kokmuyor', 'bakım', 'nasıl', 'kaç gün', 'kaç hafta', 'ne kadar', 'süre', 'biti', 'biter', 'change', 'turn', 'weak', 'how', 'last']],
        'refill' => [['dolum', 'boş kap', 'boş kavanoz', 'boş şişe', 'geri dönüş', 'refill', 'empty jar']],
        'candle' => [['mum', 'fitil', 'candle', 'wick'], ['bakım', 'nasıl yak', 'ilk yak', 'kesme', 'kesil', 'nasıl kullan', 'söndür', 'care', 'first burn', 'trim', 'put out']],
        'ingredients' => [['içindeki', 'içeriğ', 'içerik', 'vegan', 'paraben', 'ftalat', 'malzeme', 'ingredient', 'made of', 'phthalate']],
        'size' => [['metrekare', 'm2', 'm²', 'oda büyük', 'hangi boy', 'kaç gram', 'room size', 'which size', 'square met']],
        'thanks' => [['teşekkür', 'sağ ol', 'sağol', 'eyvallah', 'thank']],
    ];

    /** Broad subjects, only when neither the FAQ nor a product answers. @var array<string, list<list<string>>> */
    private const BROAD = [
        'rooms' => [['salon', 'yatak odası', 'banyo', 'antre', 'mutfak', 'çalışma odası', 'ofis', 'living room', 'bedroom', 'bathroom', 'kitchen', 'office']],
        'price' => [['fiyat', 'ucuz', 'kaç tl', 'kaç lira', 'kaç para', 'price', 'cheap', 'how much']],
        'scent' => [['koku', 'scent', 'fragrance']],
    ];

    /** The answer to an emergency, or null. */
    public static function emergency(string $lower): ?Reply
    {
        return self::asks($lower, [Lexicon::with('emergency', self::EMERGENCY[0])])
            ? self::page(__('Hemen 114 Ulusal Zehir Danışma Merkezini arayın; günün her saati yanıt verir. Yutulduysa kusturmayın, göze kaçtıysa bol suyla yıkayın. <0>Ürün Güvenliği</0>'), ['product-safety'], __('Ürün Güvenliği'))
            : null;
    }

    /** The subject the question asks about, or null. */
    public static function subject(string $lower): ?string
    {
        return Lexicon::phrase($lower) ?? self::first($lower, self::SUBJECTS);
    }

    public static function broad(string $lower): ?string
    {
        return self::first($lower, self::BROAD);
    }

    /** The FAQ question that answers the subject, in the page's language, or null. */
    public static function faq(string $subject): ?string
    {
        return match ($subject) {
            'fee' => __('Kargo ücreti ne kadar?'),
            'wrapping' => __('Hediye olarak gönderebilir miyim?'),
            'instalments' => __('Taksit yapabilir miyim?'),
            'payment' => __('Hangi ödeme yöntemlerini kabul ediyorsunuz?'),
            'invoice' => __('Faturam nereye gelir?'),
            'pets' => __('Evcil hayvanlı evde kullanabilir miyim?'),
            default => null,
        };
    }

    public static function answer(string $subject): Reply
    {
        return match ($subject) {
            'damaged' => self::page(__('Teslimden sonraki 3 gün içinde ürünün ve kutunun fotoğrafıyla <0>bize yazın</0>; yenisini ücretsiz göndeririz, eskisini geri istemeyiz. <1>Hasarlı ya da Eksik Ürün</1>'), [['contact', ['topic' => 'return'], '#ct-form'], ['shipping-returns', [], '#sr-damage']], __('Kargo ve İade')),
            'cancel' => self::page(__('Sipariş kargoya verilmeden önce <0>Siparişlerim</0> sayfasından iptal edebilirsiniz. Kargoya verildiyse teslim alınca <1>iade</1> edebilirsiniz.'), ['orders', ['shipping-returns', [], '#sr-return']]),
            'abroad' => self::page(__('Şimdilik yalnız Türkiye içine gönderiyoruz. <0>Kargo ve İade</0>'), ['shipping-returns'], __('Kargo ve İade')),
            'delivery' => self::page(__('Kargoya verildikten sonra İstanbul’a 1, Ankara, İzmir ve Bursa’ya 1–2, diğer illere 2–3 iş gününde ulaşır. <0>Teslim Süreleri</0>'), [['shipping-returns', [], '#sr-times']], __('Kargo ve İade')),
            'fee' => self::page(__('Kargo ücretleri <0>Kargo ve İade</0> sayfasında yazar.'), [['shipping-returns', [], '#sr-ship']]),
            'card-balance' => self::page(__('Kartınızdaki kodu <0>Hediye Kartı Bakiyesi</0> sayfasına yazın; kalan bakiyeyi ve son kullanma tarihini görürsünüz.'), ['gift-card-balance']),
            'wrapping' => self::page(__('Hediye paketi ve not seçenekleri <0>Hediye Paketleme</0> sayfasında.'), ['gift-wrapping']),
            'instalments', 'payment' => self::page(__('Ödeme seçenekleri ödeme adımında gösterilir. <0>Taksit Seçenekleri</0>'), ['installments']),
            'invoice' => self::page(__('E-Arşiv Faturanızı <0>Siparişlerim</0> sayfasından indirebilirsiniz.'), ['orders']),
            'points' => self::page(__('Her alışverişte puan kazanır, puanınızı sepette ya da ödeme adımında kullanırsınız. Kazanma ve kullanma kuralları: <0>Puan Programı</0>.'), ['loyalty-program'], __('Puan Programı')),
            'discount' => self::page(__('Süren kampanyalar ve kodları <0>Kampanyalar</0>, size tanımlı kuponlar <1>Kuponlarım</1> sayfasında. Kodu ödeme adımında girersiniz.'), ['campaigns', 'coupons']),
            'close-account' => self::page(__('Giriş yapıp <0>Hesabımı Sil</0> sayfasından hesabınızı kapatabilirsiniz.'), ['delete-account']),
            'password' => self::page(__('E-posta adresinizi <0>Şifremi Unuttum</0> sayfasına yazın; yeni şifre bağlantısını göndeririz. Şifrenizi burada paylaşmayın.'), ['forgot-password']),
            'wholesale' => self::page(__('Mağazanız için başvuruyu ve koşulları <0>Toptan Satış</0> sayfasında bulursunuz.'), ['wholesale']),
            'corporate' => self::page(__('Çalışanlarınıza ve müşterilerinize toplu gönderim için <0>Kurumsal Hediye</0> sayfasından teklif isteyin.'), ['corporate-gifts']),
            'stores' => self::page(__('Ürünlerimizi kokusunu alarak deneyebileceğiniz yerler <0>Satış Noktaları</0> sayfasında.'), ['stockists']),
            'contact' => self::page(__('Telefon, WhatsApp, e-posta ve çalışma saatlerimiz <0>İletişim</0> sayfasında. Burada bir temsilciyle yazışmak için “temsilci” yazın.'), ['contact']),
            'health' => self::page(__('Hamilelik, alerji, astım ve bebekler için önce hekiminize danışın. Alerjen koku bileşenleri her ürünün sayfasında “Güvenlik ve Alerjenler” bölümünde yazar. <0>Ürün Güvenliği</0>'), ['product-safety'], __('Ürün Güvenliği')),
            'pets' => self::page(__('Evcil hayvanların ulaşamayacağı yerde kullanın; kuşların olduğu odada mum ve tütsü yakmayın. <0>Ürün Güvenliği</0>'), ['product-safety'], __('Ürün Güvenliği')),
            'tunnel' => self::care(__('İlk yakış kısa tutulunca mum tünel yapar. Kabın ağzını folyoyla sarıp bir saat yakın; kenardaki mum erir. <0>Bakım Rehberi</0>')),
            'soot' => self::care(__('Fitil uzun ya da ortam cereyanlı olunca kap kararır. Fitili 5 mm kesin, mumu cereyandan uzak yakın. <0>Bakım Rehberi</0>')),
            'flame' => self::care(__('Fitil mumun içinde boğulmuş olabilir. Söndürüp fazla mumu kâğıt havluyla alın, yeniden yakın. <0>Bakım Rehberi</0>')),
            'incense' => self::care(__('Ucu 10 saniye yakın, alevi üfleyip söndürün; uç kor olarak kalsın. Çubuk, tütsülükte ve havalandırılan odada yaklaşık 30 dakika yanar. <0>Bakım Rehberi</0>')),
            'spray' => self::care(__('Havaya, en az 30 cm uzaktan iki üç kez sıkın. Kumaşta ve ahşapta leke bırakabilir. <0>Bakım Rehberi</0>')),
            'diffuser' => self::care(__('100 ml difüzör 4–5 hafta kokar. Çubukları haftada bir çevirin; dolumda yeni çubuk kullanın, eskisi kokuyu iyi taşımaz. <0>Bakım Rehberi</0>')),
            'refill' => self::page(__('Difüzör şişenizi dolumla yenileyebilir, boş mum kaplarınızı ücretsiz kargoyla bize gönderip puan kazanabilirsiniz. <0>Dolum Programı</0>'), ['refill-program'], __('Dolum Programı')),
            'candle' => self::care(__('İlk yakışta 2 saat yakın; yüzey kenara kadar erisin. Her yakıştan önce fitili 5 mm kesin, bir seferde en fazla 4 saat yakın. <0>Bakım Rehberi</0>')),
            'ingredients' => self::page(__('Ne kullandığımızı ve ne kullanmadığımızı <0>Malzemelerimiz ve Güvenlik</0> sayfasında yazdık.'), ['ingredients']),
            'size', 'rooms' => self::page(__('5–15 m² oda için 90 g mum ya da 100 ml difüzör, 20–30 m² için 220 g mum, 30–40 m² için 450 g mum uygundur; bu iki odada 100 ml difüzöre 6 çubuk konur. Odaya göre koku önerileri: <0>Koku Seçim Rehberi</0>.'), ['selection-guide'], __('Koku Seçim Rehberi')),
            'price' => self::page(__('Güncel fiyatlar ürün sayfalarında. Fiyatı düşen ürünler <0>İndirimler</0>, deneme boyları <1>Önce Deneyin</1> sayfasında.'), ['outlet', 'discovery-program']),
            'scent' => self::page(__('Birkaç kısa soruyla size uygun kokuyu bulmak için <0>Koku Bulucu</0>’yu deneyin; odaya göre seçmek isterseniz <1>Koku Seçim Rehberi</1>’ne bakın.'), ['scent-finder', 'selection-guide']),
            default => Reply::text(__('Rica ederiz. Başka bir sorunuz olursa buraya yazın.')),
        };
    }

    /**
     * Whether the text mentions one of the words.
     *
     * @param  list<string>  $needles
     */
    public static function mentions(string $lower, array $needles): bool
    {
        foreach ($needles as $needle) {
            $word = rtrim($needle, '$');
            $end = $word !== $needle || mb_strlen($word) <= 3 ? '(?![\p{L}\p{N}])' : '';

            if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote(Format::lower($word), '/').$end.'/u', $lower) === 1) {
                return true;
            }
        }

        return false;
    }

    /** @param  array<string, list<list<string>>>  $subjects */
    private static function first(string $lower, array $subjects): ?string
    {
        foreach ($subjects as $subject => $groups) {
            if (self::asks($lower, Lexicon::subject($subject, $groups))) {
                return $subject;
            }
        }

        return null;
    }

    /** @param  list<list<string>>  $groups */
    private static function asks(string $lower, array $groups): bool
    {
        foreach ($groups as $words) {
            if (! self::mentions($lower, $words)) {
                return false;
            }
        }

        return true;
    }

    private static function care(string $text): Reply
    {
        return self::page($text, ['care-hub'], __('Bakım Rehberi'));
    }

    /**
     * A sentence with links to pages, and the page it comes from.
     *
     * @param  list<string|array{0: string, 1: array<string, string>, 2: string}>  $pages  route names, or route, query and anchor
     */
    private static function page(string $text, array $pages, ?string $source = null): Reply
    {
        $links = array_map(function (string|array $page): string {
            [$route, $query, $anchor] = is_array($page) ? $page : [$page, [], ''];

            return '<a href="'.e(route($route, $query)).$anchor.'">';
        }, $pages);

        return Reply::tagged(tagged($text, $links), note: $source === null ? null : __('Kaynak: :page.', ['page' => $source]));
    }
}
