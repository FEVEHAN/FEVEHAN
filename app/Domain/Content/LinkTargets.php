<?php

namespace App\Domain\Content;

use Illuminate\Support\Facades\Route;

/**
 * The pages the panel's lists may link to (help centre cards and topic
 * links, topic guides): route name => the page's Turkish title. Only
 * pages whose address needs nothing else; the panel picks one and may add
 * an anchor ("sr-ship" for #sr-ship).
 */
final class LinkTargets
{
    /** @var array<string, string> */
    public const PAGES = [
        'help' => 'Yardım Merkezi',
        'faq' => 'Sıkça Sorulan Sorular',
        'agreements' => 'Sözleşmelerimiz',
        'policies' => 'Politikalarımız',
        'contact' => 'İletişim',
        'assistant' => 'Asistan',
        'order-tracking' => 'Sipariş Takibi',
        'orders' => 'Siparişlerim',
        'returns' => 'İade Taleplerim',
        'shipping-returns' => 'Kargo ve İade',
        'installments' => 'Taksit Seçenekleri',
        'payment-methods' => 'Ödeme Yöntemleri',
        'gift-card-balance' => 'Hediye Kartı Bakiyesi',
        'gift-wrapping' => 'Hediye Paketleme',
        'corporate-gifts' => 'Kurumsal Hediye',
        'subscriptions' => 'Aboneliklerim',
        'refill-program' => 'Dolum Programı',
        'engraving' => 'Kişiye Özel Etiket',
        'discovery-program' => 'Keşif Seti',
        'box-builder' => 'Kendi Setini Oluştur',
        'loyalty-program' => 'Puan Programı',
        'sustainability' => 'Sürdürülebilirlik',
        'care-hub' => 'Bakım Rehberi',
        'ingredients' => 'Malzemelerimiz ve Güvenlik',
        'scents' => 'Koku Koleksiyonları',
        'scent-families' => 'Kokular',
        'scent-notes' => 'Koku Notaları',
        'selection-guide' => 'Seçim Rehberi',
        'scent-finder' => 'Koku Bulucu',
        'gift-guide' => 'Hediye Rehberi',
        'wholesale' => 'Toptan Satış',
        'events' => 'Düğün ve Etkinlik',
        'space-scenting' => 'Mekân Kokulandırma',
        'stockists' => 'Satış Noktaları',
        'press' => 'Basın',
        'about' => 'Hakkımızda',
        'careers' => 'Kariyer',
        'status' => 'Sistem Durumu',
        'recalls' => 'Geri Çağırmalar',
        'forgot-password' => 'Şifremi Unuttum',
        'communication' => 'İletişim Tercihlerim',
        'delete-account' => 'Hesabı Sil',
        'privacy' => 'KVKK Aydınlatma Metni',
        'kvkk-request' => 'KVKK Başvuru Formu',
        'cookie-policy' => 'Çerez Politikası',
        'cookie-preferences' => 'Çerez Tercihleri',
        'privacy-policy' => 'Gizlilik Politikası',
        'terms' => 'Kullanım Koşulları',
        'legal' => 'Mesafeli Satış Sözleşmesi',
        'product-safety' => 'Ürün Güvenliği',
    ];

    /**
     * route => title in the page's language, for a Select.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return array_map(fn (string $title): string => __($title), self::PAGES);
    }

    /** The address of a target, with its anchor; null when the page does not exist. */
    public static function url(mixed $route, mixed $anchor = null): ?string
    {
        if (! is_string($route) || ! isset(self::PAGES[$route]) || ! Route::has($route)) {
            return null;
        }

        $anchor = ltrim(trim((string) $anchor), '#');

        return route($route).($anchor !== '' ? '#'.$anchor : '');
    }
}
