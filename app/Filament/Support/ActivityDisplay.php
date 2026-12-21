<?php

namespace App\Filament\Support;

use App\Filament\Resources\Shared\Display;
use App\Models\ActivityLog;
use App\Models\Setting;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * How the activity log reads in the panel: the event in words and colour,
 * the record's kind in Turkish, a one-line account of what changed, and
 * the way to the record while it still exists.
 */
final class ActivityDisplay
{
    /** @return array<string, string> */
    public static function events(): array
    {
        return [
            'created' => __('Eklendi'),
            'updated' => __('Güncellendi'),
            'deleted' => __('Silindi'),
            'restored' => __('Geri yüklendi'),
            'force_deleted' => __('Kalıcı silindi'),
            'cleared' => __('Temizlendi'),
        ];
    }

    public static function event(string $event): string
    {
        return self::events()[$event] ?? $event;
    }

    public static function eventColor(string $event): string
    {
        return match ($event) {
            'created', 'restored' => 'success',
            'updated' => 'info',
            'deleted' => 'warning',
            'force_deleted', 'cleared' => 'danger',
            default => 'gray',
        };
    }

    /** The kind of record, as the panel's own label for it. */
    public static function subjectKind(string $type): string
    {
        $resource = Filament::getModelResource($type);

        if ($resource !== null) {
            return (string) $resource::getModelLabel();
        }

        return $type === Setting::class ? __('Ayar') : Str::headline(class_basename($type));
    }

    /** @return array<string, string> morph class => the kind, for the filter */
    public static function subjectKinds(): array
    {
        return ActivityLog::query()->select('subject_type')->distinct()->pluck('subject_type')
            ->mapWithKeys(fn (string $type): array => [$type => self::subjectKind($type)])
            ->sort()
            ->all();
    }

