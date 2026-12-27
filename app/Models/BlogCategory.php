<?php

namespace App\Models;

use App\Models\Concerns\HasSectionSlug;
use App\Models\Concerns\HasTranslations;
use Database\Factories\BlogCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A blog topic (/blog/bakim/): Bakım, Rehber, Koku, Hediye, Sürdürülebilirlik. */
#[Fillable(['name', 'slug', 'description', 'lead', 'icon', 'sort', 'seo_title', 'seo_description'])]
class BlogCategory extends Model
{
    /** @use HasFactory<BlogCategoryFactory> */
    use HasFactory, HasSectionSlug, HasTranslations;

    /** @var array<int, string> */
    protected array $translatable = ['name', 'slug', 'description', 'lead', 'seo_title', 'seo_description'];

    protected function casts(): array
    {
        return [
            'sort' => 'integer',
        ];
    }

    /** @return array<int, class-string<Model>> */
    public static function sectionSlugSiblings(): array
    {
        return BlogPost::sectionSlugSiblings();
    }

    /** @return HasMany<BlogPost, $this> */
    public function posts(): HasMany
    {
        return $this->hasMany(BlogPost::class);
    }

    protected function url(): Attribute
    {
        return Attribute::get(fn (): string => route('blog', $this));
    }
}
