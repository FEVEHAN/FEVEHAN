<?php

namespace App\Domain\Content\Blog;

use App\Models\Author;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Product;
use App\Models\ScentFamily;
use App\Models\ScentNote;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The blog's reading side (pages_content.py › journal, blog_category,
 * blog_author, article): published posts with what a card shows,
 * the topics and tags in use, the products the posts talk about and the
 * workshop team. One instance per request; each list is read once.
 */
final class Blog
{
    /** Cards per page under the newest post (journal) and on topic, tag and author pages. */
    public const PER_PAGE = 6;

    /** Posts in the journal's “Çok Okunanlar”. */
    public const MOST_READ = 4;

    /** Products in a “Yazılarda Geçen Ürünler” row. */
    public const PRODUCTS = 4;

    /** @var array<string, mixed> */
    private array $memo = [];

    /**
     * Published posts, newest first, with what a card reads.
     *
     * @return Builder<BlogPost>
     */
    public function posts(): Builder
    {
        return BlogPost::query()
            ->latestPublished()
            ->with(['category', 'author']);
    }

    /**
     * The topics in their order, each with its number of published posts
     * (posts_count).
     *
     * @return Collection<int, BlogCategory>
     */
    public function topics(): Collection
    {
        return $this->remember('topics', fn (): Collection => BlogCategory::query()
            ->withCount(['posts' => fn (Builder $posts) => $posts->published()])
            ->orderBy('sort')
            ->orderBy('id')
            ->get());
    }

    /**
     * The products the given posts talk about, in post order and each post's
     * own order, once each, on sale only.
     *
     * @param  iterable<BlogPost>  $posts
     * @return Collection<int, Product>
     */
    public function productsOf(iterable $posts, int $limit = self::PRODUCTS, bool $leadOnly = false): Collection
    {
        $ids = collect($posts)->map(fn (BlogPost $post): int => (int) $post->getKey())->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        $links = DB::table('blog_post_product')
            ->whereIn('blog_post_id', $ids)
            ->orderBy('sort')
            ->get(['blog_post_id', 'product_id', 'sort'])
            ->groupBy('blog_post_id');

        $order = $ids->flatMap(function (int $id) use ($links, $leadOnly): array {
            $products = collect($links->get($id, []))->pluck('product_id');

            return ($leadOnly ? $products->take(1) : $products)->all();
        })->unique()->values();

        $products = Product::query()
            ->visible()
            ->withCardData()
            ->whereIn('id', $order)
            ->get()
            ->keyBy('id');

        return $order->map(fn (int $id): ?Product => $products->get($id))->filter()->take($limit)->values();
    }

    /**
     * The people of the workshop team (journal “Kim Yazıyor?”, the author
     * page, about): name, role, text and initials, from the first author
     * that lists its members.
     *
     * @return Collection<int, array{name: string, role: string, text: string, initials: string}>
     */
    public function team(): Collection
    {
        return $this->remember('team.'.app()->getLocale(), function (): Collection {
            $author = Author::query()->orderBy('sort')->orderBy('id')->get()
                ->first(fn (Author $author): bool => filled($author->members));

            return self::members($author);
        });
    }

    /**
     * An author's members in the page's language.
     *
     * @return Collection<int, array{name: string, role: string, text: string, initials: string}>
     */
    public static function members(?Author $author): Collection
    {
        return collect($author?->members ?? [])
            ->filter(fn (mixed $member): bool => is_array($member) && filled($member['name'] ?? null))
            ->map(fn (array $member): array => [
                'name' => (string) $member['name'],
                'role' => (string) ($member['role'] ?? ''),
                'text' => (string) ($member['text'] ?? ''),
                'initials' => self::initials((string) $member['name']),
            ])
            ->values();
    }

    /** “Deniz Aydın” → “DA”, “Atölye Ekibi” → “AE”. */
    public static function initials(string $name): string
    {
        return collect(preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY))
            ->take(2)
            ->map(fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)))
            ->implode('');
    }

    /** Scent notes in the glossary (topic cards, journal tiles, about). */
    public function noteCount(): int
    {
        return $this->remember('notes', fn (): int => ScentNote::query()->count());
    }

    /** Scent families (journal's glossary tile). */
    public function familyCount(): int
    {
        return $this->remember('families', fn (): int => ScentFamily::query()->count());
    }

    /**
     * schema.org Blog of a list of posts (journal, topic, tag).
     *
     * @param  iterable<BlogPost>  $posts
     * @return array<string, mixed>
     */
    public static function jsonLd(string $name, string $url, iterable $posts): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'Blog',
            'name' => $name,
            'url' => $url,
            'blogPost' => collect($posts)->map(fn (BlogPost $post): array => [
                '@type' => 'BlogPosting',
                'headline' => $post->title,
                'datePublished' => $post->published_at?->toDateString(),
                'author' => ['@type' => 'Organization', 'name' => $post->author?->name ?? __('Atölye Ekibi')],
            ])->values()->all(),
        ];
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function remember(string $key, Closure $callback): mixed
    {
        if (! array_key_exists($key, $this->memo)) {
            $this->memo[$key] = $callback();
        }

        return $this->memo[$key];
    }
}