    /** Panel labels of the columns an activity line can name. */
    private const FIELDS = [
        'account_created' => 'Hesap Açıldı',
        'address' => 'Adres',
        'address_id' => 'Adres',
        'alt_tone' => 'Alternatif Ton',
        'answer' => 'Yanıt',
        'answered_at' => 'Yanıtlanma Zamanı',
        'attachments' => 'Ekler',
        'author_id' => 'Yazar',
        'author_name' => 'Yazar Adı',
        'availability' => 'Stok Durumu',
        'available_at' => 'Satışa Çıkış Tarihi',
        'avatar' => 'Profil Görseli',
        'badge' => 'Rozet',
        'balance' => 'Bakiye',
        'billed_for' => 'Fatura Dönemi',
        'billing_address' => 'Fatura Adresi',
        'bio' => 'Özgeçmiş',
        'birth_date' => 'Doğum Tarihi',
        'birth_date_set_at' => 'Doğum Tarihi Kayıt Zamanı',
        'blog_category_id' => 'Blog Kategorisi',
        'body' => 'Metin',
        'budget_per_person' => 'Kişi Başı Bütçe',
        'burn_time' => 'Yanma Süresi',
        'cancel_reason' => 'İptal Nedeni',
        'cancelled_at' => 'İptal Zamanı',
        'carrier' => 'Kargo Firması',
        'category_id' => 'Kategori',
        'cod_fee' => 'Kapıda Ödeme Bedeli',
        'code' => 'Kod',
        'company' => 'Şirket',
        'compare_at_price' => 'Eski Fiyat',
        'confirmed_at' => 'Onay Zamanı',
        'consented_at' => 'İzin Zamanı',
        'contact_email' => 'İletişim E-postası',
        'contact_name' => 'İletişim Kişisi',
        'content' => 'İçerik',
        'coupon_code' => 'Kupon Kodu',
        'cover_alt' => 'Kapak Görseli Açıklaması',
        'cover_image' => 'Kapak Görseli',
        'created_at' => 'Eklenme Zamanı',
        'cta_label' => 'Düğme Yazısı',
        'cta_url' => 'Düğme Adresi',
        'customer_note' => 'Müşteri Notu',
        'customer_number' => 'Müşteri Numarası',
        'data' => 'Veri',
        'declaration' => 'Beyan',
        'default_on' => 'Varsayılan Olarak Açık',
        'deleted_at' => 'Silinme Zamanı',
        'deletion_note' => 'Silme Notu',
        'deletion_reason' => 'Silme Nedeni',
        'deletion_requested_at' => 'Silme Talebi Zamanı',
        'deliver_at' => 'Teslim Zamanı',
        'delivered_at' => 'Teslim Edilme Zamanı',
        'delivery_date' => 'Teslim Tarihi',
        'delivery_note' => 'Teslimat Notu',
        'delivery_rating' => 'Teslimat Puanı',
        'description' => 'Açıklama',
        'details' => 'Ayrıntılar',
        'discount' => 'İndirim',
        'discount_total' => 'İndirim Toplamı',
        'due_at' => 'Son Tarih',
        'effective_at' => 'Yürürlük Tarihi',
        'email' => 'E-posta',
        'email_verified_at' => 'E-posta Doğrulama Zamanı',
        'ends_at' => 'Bitiş',
        'estimated_delivery_from' => 'Tahmini Teslimat (Başlangıç)',
        'estimated_delivery_to' => 'Tahmini Teslimat (Bitiş)',
        'excerpt' => 'Özet',
        'expires_at' => 'Son Kullanma',
        'faq' => 'Sık Sorulan Sorular',
        'finalized_at' => 'Kesinleşme Zamanı',
        'first_name' => 'Ad',
        'first_order_item_id' => 'İlk Sipariş Kalemi',
        'ga_client_id' => 'Analitik Kimliği',
        'ga_purchase_sent_at' => 'Analitik Satış Bildirimi',
        'gift_card_total' => 'Hediye Kartı Tutarı',
        'gift_message' => 'Hediye Notu',
        'gift_receipt' => 'Hediye Fişi',
        'gift_receipt_email' => 'Hediye Fişi E-postası',
        'gift_receipt_id' => 'Hediye Fişi',
        'gift_wrap' => 'Hediye Paketi',
        'gift_wrap_total' => 'Hediye Paketi Bedeli',
        'grand_total' => 'Genel Toplam',
        'guide' => 'Rehber',
        'has_email_authentication' => 'E-posta ile Giriş',
        'helpful_count' => 'Faydalı Sayısı',
        'history' => 'Geçmiş',
        'icon' => 'Simge',
        'id' => 'No',
        'initial_amount' => 'İlk Tutar',
        'inspect_by' => 'Kontrol Son Tarihi',
        'installment_fee' => 'Taksit Bedeli',
        'intensity' => 'Yoğunluk',
        'interests' => 'İlgi Alanları',
        'interval_months' => 'Aralık (Ay)',
        'invoice_number' => 'Fatura Numarası',
        'invoice_url' => 'Fatura Adresi',
        'invoiced_at' => 'Fatura Zamanı',
        'ip_address' => 'IP Adresi',
        'is_active' => 'Etkin',
        'is_admin' => 'Panel Kullanıcısı',
        'is_combinable' => 'Başka Kuponla Birleşir',
        'is_default' => 'Varsayılan',
        'is_featured' => 'Öne Çıkarıldı',
        'is_personalizable' => 'Kişiselleştirilebilir',
        'is_published' => 'Yayında',
        'is_subscribable' => 'Abonelik Sunulur',
        'is_verified' => 'Doğrulandı',
        'key' => 'Anahtar',
        'kind_name' => 'Tür Adı',
        'last_login_at' => 'Son Giriş',
        'last_name' => 'Soyad',
        'lead' => 'Giriş Metni',
        'locale' => 'Dil',
        'logo_print' => 'Logo Baskısı',
        'low_stock_threshold' => 'Azalan Stok Eşiği',
        'marketing_consent' => 'Pazarlama İzni',
        'marketing_consented_at' => 'Pazarlama İzni Zamanı',
        'marketing_email' => 'E-posta İzni',
        'marketing_phone' => 'Arama İzni',
        'marketing_sms' => 'SMS İzni',
        'max_discount' => 'En Yüksek İndirim',
        'max_installments' => 'En Çok Taksit',
        'media_after' => 'Sonraki Görsel',
        'members' => 'Üyeler',
        'message' => 'Mesaj',
        'min_basket' => 'En Düşük Sepet Tutarı',
        'name' => 'Ad',
        'neighbours' => 'Komşu Kokular',
        'next_date' => 'Sonraki Tarih',
        'next_delivery_at' => 'Sonraki Teslimat',
        'notes' => 'Notlar',
        'notes_summary' => 'Not Özeti',
        'notification_preferences' => 'Bildirim Tercihleri',
        'number' => 'Numara',
        'occasions' => 'Fırsatlar',
        'order_id' => 'Sipariş',
        'order_item_id' => 'Sipariş Kalemi',
        'order_number' => 'Sipariş Numarası',
        'packaging_rating' => 'Paketleme Puanı',
        'paid_at' => 'Ödeme Zamanı',
        'parent_id' => 'Üst Kategori',
        'password' => 'Parola',
        'password_changed_at' => 'Parola Değişim Zamanı',
        'paused_until' => 'Duraklatma Bitişi',
        'payment_attempts' => 'Ödeme Denemesi',
        'payment_failed_at' => 'Ödeme Hatası Zamanı',
        'payment_method' => 'Ödeme Yöntemi',
        'payment_method_id' => 'Ödeme Yöntemi',
        'payment_status' => 'Ödeme Durumu',
        'per_user_limit' => 'Kişi Başı Sınır',
        'period_label' => 'Dönem Etiketi',
        'phone' => 'Telefon',
        'phone_country' => 'Telefon Ülkesi',
        'phone_verified_at' => 'Telefon Doğrulama Zamanı',
        'photos' => 'Fotoğraflar',
        'pickup_point' => 'Teslim Noktası',
        'placed_at' => 'Sipariş Zamanı',
        'points_rate' => 'Puan Oranı',
        'points_used' => 'Kullanılan Puan',
        'points_value' => 'Puan Değeri',
        'preferences' => 'Tercihler',
        'price' => 'Fiyat',
        'product_id' => 'Ürün',
        'product_types' => 'Ürün Türleri',
        'product_variant_id' => 'Ürün Seçeneği',
        'products' => 'Ürünler',
        'published_at' => 'Yayın Zamanı',
        'quantity' => 'Adet',
        'question' => 'Soru',
        'rating' => 'Puan',
        'rating_avg' => 'Puan Ortalaması',
        'rating_count' => 'Puan Sayısı',
        'reading_minutes' => 'Okuma Süresi (Dakika)',
        'reason' => 'Neden',
        'reason_note' => 'Neden Notu',
        'received_at' => 'Teslim Alma Zamanı',
        'recipient_email' => 'Alıcı E-postası',
        'recipient_name' => 'Alıcı Adı',
        'referral_code' => 'Davet Kodu',
        'referred_by_id' => 'Davet Eden',
        'refund_amount' => 'İade Tutarı',
        'refund_to' => 'İade Yöntemi',
        'refunded_at' => 'İade Zamanı',
        'reject_reason' => 'Ret Nedeni',
        'relation' => 'Yakınlık',
        'replied_at' => 'Yanıt Zamanı',
        'reply' => 'Yanıt',
        'reply_by' => 'Yanıtlayan',
        'requests' => 'Talepler',
        'resolution' => 'Çözüm',
        'return_code' => 'İade Kodu',
        'return_code_expires_at' => 'İade Kodu Son Kullanma',
        'return_method' => 'İade Yolu',
        'reviewer' => 'Değerlendiren',
        'revised_at' => 'Düzeltme Zamanı',
        'reward_coupon_id' => 'Ödül Kuponu',
        'rewarded_points' => 'Verilen Puan',
        'role' => 'Rol',
        'rooms' => 'Odalar',
        'sales_90d' => 'Son 90 Gün Satış',
        'scent_family_id' => 'Koku',
        'scent_id' => 'Koku Koleksiyonu',
        'scent_profile' => 'Koku Profili',
        'sender_name' => 'Gönderen Adı',
        'seo_description' => 'Arama Sonucu Açıklaması',
        'seo_title' => 'Arama Sonucu Başlığı',
        'shape' => 'Şekil',
        'shelf' => 'Raf',
        'shipped_at' => 'Kargolanma Zamanı',
        'shipping_address' => 'Teslimat Adresi',
        'shipping_method' => 'Kargo Yöntemi',
        'shipping_total' => 'Kargo Bedeli',
        'single_use' => 'Tek Kullanımlık',
        'size_code' => 'Boyut Kodu',
        'sku' => 'Stok Kodu (SKU)',
        'slug' => 'Adres',
        'sort' => 'Sıra',
        'source' => 'Kaynak',
        'source_label' => 'Kaynak Adı',
        'spread' => 'Yayılım',
        'started_at' => 'Başlangıç Tarihi',
        'starts_at' => 'Başlangıç',
        'status' => 'Durum',
        'stock' => 'Stok',
        'subscription_id' => 'Abonelik',
        'subtotal' => 'Ara Toplam',
        'summary' => 'Özet',
        'tax_total' => 'KDV Toplamı',
        'terms' => 'Koşullar',
        'tier' => 'Kademe',
        'title' => 'Başlık',
        'token' => 'Anahtar Kodu',
        'tone' => 'Renk Tonu',
        'topic' => 'Konu',
        'tracking_number' => 'Takip Numarası',
        'transfer_discount' => 'Havale İndirimi',
        'transfer_due_at' => 'Havale Son Tarihi',
        'type' => 'Tür',
        'unhelpful_count' => 'Faydasız Sayısı',
        'unsubscribed_at' => 'Abonelikten Çıkış Zamanı',
        'updated_at' => 'Güncellenme Zamanı',
        'updated_label' => 'Güncelleme Etiketi',
        'usage_limit' => 'Kullanım Sınırı',
        'used_count' => 'Kullanım Sayısı',
        'user_id' => 'Müşteri',
        'value' => 'Değer',
        'variant_name' => 'Seçenek Adı',
        'version' => 'Sürüm',
        'video' => 'Video',
        'view_count' => 'Görüntülenme',
        'weight' => 'Ağırlık',
    ];

