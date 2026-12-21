<?php

namespace App\Domain\Content;

/**
 * The help centre's own lists, shown until the panel saves others (İçerik ›
 * Yardım Merkezi): one source for the page and for the form. Every text is
 * the Turkish one and the translation key.
 */
final class HelpLists
{
    /** @return list<string> the frequent searches */
    public static function searches(): array
    {
        return ['İade Kodu', 'Kargo Ücreti', 'Fatura', 'Taksit', 'Hediye Paketi'];
    }

    /** @return list<array{0: string, 1: string, 2: string, 3: string}> icon, title, sentence (with :days), route */
    public static function quick(): array
    {
        return [
            ['truck', 'Sipariş Takibi', 'Kargonuz nerede, ne zaman gelir?', 'order-tracking'],
            ['return', 'İade Talebi', ':days gün içinde, iade kargosu bizden.', 'orders'],
            ['wallet', 'Hediye Kartı Bakiyesi', 'Kodunuzla kalan tutarı görün.', 'gift-card-balance'],
            ['message', 'Mesaj Gönder', '1 iş günü içinde yanıt veriyoruz.', 'contact'],
        ];
    }

    /** @return list<array{0: string, 1: string, 2: list<array{0: string, 1: string, 2?: string}>}> icon, topic, links of title, route, anchor */
    public static function topics(): array
    {
        return [
            ['truck', 'Sipariş ve Kargo', [['Siparişimi Takip Etmek', 'order-tracking'], ['Kargo Ücretleri ve Süreleri', 'shipping-returns', 'sr-ship'], ['Siparişimi İptal Etmek', 'orders']]],
            ['return', 'İade ve Değişim', [['İade Talebi Oluşturmak', 'orders'], ['İade Sürecim', 'returns'], ['İade Edilemeyen Ürünler', 'shipping-returns', 'sr-what']]],
            ['card', 'Ödeme ve Fatura', [['Ödeme Yöntemleri ve Taksit', 'installments'], ['Havale ile Ödeme', 'faq', app(Faq::class)->anchor('payment')], ['Faturamı İndirmek', 'orders']]],
            ['user', 'Hesap ve Güvenlik', [['Şifremi Unuttum', 'forgot-password'], ['İletişim Tercihlerim', 'communication'], ['Hesabımı Silmek', 'delete-account']]],
            ['gift', 'Hediye ve Hediye Kartı', [['Hediye Paketleme', 'gift-wrapping'], ['Hediye Kartı Bakiyesi', 'gift-card-balance'], ['Kurumsal Hediye', 'corporate-gifts']]],
            ['refresh', 'Abonelik', [['Aboneliklerim', 'subscriptions'], ['Dolum Aboneliği Nasıl Çalışır?', 'refill-program'], ['Sürdürülebilirlik ve Dolum', 'sustainability']]],
            ['flame', 'Ürün ve Bakım', [['Bakım Rehberi', 'care-hub'], ['Malzemelerimiz ve Güvenlik', 'ingredients'], ['Koku Notaları', 'scent-notes']]],
            ['shield', 'Kişisel Veriler', [['KVKK Aydınlatma Metni', 'privacy'], ['KVKK Başvuru Formu', 'kvkk-request'], ['Çerez Politikası', 'cookie-policy']]],
        ];
    }
}
