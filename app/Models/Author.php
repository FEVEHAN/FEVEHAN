<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\HasSectionSlug;
use App\Models\Concerns\HasTranslations;
use Database\Factories\AuthorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A blog author (/blog/atolye-ekibi/). members (translatable) lists the
 * people behind a team author: [{name, role, initials}].
 */
#[Fillable(['name', 'slug', 'role', 'bio', 'members', 'avatar', 'shape', 'tone', 'sort', 'seo_title', 'seo_description'])]
class Author extends Model
{
    /** @use HasFactory<AuthorFactory> */
    use Audited, HasFactory, HasSectionSlug, HasTranslations, SoftDeletes;

    /** @var array<int, string> */
    protected array $translatable = ['name', 'slug', 'role', 'bio', 'members', 'seo_title', 'seo_description'];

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