    /** Setting rows by the key they are stored with, in the words of the settings pages. */
    private const SETTINGS = [
        'announcement' => 'Duyuru Çubuğu', 'gift_messages' => 'Hediye Mesajları', 'mega' => 'Mega Menü', 'popular_searches' => 'Popüler Aramalar',
        'season' => 'Sezon', 'checkout' => 'Ödeme Adımı', 'identity' => 'Marka Kimliği', 'regional' => 'Bölge ve Dil', 'contact_topics' => 'İletişim Konuları',
        'topic_guides' => 'Konu Rehberleri', 'press_sets' => 'Basın Setleri', 'engraving_products' => 'Kişiye Özel Ürünler', 'refill_program' => 'Dolum Programı',
        'help_center' => 'Yardım Merkezi', 'rules' => 'Satış Kuralları', 'channels' => 'Satış Kanalları', 'faq' => 'Sık Sorulan Sorular', 'careers.jobs' => 'Açık Pozisyonlar',
        'box_builder' => 'Kendi Kutunu Yap', 'stockists' => 'Satış Noktaları', 'recalls' => 'Geri Çağırmalar', 'early_access' => 'Erken Erişim', 'sustainability' => 'Çevre Oranları',
        'events_packages' => 'Etkinlik Paketleri', 'space_packages' => 'Mekân Paketleri', 'shipping' => 'Kargo', 'payment' => 'Ödeme',
    ];

