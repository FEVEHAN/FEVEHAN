<?php

namespace App\Filament\Support;

use App\Domain\Orders\StorePickup;
use App\Filament\Resources\Shared\Display;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Support\Localization\Locales;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use ReflectionEnum;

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
            'restored' => __('Geri Yüklendi'),
            'force_deleted' => __('Kalıcı Silindi'),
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
        'alt_tone' => 'İkinci Ton',
        'answer' => 'Yanıt',
        'answered_at' => 'Yanıt Tarihi',
        'attachments' => 'Ekler',
        'audiences' => 'Kime',
        'author_id' => 'Yazar',
        'author_name' => 'Görünen Ad',
        'availability' => 'Satış Durumu',
        'available_at' => 'Satışa Çıkış Tarihi',
        'avatar' => 'Görsel',
        'badge' => 'Rozet',
        'balance' => 'Bakiye',
        'billed_for' => 'Fatura Dönemi',
        'billing_address' => 'Fatura Adresi',
        'bio' => 'Biyografi',
        'birth_date' => 'Doğum Günü',
        'birth_date_set_at' => 'Doğum Günü Kayıt Zamanı',
        'blog_category_id' => 'Blog Kategorisi',
        'body' => 'Metin',
        'budget_per_person' => 'Kişi Başı Bütçe',
        'burn_time' => 'Yanma Süresi',
        'button_label' => 'Düğme Metni',
        'button_url' => 'Düğme Adresi',
        'cancel_reason' => 'İptal Nedeni',
        'cancelled_at' => 'İptal Tarihi',
        'carrier' => 'Kargo Firması',
        'category_id' => 'Kategori',
        'closed_at' => 'Kapatıldı',
        'cod_fee' => 'Kapıda Ödeme Ücreti',
        'code' => 'Kod',
        'company' => 'Şirket',
        'compare_at_price' => 'İndirimden Önceki Fiyat',
        'confirmed_at' => 'Onay Tarihi',
        'consented_at' => 'İzin Tarihi',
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
        'customer_number' => 'Müşteri No',
        'data' => 'Veri',
        'declaration' => 'Beyan',
        'default_on' => 'Varsayılan Açık',
        'deleted_at' => 'Silinme Zamanı',
        'deletion_note' => 'Silme Notu',
        'deletion_reason' => 'Silme Nedeni',
        'deletion_requested_at' => 'Hesap Silme Talebi',
        'deliver_at' => 'Gönderim Tarihi',
        'delivered_at' => 'Teslim Edilme Zamanı',
        'delivery_date' => 'Teslim Tarihi',
        'delivery_note' => 'Teslimat Notu',
        'delivery_rating' => 'Teslimat Puanı',
        'description' => 'Açıklama',
        'details' => 'Ayrıntılar',
        'discount' => 'İndirim',
        'discount_total' => 'İndirim',
        'due_at' => 'Son Gün',
        'effective_at' => 'Yürürlük Tarihi',
        'email' => 'E-posta',
        'email_verified_at' => 'E-posta Doğrulama Zamanı',
        'ends_at' => 'Bitiş',
        'estimated_delivery_from' => 'Tahmini Teslim (en erken)',
        'estimated_delivery_to' => 'Tahmini Teslim (en geç)',
        'excerpt' => 'Özet',
        'expires_at' => 'Son Kullanma',
        'faq' => 'Sık Sorulan Sorular',
        'finalized_at' => 'Kesinleşme Zamanı',
        'finished_at' => 'Gönderim Bitişi',
        'first_name' => 'Ad',
        'first_order_item_id' => 'İlk Sipariş Kalemi',
        'ga_client_id' => 'Analitik Kimliği',
        'ga_purchase_sent_at' => 'Analitik Satış Bildirimi',
        'gift_card_amount' => 'Hediye Kartına Dönen Tutar',
        'gift_card_total' => 'Hediye Kartı Tutarı',
        'gift_message' => 'Hediye Mesajı',
        'gift_receipt' => 'Hediye Fişi',
        'gift_receipt_email' => 'Hediye Fişi E-postası',
        'gift_receipt_id' => 'Hediye Fişi',
        'gift_wrap' => 'Hediye Paketi',
        'gift_wrap_total' => 'Hediye Paketi Ücreti',
        'grand_total' => 'Genel Toplam',
        'guide' => 'Rehber',
        'has_email_authentication' => 'E-posta Doğrulama Kodları',
        'heading' => 'Başlık',
        'helpful_count' => 'Yararlı Bulan',
        'history' => 'Geçmiş',
        'icon' => 'Simge',
        'id' => 'No',
        'image' => 'Görsel',
        'image_alt' => 'Görsel Açıklaması',
        'initial_amount' => 'İlk Tutar',
        'inspect_by' => 'Kontrol Son Günü',
        'installment_fee' => 'Taksit Farkı',
        'intensity' => 'Yoğunluk',
        'interests' => 'İlgi Alanları',
        'interval_months' => 'Sıklık (ay)',
        'invoice_number' => 'Fatura No',
        'invoice_url' => 'Fatura Bağlantısı',
        'invoiced_at' => 'Fatura Tarihi',
        'ip_address' => 'IP Adresi',
        'is_active' => 'Etkin',
        'is_admin' => 'Panel Kullanıcısı',
        'is_combinable' => 'Başka Kuponla Birleşir',
        'is_default' => 'Varsayılan',
        'is_featured' => 'Öne Çıkan',
        'is_personalizable' => 'Kişiye Özel Etiket',
        'is_published' => 'Yayında',
        'is_subscribable' => 'Abonelikle Alınabilir',
        'is_verified' => 'Doğrulanmış Alıcı',
        'key' => 'Anahtar',
        'kind_name' => 'Kart Türü Adı',
        'last_login_at' => 'Son Giriş',
        'last_name' => 'Soyad',
        'lead' => 'Giriş Cümlesi',
        'locale' => 'Dil',
        'logo_print' => 'Logo Baskısı',
        'low_stock_threshold' => 'Kritik Eşik',
        'marketing_consent' => 'Ticari İleti İzni',
        'marketing_consented_at' => 'İzin Tarihi',
        'marketing_email' => 'E-posta İzni',
        'marketing_phone' => 'Arama İzni',
        'marketing_sms' => 'SMS İzni',
        'max_discount' => 'En Çok İndirim',
        'max_installments' => 'En Çok Taksit',
        'media_after' => 'Kaçıncı Bloktan Sonra',
        'members' => 'Ekip',
        'message' => 'Mesaj',
        'min_basket' => 'En Az Sepet',
        'name' => 'Ad',
        'neighbours' => 'Komşu Kokular',
        'next_date' => 'Sonraki Tarih',
        'next_delivery_at' => 'Sonraki Teslimat',
        'notes' => 'Örnek Notalar',
        'notes_summary' => 'Nota Özeti',
        'notification_preferences' => 'Bildirim Tercihleri',
        'number' => 'Numara',
        'occasions' => 'Hediye ve Özel Gün',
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
        'pickup_point' => 'Teslimat Noktası',
        'placed_at' => 'Sipariş Tarihi',
        'points_rate' => 'Puan Oranı',
        'points_used' => 'Kullanılan Puan',
        'points_value' => 'Puan Değeri',
        'preferences' => 'Tercihler',
        'preheader' => 'Ön İzleme Metni',
        'price' => 'Fiyat',
        'product_id' => 'Ürün',
        'product_ids' => 'Ürünler',
        'product_type_id' => 'Ürün Türü',
        'product_types' => 'Geçerli Ürün Türleri',
        'product_variant_id' => 'Ürün Boyutu',
        'products' => 'Ürünler',
        'published_at' => 'Yayın Zamanı',
        'quantity' => 'Adet',
        'question' => 'Soru',
        'rating' => 'Puan',
        'rating_avg' => 'Puan Ortalaması',
        'rating_count' => 'Puan Sayısı',
        'reading_minutes' => 'Okuma Süresi (dakika)',
        'reason' => 'Neden',
        'reason_note' => 'Neden Notu',
        'received_at' => 'Teslim Alma Zamanı',
        'recipient_email' => 'Alıcı E-postası',
        'recipient_name' => 'Alıcı Adı',
        'recipient_phone' => 'Alıcı Telefonu',
        'recipients_total' => 'Alıcı',
        'referral_code' => 'Davet Kodu',
        'referred_by_id' => 'Davet Eden',
        'refund_amount' => 'İade Tutarı',
        'refund_to' => 'Para Nereye',
        'refunded_at' => 'İade Tarihi',
        'reject_reason' => 'Ret Gerekçesi',
        'relation' => 'Şirketle İlişkisi',
        'replied_at' => 'Yanıt Tarihi',
        'reply' => 'Mağaza Yanıtı',
        'reply_by' => 'Yanıt Yolu',
        'requests' => 'Talepler',
        'resolution' => 'Çözüm',
        'return_code' => 'İade Kodu',
        'return_code_expires_at' => 'İade Kodu Son Kullanma',
        'return_method' => 'İade Yolu',
        'reviewer' => 'Denetleyen',
        'revised_at' => 'Güncelleme Tarihi',
        'reward_coupon_id' => 'Ödül Kuponu',
        'rewarded_points' => 'Ödül Puanı',
        'role' => 'Rol',
        'rooms' => 'Uygun Odalar',
        'sales_90d' => 'Son 90 Gün Satış',
        'scent_family_id' => 'Koku',
        'scent_id' => 'Koku Koleksiyonu',
        'scent_profile' => 'Koku Profili',
        'scheduled_at' => 'Planlanan Zaman',
        'sections' => 'Bölümler',
        'sender_name' => 'Gönderen',
        'sent_by' => 'Gönderen',
        'seo_description' => 'SEO Açıklaması',
        'seo_title' => 'SEO Başlığı',
        'shape' => 'Maket Biçimi',
        'shelf' => 'Raf Yeri',
        'shipped_at' => 'Kargolanma Zamanı',
        'shipping_address' => 'Teslimat Adresi',
        'shipping_method' => 'Kargo Yöntemi',
        'shipping_total' => 'Kargo Ücreti',
        'single_use' => 'Tek Kullanımlık',
        'size_code' => 'Boy Kodu',
        'sku' => 'Stok Kodu (SKU)',
        'slug' => 'Adres',
        'sort' => 'Sıralama',
        'source' => 'Kaynak',
        'source_label' => 'Kaynak Adı',
        'spread' => 'Yayılım',
        'started_at' => 'Başlangıç Tarihi',
        'starts_at' => 'Başlangıç',
        'status' => 'Durum',
        'stock' => 'Stok',
        'subject' => 'E-posta Konusu',
        'subscription_id' => 'Abonelik',
        'subtotal' => 'Ara Toplam',
        'summary' => 'Kısa Özet',
        'tax_total' => 'KDV',
        'terms' => 'Koşullar',
        'tier' => 'Kademe',
        'title' => 'Başlık',
        'token' => 'Anahtar Kodu',
        'tone' => 'Maket Tonu',
        'topic' => 'Konu',
        'tracking_number' => 'Takip No',
        'transfer_discount' => 'Havale İndirimi',
        'transfer_due_at' => 'Son Ödeme Günü',
        'type' => 'Tür',
        'unhelpful_count' => 'Yararlı Bulmayan',
        'unsubscribed_at' => 'Ayrılma Tarihi',
        'updated_at' => 'Güncellenme Zamanı',
        'updated_label' => 'Güncelleme Etiketi',
        'usage_limit' => 'Kullanım Sınırı',
        'used_count' => 'Kullanım',
        'user_id' => 'Müşteri',
        'value' => 'Değer',
        'variant_name' => 'Boy',
        'version' => 'Sürüm',
        'video' => 'Video',
        'view_count' => 'Görüntülenme',
        'warmth' => 'Sıcaklık',
        'weight' => 'Ağırlık',
        'weight_grams' => 'Ağırlık',
    ];

    /** Setting rows by the key they are stored with, in the words of the settings pages. */
    private const SETTINGS = [
        'announcement' => 'Duyuru Çubuğu', 'mega' => 'Mega Menü', 'popular_searches' => 'Popüler Aramalar',
        'season' => 'Sezon', 'checkout' => 'Teslimat ve Taksit', 'identity' => 'Marka', 'regional' => 'Bölge', 'contact_topics' => 'İletişim Konuları',
        'topic_guides' => 'Konu Rehberleri', 'press_sets' => 'Basın Setleri', 'engraving_products' => 'Kişiye Özel Etiketli Ürünler', 'refill_program' => 'Dolum Programı',
        'help_center' => 'Yardım Merkezi', 'rules' => 'Satış Kuralları', 'channels' => 'Bağlantılar ve E-posta', 'faq' => 'Sık Sorulan Sorular', 'careers.jobs' => 'Açık Pozisyonlar',
        'box_builder' => 'Kendi Setinizi Oluşturun', 'stockists' => 'Satış Noktaları', 'recalls' => 'Geri Çağırmalar', 'early_access' => 'Erken Erişim', 'sustainability' => 'Çevre Oranları',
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
    private const MONEY = ['price', 'compare_at_price', 'balance', 'initial_amount', 'grand_total', 'subtotal', 'discount', 'discount_total', 'shipping_total', 'tax_total', 'cod_fee', 'installment_fee', 'gift_card_total', 'gift_card_amount', 'gift_wrap_total', 'refund_amount', 'transfer_discount', 'points_value', 'min_basket', 'max_discount', 'budget_per_person'];

    /** A column in the words the panel shows it with ("grand_total" → "Genel Toplam"). */
    public static function field(string $column): string
    {
        return isset(self::FIELDS[$column]) ? __(self::FIELDS[$column]) : __(Str::headline($column));
    }

    /**
     * What a staff member reads for a changed value: money in TL, yes/no, a
     * day or a date and time, a list, a two-language text per language, an
     * enum and a carrier by their names, "Boş" for nothing. $subject is the
     * record's model (or its morph name): its casts name the enums.
     */
    public static function value(string $column, mixed $value, ?string $subject = null): string
    {
        if ($value === null || $value === '' || $value === []) {
            return __('Boş');
        }

        if (is_string($value) && in_array($value[0], ['{', '['], true)) {
            return self::structured($value);
        }

        if (($label = self::enumLabel($subject, $column, $value)) !== null) {
            return $label;
        }

        if ($column === 'carrier' && is_string($value)) {
            return $value === StorePickup::METHOD ? __('Mağazadan Teslim') : (string) config('shop.carriers.'.$value, $value);
        }

        if (is_string($value) && isset(self::WORDS[$value])) {
            return __(self::WORDS[$value]);
        }

        if ($column === 'key' && isset(self::SETTINGS[$value])) {
            return __(self::SETTINGS[$value]);
        }

        if (is_array($value)) {
            return self::listed($value);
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

        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}(?:[ T](\d{2}:\d{2}:\d{2}))?$/', $value, $moment) === 1) {
            return ($moment[1] ?? '00:00:00') === '00:00:00' ? (string) Display::date($value) : (string) Display::dateTime($value);
        }

        if (str_ends_with($column, '_id') && is_numeric($value)) {
            return '#'.$value;
        }

        return Str::limit(self::plain((string) $value), 200);
    }

    /**
     * A value stored as JSON: a text in the shop's languages reads per
     * language ("TR: Amber Mum · EN: Amber Candle"), a plain list as its
     * items, anything nested as "Ayrıntılı içerik". A long one arrives cut
     * (ActivityObserver keeps 300 characters): its first language's
     * beginning is still read.
     */
    private static function structured(string $json): string
    {
        if (! json_validate($json)) {
            $known = implode('|', Locales::known());

            if (preg_match('/^\{"('.$known.')":"((?:[^"\\\\]|\\\\.)*)/su', $json, $found) !== 1) {
                return __('Ayrıntılı içerik');
            }

            $body = (string) preg_replace('/(?:…|\\\\(?:u[0-9a-fA-F]{0,3})?)+$/u', '', $found[2]);
            $text = json_decode('"'.$body.'"');

            return is_string($text) && self::plain($text) !== '' ? Str::limit(self::plain($text), 160) : __('Ayrıntılı içerik');
        }

        $decoded = json_decode($json, true);

        if (! is_array($decoded)) {
            return Str::limit(self::plain((string) $decoded), 200);
        }

        $isText = $decoded !== [] && ! array_is_list($decoded)
            && array_diff(array_keys($decoded), Locales::known()) === []
            && array_filter($decoded, fn (mixed $text): bool => ! is_scalar($text) && $text !== null) === [];

        if (! $isText) {
            return self::listed($decoded);
        }

        $texts = array_filter(array_map(fn (mixed $text): string => self::plain((string) $text), $decoded), fn (string $text): bool => $text !== '');

        if ($texts === []) {
            return __('Boş');
        }

        if (count($texts) === 1 && array_key_first($texts) === Locales::DEFAULT) {
            return Str::limit((string) reset($texts), 200);
        }

        return implode(' · ', array_map(fn (string $text, string $locale): string => Str::upper($locale).': '.Str::limit($text, 120), $texts, array_keys($texts)));
    }

    /**
     * A list as its items; one that holds anything nested as "Ayrıntılı içerik".
     *
     * @param  array<array-key, mixed>  $items
     */
    private static function listed(array $items): string
    {
        if (array_filter($items, fn (mixed $item): bool => ! is_scalar($item) && $item !== null) !== [] || ! array_is_list($items)) {
            return __('Ayrıntılı içerik');
        }

        return Str::limit(implode(', ', array_map(fn (mixed $item): string => (string) $item, $items)), 200);
    }

    /** The name the panel gives an enum value, when the record's model casts the column to a named enum. */
    private static function enumLabel(?string $subject, string $column, mixed $value): ?string
    {
        $model = $subject === null ? null : (Relation::getMorphedModel($subject) ?? $subject);

        if ($model === null || ! is_subclass_of($model, Model::class) || ! (is_string($value) || is_int($value))) {
            return null;
        }

        $enum = (new $model)->getCasts()[$column] ?? null;

        if (! is_string($enum) || ! enum_exists($enum) || ! is_subclass_of($enum, BackedEnum::class) || ! is_subclass_of($enum, HasLabel::class)) {
            return null;
        }

        $backing = (string) (new ReflectionEnum($enum))->getBackingType();
        $case = $enum::tryFrom($backing === 'int' ? (int) $value : (string) $value);

        return $case === null ? null : (string) $case->getLabel();
    }

    /** A text without its markup, on one line; a new block starts after a space. */
    private static function plain(string $text): string
    {
        $spaced = (string) preg_replace('/<(?=\/?(?:p|h[1-6]|li|ul|ol|div|br|tr|td|th|table|blockquote)\b)/i', ' <', $text);

        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($spaced), ENT_QUOTES | ENT_HTML5)));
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
