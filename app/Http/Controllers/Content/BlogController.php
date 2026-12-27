<?php

namespace App\Http\Controllers\Content;

use App\Domain\Content\Blog\ArticleBody;
use App\Domain\Content\Blog\Blog;
use App\Domain\Content\Blog\TopicGuides;
use App\Domain\Content\RecordHelpfulVote;
use App\Enums\ProductType;
use App\Http\Controllers\Content\Concerns\MarksPrivatePages;
use App\Http\Controllers\Controller;
use App\Http\Requests\Content\HelpfulRequest;
use App\Models\Author;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * The blog (pages_content.py): the journal, a topic, a tag, the author and
 * an article. Posts, topics and authors share /blog/<slug>/
 * (BlogPost::findInBlog()). An address written with the other language's
 * slug answers 200 in the language of the address (no redirect); the
 * canonical address, the language switch and hreflang follow the record's
 * slug in each language.
 */
class BlogController extends Controller
{
    use MarksPrivatePages;

    public function __construct(private readonly Blog $blog) {}

    /** The journal (decision 0101): the newest large, the most read, the rest in pages. */
    public function index(Request $request): View
    {
        $page = self::pageNumber($request);
        $lead = $this->blog->posts()->first();
        $rest = $this->blog->posts()->when($lead, fn ($query) => $query->whereKeyNot($lead->getKey()));
        $latest = $this->paginate($rest, $page, route('journal'));
        abort_if($page > 1 && $latest->isEmpty(), 404);

        $shown = collect([$lead])->merge($latest->items())->filter();
        $mostRead = $page === 1
            ? $this->blog->posts()->whereKeyNot($shown->map->getKey()->all())->reorder()->orderByDesc('view_count')->orderByDesc('published_at')->limit(Blog::MOST_READ)->get()
            : collect();

        return view('pages.content.journal', [
            'lead' => $page === 1 ? $lead : null,
            'latest' => $latest,
            'mostRead' => $mostRead,
            'topics' => $this->blog->topics(),
            'team' => $this->blog->team(),
            'noteCount' => $this->blog->noteCount(),
            'familyCount' => $this->blog->familyCount(),
            'products' => $this->blog->productsOf($this->blog->posts()->limit(Blog::PER_PAGE * 2)->get()),
            'listed' => $this->blog->posts()->limit(50)->get(),
            'robots' => $page > 1 || $lead === null ? 'noindex, follow' : null,
        ]);
    }

    /** /blog/<slug>/: an article, a topic or the author. */
    public function show(Request $request, string $slug): Response
    {
        $model = BlogPost::findInBlog($slug);

        if ($model instanceof BlogPost && ($model->published_at === null || $model->published_at->isFuture())) {
            $model = null;
        }

        abort_if($model === null, 404);

        /* The canonical address, the language switch and hreflang: the record's slug in each language, whichever slug the address was written with. */
        $request->route()->setParameter('slug', $model);

        $view = match (true) {
            $model instanceof BlogPost => $this->article($model),
            $model instanceof BlogCategory => $this->topic($request, $model),
            $model instanceof Author => $this->author($request, $model),
        };

        return $this->markPrivate($request, response($view));
    }

    /** “Bu yazı işinize yaradı mı?” on an article. */
    public function helpful(HelpfulRequest $request, RecordHelpfulVote $record, string $slug): JsonResponse|RedirectResponse
    {
        $post = BlogPost::findBySlug($slug);
        abort_if($post === null || $post->published_at === null || $post->published_at->isFuture(), 404);

        $record('blog-post:'.$post->getKey(), $request->isHelpful(), $request);

        if ($request->expectsJson()) {
            return response()->json(['recorded' => true]);
        }

        return redirect()->route('blog', $post, 303)->with('helpful', true);
    }

    private function article(BlogPost $post): View
    {
        $post->loadMissing(['category', 'author']);
        $products = $post->products()->visible()->withCardData()->get();
        $inline = $products->first(fn (Product $product): bool => (bool) $product->pivot->is_inline);
        $reviewer = $post->reviewer ? Blog::members($post->author)->firstWhere('name', $post->reviewer) : null;

        return view('pages.content.article', [
            'post' => $post,
            'body' => new ArticleBody($post->body, $post->media_after),
            'video' => $post->article_video,
            'inline' => $inline,
            'products' => $products,
            'reviewer' => $reviewer,
            'team' => Blog::members($post->author),
            'more' => $this->blog->posts()->whereKeyNot($post->getKey())->limit(3)->get(),
        ]);
    }

