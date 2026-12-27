<?php

namespace App\Domain\Catalog;

use App\Domain\Content\Faq;
use App\Domain\Content\TextOverrides;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Product;
use App\Models\ScentNote;
use App\Support\Localization\Locales;
use App\View\Storefront;
use Illuminate\Support\Facades\Cache;

/**
 * The search index the palette and the live search page load once
 * (GET /arama/dizin.json; design-system/src/search_index.py, read by
 * resources/js/modules/search.js). It holds only what the palette shows:
 * no stock and no customer data; prices are display text.
 *
 *   {"version": 1, "text": {key: string}, "groups": [[kind, label, scope, limit]],
 *    "items": [{"k", "t", "m", "e", "u", "s", "n", "i" | "v"}], "synonyms": [[word, …]]}
 *
 * A product sends its own picture (i), or without one the design
 * system's stand-in (v: "jar clay"). Keywords (s) carry the other
 * language's names too, so a Turkish word finds the product on the English
 * site. Built per language and cached until a product, category, note or
 * article changes.
 */
final class SearchIndex
{
    public const VERSION = 1;

    public function __construct(private readonly Storefront $storefront, private readonly Faq $faq) {}

    /** @return array{version: int, text: array<string, string>, groups: list<array{0: string, 1: string, 2: string, 3: int}>, items: list<array<string, string>>, synonyms: list<list<string>>} */
    public function build(): array
    {
        $locale = app()->getLocale();

        return Cache::remember('catalog.search-index.'.$locale.'.'.$this->signature(), 3600, fn (): array => [
            'version' => self::VERSION,
            'text' => $this->text(),
            'groups' => [
                ['product', __('Ürünler'), 'products', 6],
                ['collection', __('Kategoriler'), 'products', 3],
                ['note', __('Koku Notaları'), 'notes', 4],
                ['article', __('Blog Yazıları'), 'articles', 3],
                ['help', __('Yardım'), 'help', 4],
            ],
            'items' => array_values(array_map(
                fn (array $item): array => array_filter($item, fn (mixed $value): bool => $value !== null && $value !== ''),
                [...$this->products(), ...$this->collections(), ...$this->notes(), ...$this->articles(), ...$this->help()],
            )),
            'synonyms' => SearchText::synonyms(),
        ]);
    }

    /** @return array<string, string> */
    private function text(): array
    {
        return [
            'recent' => __('Son Aramalar'),
            'clear_recent' => __('Son aramaları temizle'),
            'recent_cleared' => __('Son aramalar temizlendi.'),
            'see_all' => __('“:query” için tüm sonuçlar'),
            'no_results' => __('“:query” için sonuç bulunamadı.'),
            'did_you_mean' => __('Bunu mu demek istediniz: :suggestion'),
            'results' => __(':count sonuç'),
            'one_result' => __('1 sonuç'),
            'loading' => __('Yükleniyor…'),
            'summary' => __('“:query” için :count sonuç'),
            'all_results' => __('“:query” İçin :count Sonucun Tümünü Gör'),
            'all_one' => __('“:query” İçin Sonucu Gör'),
            'why_notes' => __('Notalarında:'),
            'load_failed' => __('Öneriler yüklenemedi. Aramak için Enter’a basın.'),
        ];
    }

    /** @return list<array<string, string|null>> */
    private function products(): array
    {
        return Product::query()
            ->visible()
            ->with(['variants', 'images', 'scentFamily', 'category'])
            ->orderByDesc('sales_90d')
            ->orderBy('id')
            ->get()
            ->map(function (Product $product): array {
                $family = $product->scentFamily?->name;
                $notes = (string) $product->notes_summary;
                $image = $product->images->first();

                return [
                    'k' => 'product',
                    't' => (string) $product->name,
                    'm' => collect([$product->kind_label, $product->size_label])->filter()->implode(' · '),
                    'e' => $product->price !== null ? money((int) $product->price) : null,
                    'u' => $product->url,
                    's' => $this->keywords([
                        $family,
                        $notes,
                        $product->kind_label,
                        $product->category?->name,
                    ], $product, ['name', 'notes_summary', 'kind_name']),
                    'n' => $family !== null && $notes !== '' ? $notes : null,
                    'i' => $image?->url,
                    'v' => $image === null ? trim(($product->shape ?? '').' '.($product->tone ?? '')) : null,
                ];
            })
            ->all();
    }

    /** @return list<array<string, string|null>> */
    private function collections(): array
    {
        return Category::query()
            ->active()
            ->orderBy('parent_id')
            ->orderBy('sort')
            ->get()
            ->map(fn (Category $category): array => [
                'k' => 'collection',
                't' => (string) $category->name,
                'm' => trans_choice('{1} :count ürün|[0,*] :count ürün', $this->storefront->productCount($category), ['count' => number_text($this->storefront->productCount($category))]),
                'u' => $category->url,
                's' => $this->keywords([$category->lead], $category, ['name']),
            ])
            ->all();
    }

