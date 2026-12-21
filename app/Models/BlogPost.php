<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\HasSectionSlug;
use App\Models\Concerns\HasTranslations;
use Database\Factories\BlogPostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A blog post (/blog/mumunuz-neden-tunel-yapiyor/). Posts, categories and
 * authors share /blog/<slug>/ (BlogPost::findInBlog()). body is cleaned
 * HTML per language; summary the "Kısaca" points.
 */
#[Fillable([
    'blog_category_id', 'author_id', 'title', 'slug', 'excerpt', 'body', 'summary', 'reading_minutes', 'shape', 'tone',
    'cover_image', 'is_featured', 'view_count', 'published_at', 'revised_at', 'seo_title', 'seo_description',
    'reviewer', 'media_after', 'video',
])]
class BlogPost extends Model
{
    /** @use HasFactory<BlogPostFactory> */
    use Audited, HasFactory, HasSectionSlug, HasTranslations, SoftDeletes;

    /** @var array<int, string> */
    protected array $translatable = ['title', 'slug', 'excerpt', 'body', 'summary', 'seo_title', 'seo_description'];

    /** Database defaults, mirrored so a new model reads them before it is refreshed. */
    protected $attributes = [
        'reading_minutes' => 1,
        'is_featured' => false,
        'view_count' => 0,
    ];

    protected function casts(): array
    {
        return [
            'reading_minutes' => 'integer',
            'media_after' => 'integer',
            'video' => 'array',
            'is_featured' => 'boolean',
            'view_count' => 'integer',
            'published_at' => 'datetime',
            'revised_at' => 'datetime',
        ];
    }

    /** @return array<int, class-string<Model>> */
    public static function sectionSlugSiblings(): array
    {
        return [BlogPost::class, BlogCategory::class, Author::class];
    }

    /** The post, category or author at /blog/<slug>/. */
    public static function findInBlog(string $slug, ?string $locale = null): ?Model
    {
        return BlogPost::findBySlug($slug, $locale)
            ?? BlogCategory::findBySlug($slug, $locale)
            ?? Author::findBySlug($slug, $locale);
    }

    /** @return BelongsTo<BlogCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(BlogCategory::class, 'blog_category_id');
    }

    /** @return BelongsTo<Author, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Author::class)->withTrashed();
    }

    /**
     * The products the post talks about, its lead product first; one of
     * them may be shown inside the text (pivot is_inline).
     *
     * @return BelongsToMany<Product, $this>
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'blog_post_product')
            ->withPivot(['sort', 'is_inline'])
            ->orderByPivot('sort');
    }

    protected function url(): Attribute
    {
        return Attribute::get(fn (): string => route('blog', $this));
    }

    /**
     * The how-to video in the page's language, or null: src, poster, mp4,
     * captions, srclang, id, title and transcript (cleaned HTML).
     *
     * @return Attribute<array{src: string, poster: string, mp4: ?string, captions: string, srclang: string, id: string, title: string, transcript: string}|null, never>
     */
    protected function articleVideo(): Attribute
    {
        return Attribute::get(function (): ?array {
            $video = json_decode((string) ($this->getAttributes()['video'] ?? ''), true);

            if (! is_array($video) || blank($video['src'] ?? null)) {
                return null;
            }

            $text = fn (string $key): string => (string) (is_array($video[$key] ?? null)
                ? ($video[$key][app()->getLocale()] ?? $video[$key]['tr'] ?? '')
                : ($video[$key] ?? ''));

            return [
                'src' => (string) $video['src'],
                'poster' => (string) ($video['poster'] ?? ''),
                'mp4' => $video['mp4'] ?? null,
                'captions' => (string) ($video['captions'] ?? ''),
                'srclang' => (string) ($video['srclang'] ?? 'tr'),
                'id' => (string) ($video['id'] ?? 'v-'.$this->getKey()),
                'title' => $text('title'),
                'transcript' => $text('transcript'),
            ];
        });
    }

    /** @param  Builder<BlogPost>  $query */
    public function scopePublished(Builder $query): void
    {
        $query->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    /** @param  Builder<BlogPost>  $query */
    public function scopeLatestPublished(Builder $query): void
    {
        $query->published()->orderByDesc('published_at')->orderByDesc('id');
    }
}
