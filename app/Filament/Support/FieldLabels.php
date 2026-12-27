<?php

namespace App\Filament\Support;

use Illuminate\Support\Str;

/**
 * Turkish names for fields and entries that carry no label of their own.
 * Filament would read the field name as English ("Hero slides", "Role");
 * most of those names are only for screen readers, which would then read
 * English words in a Turkish panel. A label set on a field wins over these.
 */
final class FieldLabels
{
    /** @var array<string, string> the last part of the field name => its Turkish label */
    private const NAMES = [
        'answer' => 'Yanıt',
        'banks' => 'Banka Hesapları',
        'carriers' => 'Kargo Firmaları',
        'claims' => 'Ürün Beyanları',
        'contact_topics' => 'İletişim Konuları',
        'corporate_tiers' => 'Kurumsal Kademeler',
        'currencies' => 'Para Birimleri',
        'de' => 'Almanca',
        'en' => 'İngilizce',
        'events' => 'Hareketler',
        'events_packages' => 'Etkinlik Paketleri',
        'faq' => 'Sık Sorulan Sorular',
        'fr' => 'Fransızca',
        'gallery' => 'Galeri',
        'groups' => 'Gruplar',
        'hero_slides' => 'Ana Sayfa Slaytları',
        'history' => 'Geçmiş',
        'incidents' => 'Olaylar',
        'items' => 'Ürünler',
        'jobs' => 'Açık Pozisyonlar',
        'line' => 'Satır',
        'maintenance' => 'Bakım',
        'members' => 'Ekip Üyeleri',
        'mode' => 'Gösterim Biçimi',
        'nl' => 'Felemenkçe',
        'open' => 'Açık',
        'pairs' => 'Uyumlu Kokular',
        'past' => 'Geçmiş',
        'payments' => 'Ödeme Kayıtları',
        'press_sets' => 'Basın Setleri',
        'products' => 'Ürünler',
        'regions' => 'Bölgeler',
        'role' => 'Rol',
        'rows' => 'Satırlar',
        'scent_note_id' => 'Koku Notası',
        'shipments' => 'Kargo Paketleri',
        'space_packages' => 'Mekân Paketleri',
        'stockists' => 'Satış Noktaları',
        'tiers' => 'Kademeler',
        'topic_guides' => 'Konu Rehberleri',
        'tr' => 'Türkçe',
        'variants' => 'Boylar',
    ];

    public static function for(string $name): ?string
    {
        $label = self::NAMES[Str::afterLast($name, '.')] ?? null;

        return $label === null ? null : __($label);
    }
}