    /**
     * Notes: a note with its own page links to it; the others to the
     * products that carry them.
     *
     * @return list<array<string, string|null>>
     */
    private function notes(): array
    {
        $locale = app()->getLocale();

        return ScentNote::query()
            ->published()
            ->with('scentFamily')
            ->orderBy('sort')
            ->orderBy('id')
            ->get()
            ->map(fn (ScentNote $note): array => [
                'k' => 'note',
                't' => (string) $note->name,
                'm' => $note->scentFamily?->name,
                'u' => $note->hasPage()
                    ? $note->url
                    : route('search', ['q' => $locale === 'tr' ? tr_lower((string) $note->name) : mb_strtolower((string) $note->name)]),
                's' => $this->keywords([], $note, ['name']),
            ])
            ->all();
    }

    /** @return list<array<string, string|null>> */
    private function articles(): array
    {
        return BlogPost::query()
            ->latestPublished()
            ->with('category')
            ->get()
            ->map(fn (BlogPost $post): array => [
                'k' => 'article',
                't' => (string) $post->title,
                'm' => collect([$post->category?->name, __(':minutes dk', ['minutes' => number_text((int) $post->reading_minutes)])])->filter()->implode(' · '),
                'u' => $post->url,
                's' => (string) $post->excerpt,
            ])
            ->all();
    }

    /**
     * Help pages with the words people use for them, then every question
     * of the FAQ page.
     *
     * @return list<array<string, string|null>>
     */
    private function help(): array
    {
        $pages = [
            ['campaigns', __('Kampanyalar'), __('indirim kupon fırsat')],
            ['outlet', __('İndirimler'), __('indirim outlet fırsat ucuz')],
            ['gift-guide', __('Hediye Rehberi'), __('hediye fikir yılbaşı')],
            ['gift-wrapping', __('Hediye Paketleme'), __('paket not kurdele')],
            ['gift-card-balance', __('Hediye Kartı Bakiyesi'), __('bakiye sorgula kart')],
            ['corporate-gifts', __('Kurumsal Hediye'), __('firma toplu teklif logo')],
            ['order-tracking', __('Sipariş Takibi'), __('kargo nerede takip')],
            ['shipping-returns', __('Kargo ve İade'), __('kargo ücreti iade süresi değişim')],
            ['returns', __('İade Talebi'), __('iade değişim geri gönder')],
            ['faq', __('Sıkça Sorulanlar'), __('sss soru')],
            ['contact', __('İletişim'), __('telefon e-posta whatsapp adres')],
            ['ingredients', __('Malzemelerimiz ve Güvenlik'), __('alerjen ifra soya fitil')],
            ['sustainability', __('Sürdürülebilirlik ve Dolum'), __('dolum geri dönüşüm ambalaj')],
            ['scent-finder', __('Koku Bulucu'), __('test öneri hangi koku')],
            ['privacy', __('KVKK Aydınlatma Metni'), __('kişisel veri gizlilik')],
            ['cookie-policy', __('Çerez Politikası'), __('çerez cookie')],
            ['cookie-preferences', __('Çerez Tercihleri'), __('çerez izin ayar')],
            ['privacy-policy', __('Gizlilik Politikası'), __('gizlilik kişisel veri')],
            ['legal', __('Mesafeli Satış Sözleşmesi'), __('sözleşme cayma hakkı')],
            ['agreements', __('Sözleşmelerimiz'), __('sözleşme koşullar')],
            ['policies', __('Politikalarımız'), __('politika kvkk gizlilik kurallar')],
        ];

        $items = array_map(fn (array $page): array => [
            'k' => 'help',
            't' => $page[1],
            'u' => route($page[0]),
            's' => $page[2],
        ], $pages);

        foreach ($this->faq->groups() as $group) {
            foreach ($group['items'] as $question) {
                $items[] = [
                    'k' => 'help',
                    't' => $question['question'],
                    'm' => __('Sıkça Sorulanlar'),
                    'u' => route('faq').'#'.$group['id'],
                ];
            }
        }

        return $items;
    }

    /**
     * The keywords line: the given words, then the record's names in the
     * other languages (a Turkish word finds it on the English site).
     *
     * @param  list<string|null>  $words
     * @param  list<string>  $translated
     */
    private function keywords(array $words, object $record, array $translated): string
    {
        $locale = app()->getLocale();
        $others = [];

        foreach ($translated as $key) {
            foreach ($record->getTranslations($key) as $code => $value) {
                if ($code !== $locale && is_string($value) && $value !== '') {
                    $others[] = $value;
                }
            }
        }

        return trim(implode(' ', array_unique(array_filter([...$words, ...$others], fn (mixed $word): bool => is_string($word) && $word !== ''))));
    }

    /** Changes when anything the index shows changes. */
    private function signature(): string
    {
        return md5(implode('|', [
            Product::query()->max('updated_at'),
            Product::query()->count(),
            Category::query()->max('updated_at'),
            ScentNote::query()->max('updated_at'),
            BlogPost::query()->max('updated_at'),
            BlogPost::query()->published()->count(),
            implode(',', Locales::all()),
            json_encode(SearchText::synonyms()),
            TextOverrides::version(),
        ]));
    }
}