    /** Words a status or kind is stored with, as the panel reads them. */
    private const WORDS = [
        'received' => 'Alındı', 'in_progress' => 'İşlemde', 'completed' => 'Tamamlandı', 'rejected' => 'Reddedildi', 'pending' => 'Bekliyor',
        'paid' => 'Ödendi', 'unpaid' => 'Ödenmedi', 'refunded' => 'İade Edildi', 'failed' => 'Başarısız', 'cancelled' => 'İptal Edildi',
        'preparing' => 'Hazırlanıyor', 'shipped' => 'Kargoda', 'delivered' => 'Teslim Edildi', 'approved' => 'Onaylandı', 'draft' => 'Taslak',
        'published' => 'Yayında', 'active' => 'Etkin', 'inactive' => 'Etkin Değil', 'answered' => 'Yanıtlandı', 'open' => 'Açık', 'closed' => 'Kapalı',
        'new' => 'Yeni', 'processing' => 'İşleniyor', 'awaiting_payment' => 'Ödeme Bekliyor', 'confirmed' => 'Onaylandı',
    ];

    /** Columns that hold kuruş. */
    private const MONEY = ['price', 'compare_at_price', 'balance', 'initial_amount', 'grand_total', 'subtotal', 'discount', 'discount_total', 'shipping_total', 'tax_total', 'cod_fee', 'installment_fee', 'gift_card_total', 'gift_wrap_total', 'refund_amount', 'transfer_discount', 'points_value', 'min_basket', 'max_discount', 'budget_per_person'];

