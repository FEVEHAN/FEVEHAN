<?php

namespace App\Filament\Support;

use Illuminate\Support\HtmlString;

/**
 * What each part of the panel is for, in plain words, shown under its page
 * heading (AdminPanelProvider, render hook). Every resource and page of the
 * panel has a line here; a new one gets its line with it.
 */
final class PageHelp
{
    /** Resource or page class (basename) => the sentences. */
    public const TEXTS = [
        'Dashboard' => 'Dükkânın özetidir. Kaç sipariş geldiğini ve ne kadar satış yaptığınızı buradan görürsünüz.',
        'OrderResource' => 'Müşterilerin verdiği siparişler burada durur. Siparişi hazırlar, kargoya verir ya da iptal edersiniz. Siparişi müşteri verir; siz buradan yeni sipariş açmazsınız.',
        'ReturnRequestResource' => 'Müşteri ürünü geri göndermek isterse isteği buraya düşer. Kabul eder, reddeder ya da parasını geri verirsiniz.',
        'CartResource' => 'Müşterinin sepete koyup henüz satın almadığı ürünleri gösterir. Yalnız bakılır, değiştirilmez.',
        'SubscriptionResource' => 'Bir ürünün belli aralıklarla kendiliğinden gönderilmesini isteyen müşterilerdir. Aboneliği durdurur ya da iptal edersiniz.',
        'GiftCardResource' => 'Satılan hediye kartlarıdır. Kartta ne kadar para kaldığını görür, kartı yeniden e-postayla gönderirsiniz.',
        'EventTicketResource' => 'Etkinlik ve atölye için satılan biletlerdir. Kapıda bilet kodunu buradan kontrol edersiniz.',
        'ProductResource' => 'Sattığınız ürünler buradadır. Yeni ürün ekler; adını, fiyatını, fotoğrafını ve stoğunu değiştirirsiniz. Burada yayında olan ürün sitede satılır.',
        'CategoryResource' => 'Ürünleri gruplara ayırır: Oda Kokusu, Mum, Tütsü gibi. Sitenin üst menüsündeki bölümler bunlardır.',
        'Stock' => 'Her üründen elinizde kaç tane kaldığını gösterir. Sayıyı buradan düzeltirsiniz. Sıfır olan ürün satılmaz.',
        'ScentFamilyResource' => 'Kokuların ana türleridir: Odunsu, Çiçeksi, Taze gibi. Müşteri ürünleri bu türlere göre süzer. Her kokunun sitede kendi sayfası vardır; hepsi /kokular/ sayfasında durur.',
        'ScentNoteResource' => 'Bir kokunun içindeki tek tek malzemelerdir: Lavanta, Vanilya, Sedir gibi. Her birinin sitede kendi sayfası vardır.',
        'ScentResource' => 'Aynı kokuyu birkaç ürün olarak satıyorsanız (mum, difüzör, sprey) onları tek sayfada toplar. İçinde en az iki farklı ürün türü olan koleksiyon sitede /koku-koleksiyonlari/ sayfasında görünür.',
        'MarketplaceListingResource' => 'Ürünleriniz başka satış sitelerinde de satılıyorsa stok ve fiyatı oraya gönderir. Oradan gelen siparişler buraya düşmez.',
        'CustomerResource' => 'Sitede hesap açan kişilerdir. Siparişlerini, adreslerini ve puanlarını görürsünüz.',
        'ReviewResource' => 'Müşterilerin ürünlere yazdığı yorumlardır. Siz onaylayınca sitede görünür. Yorumu değiştiremezsiniz, yalnız yanıtlayabilirsiniz.',
        'ProductQuestionResource' => 'Müşterilerin ürün sayfasından sorduğu sorulardır. Yanıtı siz yazarsınız; yayınlarsanız ürün sayfasında görünür.',
        'StockAlertResource' => '“Ürün gelince bana haber ver” diyen kişilerdir. Stok girince e-posta kendiliğinden gider.',
        'NewsletterSubscriberResource' => 'E-posta bülteninize yazılan kişilerin listesidir. Listeyi indirir ya da birini çıkarırsınız; kimseyi elle ekleyemezsiniz.',
        'ReferralResource' => 'Kimin kimi siteye davet ettiğini ve kaç puan kazandığını gösterir. Yalnız bakılır.',
        'CampaignResource' => 'İndirim duyurularıdır. Her kampanyanın adı, tarihi ve düğmesi vardır. İndirimin kendisini kupon yapar; burası onu duyurur.',
        'CouponResource' => 'İndirim kodlarıdır. Müşteri ödemede kodu yazar, fiyat düşer. Kodun ne kadar indirdiğini ve ne zaman biteceğini siz belirlersiniz.',
        'NewsletterResource' => 'Abonelere toplu e-posta yazar ve gönderirsiniz. Siz “gönder” demeden kimseye gitmez.',
        'OccasionResource' => 'Anneler Günü, bayram gibi özel günlerdir. Müşteri isterse o gün yaklaşınca hatırlatma alır.',
        'BlogPostResource' => 'Sitenizdeki blog yazılarıdır. Yeni yazı ekler, düzenler ve yayınlarsınız. Sitede /blog/ adresinde görünür.',
        'BlogCategoryResource' => 'Blog yazılarını konulara ayırır: bakım, rehber gibi.',
        'AuthorResource' => 'Blog yazılarını yazan kişi ya da ekiptir. Yazının altında adı görünür.',
        'PageResource' => 'Sitedeki bazı sayfaların yazılarını değiştirirsiniz: Bakım Rehberi, Puan Programı, Toptan Satış gibi.',
        'PolicyResource' => 'Yasal metinlerdir: KVKK, çerez, satış sözleşmesi gibi. Metni buradan değiştirirsiniz, sitede hemen görünür.',
        'ServicePageResource' => 'Hizmet sayfalarının yazılarını ve listelerini değiştirirsiniz: Hediye Paketleme, Dolum Programı gibi.',
        'CorporatePageResource' => 'Şirketinizi anlatan sayfalardır: Hakkımızda, Basın, Sürdürülebilirlik gibi.',
        'CareersPageResource' => 'Sitedeki Kariyer sayfasını düzenlersiniz: yazıları ve açık iş ilanları.',
        'FaqPageResource' => 'Sitedeki Sıkça Sorulan Sorular sayfasıdır. Soru ve yanıt ekler, değiştirirsiniz.',
        'StockistsPageResource' => 'Sitedeki Satış Noktaları sayfasını düzenlersiniz: şehirler, mağazalar ve sayfanın yazıları.',
        'HelpPageResource' => 'Sitedeki Yardım Merkezi sayfasını düzenlersiniz. Müşteri yardım ararken ilk buraya bakar.',
        'SlugRedirectResource' => 'Bir kaydın adresi değişince eski adresi burada saklanır. Eski adresi açan ziyaretçi ve arama motoru kalıcı olarak (301) güncel adrese yönlendirilir. Liste kendiliğinden dolar; sildiğiniz eski adres artık hiçbir yere gitmez.',
        'ContactRequestResource' => 'İletişim formundan gelen mesajlardır. Okur, e-postayla yanıtlar ve durumunu işaretlersiniz.',
        'LiveChatResource' => 'Sitede canlı yardım isteyen kişilerle yazıştığınız yerdir. Bekleyen kişi en üstte durur.',
        'CorporateQuoteResource' => 'Şirketlerin toplu hediye için fiyat istekleridir. Okur ve e-postayla teklif gönderirsiniz.',
        'FormSubmissionResource' => 'Sitedeki öteki formlardan gelen başvurulardır: toptan satış, etkinlik, iş başvurusu gibi.',
        'KvkkRequestResource' => 'Bir kişi kendi bilgilerini sorarsa ya da sildirmek isterse başvurusu buraya gelir. 30 gün içinde yanıtlamak zorunludur.',
        'SalesSummaryReport' => 'Seçtiğiniz tarihlerde ne kadar satış yaptığınızı, önceki dönemle karşılaştırarak gösterir.',
        'ProductPerformance' => 'En çok hangi ürünlerin satıldığını ve ne kadarının geri geldiğini gösterir.',
        'CouponPerformance' => 'Her indirim kodunun ne kadar indirim verdiğini ve ne kadar satış getirdiğini gösterir.',
        'PointsLiability' => 'Müşterilerin henüz harcamadığı puanları ve bunların para karşılığını gösterir.',
        'SearchLogResource' => 'Ziyaretçilerin sitede ne aradığını gösterir. Bulunamayan aramalar, eksik ürününüzü söyler.',
        'AdminResource' => 'Bu panele girebilen kişilerdir. Yeni kişi ekler ve neyi yapabileceğini seçersiniz.',
        'ActivityLogResource' => 'Panelde kimin, neyi, ne zaman değiştirdiğini gösterir. Silinemez.',
        'NotificationLogResource' => 'Sitenin gönderdiği e-posta ve SMS’lerin listesidir. “Müşteriye mesaj gitti mi?” sorusuna buradan bakarsınız.',
        'SettingsStore' => 'Sitenin vitrinidir: üstteki duyuru, ana sayfadaki büyük görseller, menü ve arama ayarları.',
        'SettingsBrand' => 'Dükkânınızın adı, logosu, para birimi ve telefon ülke kodu buradadır.',
        'SettingsCompany' => 'Şirketinizin unvanı, adresi, telefonu ve banka bilgileri. Sitede ve e-postalarda bunlar yazar.',
        'SettingsShippingPayment' => 'Kargo ücreti, ücretsiz kargo sınırı ve müşterinin nasıl ödeyebileceği.',
        'SettingsCheckout' => 'Kargonun kaç günde gideceği, teslim noktaları ve kaç taksit yapılabileceği.',
        'SettingsRules' => 'Dükkânın kuralları: KDV, iade süresi, hediye paketi ücreti, toplu alım indirimi gibi.',
        'SettingsLoyalty' => 'Müşterinin nasıl puan kazanacağını ve puanı nasıl harcayacağını belirler.',
        'SettingsAutomations' => 'Sitenin kendiliğinden yaptığı işler: hatırlatma e-postaları gibi. Açar, kapatır, zamanını seçersiniz.',
        'SettingsMailTemplates' => 'Sitenin gönderdiği e-postaların görünüşü: düğme rengi, logo yeri ve alta yazılan not.',
        'SettingsPageTexts' => 'Sitedeki cümleleri tek tek değiştirirsiniz. Sayfayı seçin, cümleyi düzeltin, kaydedin.',
        'SettingsPageLists' => 'İletişim formundaki konu başlıkları ve blog konularına bağlanan rehberler.',
        'SettingsTranslations' => 'Sitedeki yazıların başka dildeki karşılıklarını yazarsınız.',
        'SettingsLanguages' => 'Sitenin hangi dillerde açık olacağını seçersiniz. Kapalı dil sitede hiç görünmez.',
        'SettingsStatus' => 'Müşterinin gördüğü Sistem Durumu sayfasıdır. Bir arıza ya da bakım varsa buradan duyurursunuz.',
        'EditProfile' => 'Kendi adınız, e-postanız ve şifreniz. Panele girerken bunları kullanırsınız.',
    ];

    /** @param  array<int, string>  $scopes  the page's render hook scopes: its class and, on a resource page, the resource */
    public static function render(array $scopes): HtmlString
    {
        foreach ($scopes as $scope) {
            $text = self::TEXTS[class_basename($scope)] ?? null;

            if ($text !== null) {
                return new HtmlString('<p class="fi-header-subheading" data-page-help style="max-width: none">'.e(__($text)).'</p>');
            }
        }

        return new HtmlString('');
    }
}
