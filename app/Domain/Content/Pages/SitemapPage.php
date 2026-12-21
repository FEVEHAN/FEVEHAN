<?php

namespace App\Domain\Content\Pages;

use App\Domain\Content\LinkTargets;
use App\Domain\Content\ServicePages\ServicePage;
use App\Domain\Seo\PublicAddresses;
use App\Domain\Seo\SeoCache;
use App\Enums\ProductType;
use App\Models\Author;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Models\Scent;
use App\Models\ScentFamily;
use App\Models\ScentNote;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The HTML site map (pages_info.py › sitemap; <x-sitemap>), built from the
 * same list as sitemap.xml (PublicAddresses), so the two always hold the
 * same pages: what is published, added, renamed or deleted in the panel is
 * here at once (SeoCache), and a group with nothing in it is not shown.
 *
 * PAGES only says where a fixed page stands and what it is called; the
 * title written in the panel comes first, and a public page missing from
 * PAGES still shows, at the end of Kurumsal.
 */
class SitemapPage implements ContentPage
{
    /** Fixed pages: group => [route name => title], in order. */
    private const PAGES = [
        'magaza' => [
            'home' => 'Ana Sayfa',
            'campaigns' => 'Kampanyalar',
            'outlet' => 'İndirimler',
            'scent-finder' => 'Koku Bulucu',
            'box-builder' => 'Kendi Setinizi Oluşturun',
            'discovery-program' => 'Önce Deneyin',
            'loyalty-program' => 'Puan Programı',
            'early-access' => 'Erken Erişim',
            'selection-guide' => 'Koku Seçim Rehberi',
        ],
        'hediye' => [
            'gift-guide' => 'Hediye Rehberi',
            'gift-card-balance' => 'Hediye Kartı Bakiyesi',
            'gift-wrapping' => 'Hediye Paketleme',
            'corporate-gifts' => 'Kurumsal Hediye',
            'engraving' => 'Kişiye Özel Etiket',
            'events' => 'Düğün ve Özel Günler',
        ],
        'kokular' => [
            'scents' => 'Koku Koleksiyonları',
            'scent-families' => 'Kokular',
            'scent-notes' => 'Koku Notaları',
        ],
        'blog' => [
            'journal' => 'Blog',
        ],
        'yardim' => [
            'help' => 'Yardım Merkezi',
            'shipping-returns' => 'Kargo ve İade',
            'faq' => 'Sıkça Sorulanlar',
            'installments' => 'Taksit Seçenekleri',
            'care-hub' => 'Bakım Rehberi',
            'contact' => 'İletişim',
        ],
        'kurumsal' => [
            'about' => 'Hakkımızda',
            'ingredients' => 'Malzemelerimiz ve Güvenlik',
            'sustainability' => 'Sürdürülebilirlik',
            'services' => 'Hizmetlerimiz',
            'refill-program' => 'Dolum Programı',
            'space-scenting' => 'Mekân Kokulandırma',
            'wholesale' => 'Toptan Satış',
            'recalls' => 'Güvenlik Duyuruları',
            'reviews' => 'Müşteri Yorumları',
            'newsletter' => 'Bülten',
            'press' => 'Basın',
            'careers' => 'Kariyer',
            'status' => 'Sistem Durumu',
        ],
        'magazalar' => [
            'stockists' => 'Satış Noktaları',
        ],
    ];

    /** Useful pages that search engines do not index, so not in the list of addresses. */
    private const OWN = [
        'yardim' => ['order-tracking' => 'Sipariş Takibi'],
        'hesabim' => ['login' => 'Giriş Yap', 'register' => 'Hesap Oluştur', 'orders' => 'Siparişlerim', 'wishlist' => 'Favorilerim'],
    ];

    public function __construct(private readonly PublicAddresses $addresses) {}

    /**
     * @return array{groups: list<array{key: string, title: string, links: list<array{0: string, 1: string}>}>}
     */
    public function data(Request $request): array
    {
        return ['groups' => SeoCache::remember('sitemap-page:'.app()->getLocale(), $this->addresses->ttl(...), $this->groups(...))];
    }

