<?php

namespace App\Domain\Content\Pages;

use App\Domain\Content\Blog\Blog;
use App\Domain\Content\Faq;
use App\Domain\Content\HelpLists;
use App\Domain\Content\LinkTargets;
use App\Domain\Settings\LocalizedText;
use App\Domain\Status\Health;
use App\Domain\Status\StatusBoard;
use App\Models\Page;
use App\Models\Setting;
use App\View\Storefront;
use Illuminate\Http\Request;

/**
 * The help centre (pages_info.py › help): quick actions, the topics with
 * three links each, the most asked questions (the FAQ's first group, with
 * their FAQPage JSON-LD), the channels with the system status, and every
 * legal text.
 */
class HelpPage implements ContentPage
{
    /** Legal texts in the order the help centre and the site map list them: route name => title. */
    public const LEGAL = [
        'legal' => 'Mesafeli Satış Sözleşmesi',
        'pre-information' => 'Ön Bilgilendirme Formu',
        'membership-agreement' => 'Üyelik Sözleşmesi',
        'terms' => 'Kullanım Koşulları',
        'privacy-policy' => 'Gizlilik Politikası',
        'privacy' => 'KVKK Aydınlatma Metni',
        'kvkk-request' => 'KVKK Başvuru Formu',
        'cookie-policy' => 'Çerez Politikası',
        'cookie-preferences' => 'Çerez Tercihleri',
        'marketing-consent' => 'Ticari Elektronik İleti İzni',
        'campaign-terms' => 'Kampanya Katılım Koşulları',
        'gift-card-terms' => 'Hediye Kartı Kullanım Koşulları',
        'giveaway-terms' => 'Çekiliş Katılım Koşulları',
        'review-rules' => 'Değerlendirme ve Yorum Kuralları',
        'information-society' => 'Bilgi Toplumu Hizmetleri',
        'accessibility-statement' => 'Erişilebilirlik Beyanı',
        'candidate-privacy' => 'Çalışan Adayı Aydınlatma Metni',
        'product-safety' => 'Ürün Güvenliği',
    ];

    /**
     * The setting the panel saves its lists in (İçerik › Yardım Merkezi):
     * searches (list of {text}), quick (list of {icon, title, text, route,
     * anchor}) and topics (list of {icon, title, links: list of {title,
     * route, anchor}}); texts are {tr, en}. A list that is not saved stays
     * as the page builds it.
     */
    public const SETTING = 'help_center';

    public function __construct(
        private Faq $faq,
        private Blog $blog,
        private Storefront $storefront,
        private StatusBoard $status,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function data(Request $request): array
    {
        $questions = collect($this->faq->groups()->first()['items'] ?? []);
        $health = $this->status->overall();
        $days = (int) config('shop.return_days');

        $stored = (array) Setting::get(self::SETTING);

        return [
            'searches' => $this->storedSearches($stored) ?? array_map(fn (string $text): string => __($text), HelpLists::searches()),
            'quick' => $this->storedQuick($stored) ?? array_map(fn (array $card): array => [$card[0], __($card[1]), __($card[2], ['days' => $days]), route($card[3])], HelpLists::quick()),
            'topics' => $this->storedTopics($stored) ?? array_map(fn (array $topic): array => [
                $topic[0],
                __($topic[1]),
                array_map(fn (array $link): array => [__($link[0]), route($link[1]).(isset($link[2]) ? '#'.$link[2] : '')], $topic[2]),
            ], HelpLists::topics()),
            'tokens' => [],
            'questions' => $questions,
            'faqLd' => Faq::jsonLd($questions),
            'channels' => [
                $this->storefront->channel('whatsapp', __('Genellikle 1 saat içinde yanıt')),
                $this->storefront->channel('phone'),
                $this->storefront->channel('mail'),
            ],
            'health' => [
                'tone' => $health->value,
                'text' => $health === Health::Operational ? __('Tüm sistemler çalışıyor') : ($this->status->notice()['title'] ?? $health->label()),
            ],
            'agreements' => self::legalLinks(Page::AGREEMENTS),
            'policies' => self::legalLinks(Page::POLICIES),
        ];
    }

    /**
     * The agreements or the policies that are open, as links in LEGAL's order.
     *
     * @param  list<string>  $keys
     * @return list<array{0: string, 1: string}>
     */
    public static function legalLinks(array $keys): array
    {
        return collect(self::LEGAL)->only(array_intersect($keys, Page::openLegalKeys()))
            ->map(fn (string $title, string $route): array => [__($title), route($route)])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $stored
     * @return list<string>|null
     */
    private function storedSearches(array $stored): ?array
    {
        $searches = collect((array) ($stored['searches'] ?? []))
            ->map(fn (mixed $search): string => LocalizedText::of(is_array($search) ? ($search['text'] ?? '') : ''))
            ->filter()
            ->values()
            ->all();

        return $searches !== [] ? $searches : null;
    }

    /**
     * @param  array<string, mixed>  $stored
     * @return list<array{0: string, 1: string, 2: string, 3: string}>|null
     */
    private function storedQuick(array $stored): ?array
    {
        $cards = collect((array) ($stored['quick'] ?? []))
            ->map(fn (mixed $card): ?array => is_array($card) && ($href = LinkTargets::url($card['route'] ?? null, $card['anchor'] ?? null)) !== null
                ? [(string) ($card['icon'] ?? 'message'), LocalizedText::of($card['title'] ?? ''), LocalizedText::of($card['text'] ?? ''), $href]
                : null)
            ->filter(fn (?array $card): bool => $card !== null && $card[1] !== '')
            ->values()
            ->all();

        return $cards !== [] ? $cards : null;
    }

    /**
     * @param  array<string, mixed>  $stored
     * @return list<array{0: string, 1: string, 2: list<array{0: string, 1: string}>}>|null
     */
    private function storedTopics(array $stored): ?array
    {
        $topics = collect((array) ($stored['topics'] ?? []))
            ->map(fn (mixed $topic): ?array => is_array($topic)
                ? [(string) ($topic['icon'] ?? 'help'), LocalizedText::of($topic['title'] ?? ''), collect((array) ($topic['links'] ?? []))
                    ->map(fn (mixed $link): ?array => is_array($link) && ($href = LinkTargets::url($link['route'] ?? null, $link['anchor'] ?? null)) !== null
                        ? [LocalizedText::of($link['title'] ?? ''), $href]
                        : null)
                    ->filter(fn (?array $link): bool => $link !== null && $link[0] !== '')
                    ->values()
                    ->all()]
                : null)
            ->filter(fn (?array $topic): bool => $topic !== null && $topic[1] !== '' && $topic[2] !== [])
            ->values()
            ->all();

        return $topics !== [] ? $topics : null;
    }
}
