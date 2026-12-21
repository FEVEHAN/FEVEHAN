<?php

namespace App\Models;

use Database\Factories\HelpfulVoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One “Bu sayfa işinize yaradı mı?” answer (<x-helpful>): page is the page
 * name (faq, shipping-returns, care-hub) or "blog-post:<id>"; voter a hash
 * of the customer or the session's visitor token, unique per page (a second vote is not counted).
 */
#[Fillable(['page', 'locale', 'is_helpful', 'voter'])]
class HelpfulVote extends Model
{
    /** @use HasFactory<HelpfulVoteFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'is_helpful' => 'boolean',
        ];
    }

    /** @param  Builder<HelpfulVote>  $query */
    public function scopeForPage(Builder $query, string $page): void
    {
        $query->where('page', $page);
    }
}