    /** @return list<array{key: string, title: string, links: list<array{0: string, 1: string}>}> */
    private function groups(): array
    {
        /* route name or "product:12" => the address on this host, in the page's language. */
        $urls = collect($this->addresses->cached())
            ->filter(fn (array $entry): bool => isset($entry['urls'][app()->getLocale()]))
            ->mapWithKeys(fn (array $entry): array => [$entry['key'] => $this->here($entry['urls'][app()->getLocale()])])
            ->except('sitemap');

        $records = Page::query()->published()->get()->keyBy('key');
        $fixed = fn (array $pages): array => collect($pages)
            ->filter(fn (string $title, string $name): bool => $urls->has($name))
            ->map(fn (string $title, string $name): array => [$this->title($name, $title, $records->get($name)), $urls->get($name)])
            ->values()->all();
        $own = fn (string $group): array => collect(self::OWN[$group])->map(fn (string $title, string $name): array => [__($title), route($name)])->values()->all();
        $legal = fn (array $keys): array => $fixed(collect(HelpPage::LEGAL)->only($keys)->all());

        $categories = $this->records(Category::query(), $urls);
        $products = $this->records(Product::query(), $urls)->groupBy(fn (Product $product): string => match (true) {
            in_array($product->type, [ProductType::GiftCard, ProductType::GiftSet], true) => 'hediye',
            default => (string) $this->rootOf($product, $categories),
        });
        $known = ['agreements', 'policies', ...array_merge(...array_values(array_map(array_keys(...), self::PAGES))), ...Page::legalKeys()];
        $rest = $urls->keys()->reject(fn (string $key): bool => str_contains($key, ':') || in_array($key, $known, true));

        $groups = [
            ['magaza', __('Mağaza'), [
                ...array_slice($fixed(self::PAGES['magaza']), 0, 1),
                ...$this->links($categories, $urls),
                ...array_slice($fixed(self::PAGES['magaza']), 1),
            ]],
            ...$categories->whereNull('parent_id')->map(fn (Category $category): array => [
                'urunler-'.$category->getKey(), $category->name, $this->links($products->get((string) $category->getKey(), collect()), $urls),
            ])->values()->all(),
            ['urunler', __('Diğer Ürünler'), $this->links($products->get('', collect()), $urls)],
            ['hediye', __('Hediye'), [...$this->links($products->get('hediye', collect()), $urls), ...$fixed(self::PAGES['hediye'])]],
            ['kokular', __('Kokular'), [...$fixed(self::PAGES['kokular']), ...$this->links($this->records(Scent::query(), $urls), $urls), ...$this->links($this->records(ScentFamily::query(), $urls), $urls), ...$this->links($this->records(ScentNote::query(), $urls), $urls)]],
            ['blog', __('Blog'), [
                ...$fixed(self::PAGES['blog']),
                ...$this->links($this->records(BlogCategory::query(), $urls), $urls),
                ...$this->links($this->records(BlogPost::query(), $urls), $urls, 'title'),
                ...$this->links($this->records(Author::query(), $urls), $urls),
            ]],
            ['yardim', __('Yardım'), [...$fixed(self::PAGES['yardim']), ...$own('yardim')]],
            ['kurumsal', __('Kurumsal'), [...$fixed(self::PAGES['kurumsal']), ...$fixed($rest->mapWithKeys(fn (string $name): array => [$name => LinkTargets::PAGES[$name] ?? Str::headline($name)])->all())]],
            ['magazalar', __('Satış Noktaları'), [
                ...$fixed(self::PAGES['magazalar']),
                ...collect(StockistsPage::shops())->filter(fn (array $shop): bool => $urls->has('stockist:'.$shop['key']))->map(fn (array $shop): array => [$shop['name'], $urls->get('stockist:'.$shop['key'])])->values()->all(),
            ]],
            ['hesabim', __('Hesabım'), $own('hesabim')],
            ['sozlesmeler', __('Sözleşmeler'), [...$fixed(['agreements' => 'Sözleşmelerimiz']), ...$legal(Page::AGREEMENTS)]],
            ['politikalar', __('Politikalar'), [...$fixed(['policies' => 'Politikalarımız']), ...$legal(Page::POLICIES)]],
        ];

        return array_values(array_map(
            fn (array $group): array => ['key' => $group[0], 'title' => $group[1], 'links' => $group[2]],
            array_filter($groups, fn (array $group): bool => $group[2] !== []),
        ));
    }

    /** The canonical address on the host the visitor is on. */
    private function here(string $url): string
    {
        return rtrim(url('/'), '/').parse_url($url, PHP_URL_PATH);
    }

    /** The name written in the panel, else the page's own. */
    private function title(string $name, string $title, ?Page $record): string
    {
        $written = in_array($name, Page::serviceKeys(), true) ? ServicePage::of($name, $record)->title() : (string) $record?->title;

        /* A title with a value to fill in (":name") is the page's own business. */
        return $written === '' || preg_match('/:[a-z_]+/', $written) === 1 ? __($title) : $written;
    }

    /**
     * The records of a kind that have an address, in the order of the list.
     *
     * @param  Builder<covariant Model>  $query
     * @param  Collection<string, string>  $urls
     * @return Collection<int, Model>
     */
    private function records(Builder $query, Collection $urls): Collection
    {
        $kind = Str::kebab(class_basename($query->getModel())).':';
        $order = $urls->keys()->filter(fn (string $key): bool => str_starts_with($key, $kind))->map(fn (string $key): int => (int) Str::after($key, $kind))->values();
        $found = $order->chunk(500)->flatMap(fn (Collection $ids): Collection => (clone $query)->whereKey($ids->all())->get()->toBase())->keyBy(fn (Model $record): int => (int) $record->getKey());

        return $order->map(fn (int $id): ?Model => $found->get($id))->filter()->values();
    }

    /**
     * @param  Collection<int, Model>  $records
     * @param  Collection<string, string>  $urls
     * @return list<array{0: string, 1: string}>
     */
    private function links(Collection $records, Collection $urls, string $name = 'name'): array
    {
        return $records->map(fn (Model $record): array => [(string) $record->{$name}, $urls->get(Str::kebab(class_basename($record)).':'.$record->getKey())])->values()->all();
    }

    /**
     * The top category a product stands under; null when it has none that is open.
     *
     * @param  Collection<int, Category>  $categories
     */
    private function rootOf(Product $product, Collection $categories): ?int
    {
        $category = $categories->firstWhere('id', $product->category_id);

        return $category === null ? null : (int) ($category->parent_id ?? $category->getKey());
    }
}
