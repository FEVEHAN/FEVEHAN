<?php

namespace App\Domain\Content;

use App\Domain\Settings\LocalizedText;
use App\Models\Setting;

/**
 * The contact form's topics (pages_content.py › TOPIC_OPTIONS; component
 * API › Contact Layout): the code other pages link with
 * (/iletisim/?topic=return&order_number=ORD-…) and its title. Each code
 * routes the message to its team. TOPICS are the built-in ones; the panel
 * (Ayarlar › Sayfa Listeleri) may rename, reorder, add or remove them in
 * the setting "contact_topics" (a list of {code, title: {tr, en}}); the
 * topic "other" always stays, last.
 */
final class ContactTopics
{
    /** The setting the panel saves its topics in. */
    public const SETTING = 'contact_topics';

    /** The topic every other message falls back to. */
    public const FALLBACK = 'other';

    /** @var array<string, string> code => Turkish title (the translation key) */
    public const TOPICS = [
        'order' => 'Sipariş ve Kargo',
        'return' => 'İade ve Değişim',
        'payment' => 'Ödeme ve Fatura',
        'product' => 'Ürün Bilgisi',
        'review' => 'Değerlendirme ve Fotoğraf',
        'safety' => 'Ürün Güvenliği',
        'campaign' => 'Kampanya ve İndirim',
        'loyalty' => 'Puan ve Üyelik',
        'corporate' => 'Kurumsal Hediye ve Mekân Kokulandırma',
        'accessibility' => 'Erişilebilirlik Geri Bildirimi',
        'other' => 'Diğer',
    ];

    /**
     * code => title in the page's language: the panel's list, else TOPICS.
     *
     * @return array<string, string>
     */
    public static function all(): array
    {
        $stored = Setting::get(self::SETTING);
        $topics = [];

        if (is_array($stored)) {
            foreach ($stored as $topic) {
                $code = is_array($topic) ? (string) ($topic['code'] ?? '') : '';
                $title = is_array($topic) ? LocalizedText::of($topic['title'] ?? '') : '';

                if ($code !== '' && $title !== '' && $code !== self::FALLBACK) {
                    $topics[$code] = $title;
                }
            }
        }

        if ($topics === []) {
            return array_map(fn (string $title): string => __($title), self::TOPICS);
        }

        $other = collect((array) $stored)->first(fn (mixed $topic): bool => is_array($topic) && ($topic['code'] ?? null) === self::FALLBACK);

        return $topics + [self::FALLBACK => $other ? (LocalizedText::of($other['title'] ?? '') ?: __(self::TOPICS[self::FALLBACK])) : __(self::TOPICS[self::FALLBACK])];
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::all());
    }

    /**
     * code => title in the page's language, for <x-select :options>.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return self::all();
    }

    public static function label(?string $code): ?string
    {
        return self::all()[$code] ?? null;
    }

    /** A code from the address (?topic=), or null when it is not one. */
    public static function fromQuery(mixed $code): ?string
    {
        return is_string($code) && isset(self::all()[$code]) ? $code : null;
    }
}
