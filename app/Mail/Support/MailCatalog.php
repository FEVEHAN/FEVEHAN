<?php

namespace App\Mail\Support;

/**
 * The e-mails by name and group, as the design system lists them
 * (design-system/src/emails.py › EMAILS): what the panel calls each one.
 */
final class MailCatalog
{
    /** template => [group, name] */
    public const MAILS = [
        'order-confirmation' => ['Sipariş', 'Sipariş Onayı'],
        'transfer-instructions' => ['Sipariş', 'Havale Bilgileri'],
        'transfer-reminder' => ['Sipariş', 'Havale Hatırlatma'],
        'payment-received' => ['Sipariş', 'Ödeme Alındı'],
        'transfer-cancelled' => ['Sipariş', 'Havale Gelmedi, Sipariş İptal'],
        'payment-incomplete' => ['Sipariş', 'Ödeme Tamamlanmadı'],
        'payment-link' => ['Sipariş', 'Ödeme Bağlantısı'],
        'order-updated' => ['Sipariş', 'Sipariş Güncellendi'],
        'cancel-request-received' => ['Sipariş', 'İptal Talebi Alındı (Müşteri)'],
        'order-cancelled' => ['Sipariş', 'Sipariş İptal Edildi'],
        'invoice-ready' => ['Sipariş', 'e-Arşiv Fatura'],
        'pre-order' => ['Sipariş', 'Ön Sipariş Alındı'],
        'shipped' => ['Kargo', 'Kargoya Verildi'],
        'store-pickup-ready' => ['Kargo', 'Mağazada Hazır'],
        'partial-shipment' => ['Kargo', 'Kısmi Gönderim'],
        'shipping-delayed' => ['Kargo', 'Kargo Gecikmesi'],
        'out-for-delivery' => ['Kargo', 'Bugün Dağıtımda'],
        'delivery-failed' => ['Kargo', 'Teslim Edilemedi, Şubede'],
        'return-received' => ['İade', 'İade Talebi Alındı'],
        'return-label' => ['İade', 'İade Kodu ve Değişim'],
        'exchange-shipped' => ['İade', 'Değişim Ürünü Kargoda'],
        'return-arrived' => ['İade', 'İade Ulaştı, Kontrol Ediliyor'],
        'refund' => ['İade', 'İade Tamamlandı'],
        'return-rejected' => ['İade', 'İade Reddedildi (Gerekçeli)'],
        'delivered-review' => ['Değerlendirme', 'Teslim Edildi ve Değerlendirme'],
        'review-reminder' => ['Değerlendirme', 'Değerlendirme Hatırlatma'],
        'review-published' => ['Değerlendirme', 'Değerlendirme Yayınlandı ve Yanıtlandı'],
        'review-rejected' => ['Değerlendirme', 'Değerlendirme Yayınlanmadı (Gerekçeli)'],
        'review-removed' => ['Değerlendirme', 'Değerlendirme Yayından Kaldırıldı (Gerekçeli)'],
        'satisfaction-survey' => ['Değerlendirme', 'Memnuniyet Sorusu (NPS, İzinli)'],
        'welcome' => ['Hesap', 'Hoş Geldiniz'],
        'verify-email' => ['Hesap', 'E-posta Doğrulama'],
        'activate-account' => ['Hesap', 'Hesabı Etkinleştir (Siparişle Açılan)'],
        'password-reset' => ['Hesap', 'Şifre Sıfırlama'],
        'login-code' => ['Hesap', 'Giriş Kodu'],
        'data-export-ready' => ['Hesap', 'KVKK Veri Kopyası Hazır'],
        'kvkk-request-received' => ['Hesap', 'KVKK Başvurusu Alındı'],
        'account-deleted' => ['Hesap', 'Hesap Silindi'],
        'new-device-login' => ['Güvenlik', 'Yeni Cihazdan Giriş'],
        'password-changed' => ['Güvenlik', 'Şifre Değişti'],
        'email-changed' => ['Güvenlik', 'E-posta Değişti (Eski Adrese)'],
        'passkey-added' => ['Güvenlik', 'Geçiş Anahtarı Eklendi'],
        'two-factor-enabled' => ['Güvenlik', 'İki Adımlı Doğrulama Açıldı'],
        'stock-alert-registered' => ['Stok Bildirimi', 'Stok Bildirimi Kaydı'],
        'back-in-stock' => ['Stok Bildirimi', 'Yeniden Stokta'],
        'abandoned-cart' => ['Hatırlatma', 'Sepet Hatırlatma (İzinli)'],
        'abandoned-cart-reminder' => ['Hatırlatma', 'Sepet Hatırlatma, İkinci ve Son (İzinli)'],
        'browse-abandonment' => ['Hatırlatma', 'Baktığınız Ürün (İzinli)'],
        'reorder-reminder' => ['Hatırlatma', 'Yeniden Sipariş Hatırlatma (İzinli)'],
        'date-reminder' => ['Hatırlatma', 'Özel Gün Hatırlatma (İzinli)'],
        'favourites-update' => ['Hatırlatma', 'Favorilerdeki Değişiklik (İzinli)'],
        'first-burn-care' => ['Hatırlatma', 'İlk Yakış Önerisi (Teslimden 1 Gün Sonra)'],
        'newsletter-confirm' => ['Bülten', 'Bülten Onayı'],
        'newsletter-welcome' => ['Bülten', 'Bültene Hoş Geldiniz (İzinli)'],
        'coupon-assigned' => ['Bülten', 'Kupon Tanımlandı (İzinli)'],
        'gift-card-received' => ['Hediye', 'Hediye Kartı (Alıcı)'],
        'event-tickets' => ['Sipariş', 'Etkinlik Biletleri'],
        'gift-card-sent' => ['Hediye', 'Hediye Kartı Gönderildi (Gönderen)'],
        'gift-order-shipped' => ['Hediye', 'Hediye Yolda (Alıcı, Fiyatsız)'],
        'subscription-started' => ['Abonelik', 'Abonelik Başladı'],
        'subscription-upcoming' => ['Abonelik', 'Yaklaşan Gönderim (3 Gün Önce)'],
        'subscription-payment-failed' => ['Abonelik', 'Abonelik Ödemesi Alınamadı'],
        'subscription-cancelled' => ['Abonelik', 'Abonelik İptal Edildi'],
        'points-earned' => ['Puan', 'Puan Kazanıldı'],
        'tier-upgraded' => ['Puan', 'Üyelik Seviyesi Yükseldi'],
        'points-expiring' => ['Puan', 'Puan Süresi Doluyor'],
        'referral-invite' => ['Puan', 'Davet Bağlantısı (Üyeye)'],
        'referral-reward' => ['Puan', 'Davet Puanı Kazanıldı'],
        'message-received' => ['İletişim', 'Mesajınızı Aldık'],
        'corporate-quote-received' => ['İletişim', 'Kurumsal Teklif Talebi'],
        'appointment-confirmed' => ['İletişim', 'Keşif Randevusu Onayı'],
        'event-confirmed' => ['İletişim', 'Etkinlik Siparişi Onayı'],
        'assistant-transcript' => ['İletişim', 'Konuşma Kaydı'],
        'low-stock-alert' => ['Ekip', 'Kritik Stok Özeti'],
    ];

    /** E-mails with no fixed text: written in the panel, so not in the list of templates above. */
    public const WRITTEN = [
        'newsletter-issue' => ['Bülten', 'Bülten Gönderimi (İzinli)'],
        'safety-notice' => ['Güvenlik', 'Ürün Güvenliği Duyurusu (Alıcılara)'],
    ];

    public static function known(string $template): bool
    {
        return isset(self::MAILS[$template]) || isset(self::WRITTEN[$template]);
    }

    /** The panel's label of one e-mail: "Sipariş · Sipariş Onayı". */
    public static function label(string $template): string
    {
        [$group, $title] = self::MAILS[$template] ?? self::WRITTEN[$template] ?? ['', str_replace('-', ' ', $template)];

        return $group === '' ? $title : $group.' · '.$title;
    }
}