    /** A column in the words the panel shows it with ("grand_total" → "Genel Toplam"). */
    public static function field(string $column): string
    {
        return isset(self::FIELDS[$column]) ? __(self::FIELDS[$column]) : __(Str::headline($column));
    }

    /** What a staff member reads for a changed value: money in TL, yes/no, a date and time, a list, "Boş" for nothing. */
    public static function value(string $column, mixed $value): string
    {
        if ($value === null || $value === '' || $value === []) {
            return __('Boş');
        }

        if (is_string($value) && in_array($value[0], ['{', '['], true) && json_validate($value)) {
            return __('Ayrıntılı içerik');
        }

        if (is_string($value) && isset(self::WORDS[$value])) {
            return __(self::WORDS[$value]);
        }

        if ($column === 'key' && isset(self::SETTINGS[$value])) {
            return __(self::SETTINGS[$value]);
        }

        if (is_array($value) && array_filter($value, fn (mixed $item): bool => ! is_scalar($item) && $item !== null) !== []) {
            return __('Ayrıntılı içerik');
        }

        if (is_array($value)) {
            return Str::limit(implode(', ', array_map(fn (mixed $item): string => is_scalar($item) ? (string) $item : json_encode($item, JSON_UNESCAPED_UNICODE), $value)), 200);
        }

        if (is_bool($value) || (str_starts_with($column, 'is_') || in_array($column, ['gift_wrap', 'gift_receipt', 'single_use', 'default_on', 'declaration', 'logo_print', 'account_created', 'marketing_consent', 'marketing_email', 'marketing_phone', 'marketing_sms', 'has_email_authentication'], true))) {
            return in_array($value, [true, 1, '1', 'true'], true) ? __('Evet') : __('Hayır');
        }

        if (in_array($column, self::MONEY, true) && is_numeric($value)) {
            return money((int) $value);
        }

        if (str_ends_with($column, '_at') && is_string($value) && strtotime($value) !== false) {
            return Display::dateTime(Carbon::parse($value)->timezone(config('app.timezone')));
        }

        if (str_ends_with($column, '_id') && is_numeric($value)) {
            return '#'.$value;
        }

        return Str::limit((string) $value, 200);
    }

    /** The name a log line gives its record: a setting by the title of its page, the rest as stored. */
    public static function subjectName(ActivityLog $log): ?string
    {
        if ($log->subject_type === Setting::class || $log->subject_type === (new Setting)->getMorphClass()) {
            return isset(self::SETTINGS[(string) $log->subject_label]) ? __(self::SETTINGS[$log->subject_label]) : $log->subject_label;
        }

        return $log->subject_label;
    }

    /** The changed fields in a line: "Fiyat, Stok". */
    public static function summary(ActivityLog $log): string
    {
        $columns = array_map(fn (string $column): string => self::field($column), array_keys((array) $log->changes));

        if ($columns === []) {
            return $log->event === 'cleared' ? __('Kayıtlar toptan silindi') : '';
        }

        return Str::limit(implode(', ', $columns), 90, '…');
    }

    /** The panel page of the record, null when it is gone or has no page. */
    public static function subjectUrl(ActivityLog $log): ?string
    {
        $resource = Filament::getModelResource($log->subject_type);
        $model = Relation::getMorphedModel($log->subject_type) ?? $log->subject_type;
        $subject = class_exists($model) ? $model::query()->withoutGlobalScopes()->find($log->subject_id) : null;

        if ($resource === null || $subject === null || ! $resource::hasPage('view') || ! $resource::canView($subject)) {
            return null;
        }

        return $resource::getUrl('view', ['record' => $subject], panel: 'admin');
    }
}