    private function topic(Request $request, BlogCategory $category): View
    {
        $page = self::pageNumber($request);
        $query = $this->blog->posts()->where('blog_category_id', $category->getKey());
        $featured = (clone $query)->first();
        $posts = $this->paginate($query->when($featured, fn ($posts) => $posts->whereKeyNot($featured->getKey())), $page, route('blog', $category));
        abort_if($page > 1 && $posts->isEmpty(), 404);

        return view('pages.content.blog-category', [
            'category' => $category,
            'featured' => $page === 1 ? $featured : null,
            'posts' => $posts,
            'listed' => collect([$featured])->merge($posts->items())->filter()->values(),
            'topics' => $this->blog->topics(),
            'noteCount' => $this->blog->noteCount(),
            'guide' => TopicGuides::for($category),
            'robots' => $page > 1 ? 'noindex, follow' : null,
        ]);
    }

    private function author(Request $request, Author $author): View
    {
        $page = self::pageNumber($request);
        $query = $this->blog->posts()->where('author_id', $author->getKey());
        $all = (clone $query)->toBase()->get(['blog_posts.id', 'blog_category_id', 'reading_minutes']);
        $latest = (clone $query)->first();
        $posts = $this->paginate($query->when($latest, fn ($posts) => $posts->whereKeyNot($latest->getKey())), $page, route('blog', $author), Blog::PER_PAGE + 3);
        abort_if($page > 1 && $posts->isEmpty(), 404);

        return view('pages.content.blog-author', [
            'author' => $author,
            'members' => Blog::members($author),
            'latest' => $page === 1 ? $latest : null,
            'posts' => $posts,
            'stats' => [
                'posts' => $all->count(),
                'topics' => $all->pluck('blog_category_id')->filter()->unique()->count(),
                'reading' => (int) round((float) $all->avg('reading_minutes')),
                'last' => $latest?->published_at,
            ],
            'robots' => $page > 1 || $latest === null ? 'noindex, follow' : null,
        ]);
    }

    /** The page asked for; anything unreadable or absurd is kept within bounds. */
    private static function pageNumber(Request $request): int
    {
        return min(100000, max(1, (int) filter_var($request->query('page', 1), FILTER_VALIDATE_INT, ['options' => ['default' => 1]])));
    }

    /**
     * A page of posts for <x-pagination>, its links on the page's own address.
     *
     * @param  Builder<BlogPost>  $query
     * @return LengthAwarePaginator<int, BlogPost>
     */
    private function paginate(Builder $query, int $page, string $path, int $perPage = Blog::PER_PAGE): LengthAwarePaginator
    {
        $total = (clone $query)->count();
        $items = $query->forPage($page, $perPage)->get();

        return new LengthAwarePaginator($items, $total, $perPage, $page, ['path' => $path, 'pageName' => 'page']);
    }

    /**
     * The tag page's line under its products when they are all candles:
     * each size once with its burn time (“220 g yaklaşık 45 saat, 450 g
     * yaklaşık 90 saat”), smallest first.
     *
     * @param  Collection<int, Product>  $products
     */
    private function burnLine(Collection $products): ?string
    {
        if ($products->isEmpty() || $products->contains(fn (Product $product): bool => $product->type !== ProductType::Candle || blank($product->burn_time) || blank($product->size_label))) {
            return null;
        }

        $sizes = $products
            ->map(fn (Product $product): array => [(string) $product->size_label, (string) $product->burn_time])
            ->unique(fn (array $size): string => implode('|', $size))
            ->sortBy(fn (array $size): float => (float) str_replace(',', '.', (string) preg_replace('/[^\d,.].*$/u', '', $size[0])))
            ->map(fn (array $size): string => __(':size yaklaşık :time', ['size' => $size[0], 'time' => $size[1]]))
            ->implode(', ');

        return __('Bakımı anlatılan mumlar: :sizes yanar.', ['sizes' => $sizes]);
    }
}
