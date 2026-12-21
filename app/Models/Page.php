<?php

namespace App\Models;

use App\Domain\Content\CompanyTokens;
use App\Domain\Content\HtmlSanitizer;
use App\Domain\Content\ServicePages\ServicePageTexts;
use App\Domain\Seo\SeoCache;
use App\Models\Concerns\Audited;
use App\Models\Concerns\HasTranslations;
use Database\Factories\PageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\HtmlString;

/**
 * An editable page text, keyed by route name (legal pages: "privacy",
 * "terms" …). body is cleaned HTML per language (the "prose prose--legal"
 * content of the template); summary the "Kısaca" points; history the
 * earlier versions [{version, date, note}]; sections what the panel changed
 * on a service page (App\Domain\Content\ServicePages\ServicePage).
 */
#[Fillable([
    'key', 'title', 'description', 'lead', 'summary', 'body', 'updated_label', 'version', 'effective_at', 'history',
    'sections', 'is_published',
])]
class Page extends Model
{
    /** @use HasFactory<PageFactory> */
    use Audited, HasFactory, HasTranslations, SoftDeletes;

    /** The policies: notices, statements and rules (Ayarlar › Politikalar & Sözleşmeler, first card). */
    public const POLICIES = [
        'privacy-policy', 'privacy', 'candidate-privacy', 'kvkk-request', 'cookie-policy', 'cookie-preferences', 'marketing-consent', 'review-rules',
        'information-society', 'accessibility-statement', 'product-safety',
    ];

    /** The agreements and terms the customer accepts (the second card). */
    public const AGREEMENTS = [
        'legal', 'pre-information', 'membership-agreement', 'terms', 'campaign-terms', 'gift-card-terms', 'giveaway-terms',
    ];

    /** The service pages about the company (İçerik › Kurumsal Sayfalar), in the panel's order. */
    public const CORPORATE = ['about', 'sustainability', 'ingredients', 'recalls', 'press'];

    /** The service pages listed among the pages (İçerik › Sayfalar), in the panel's order. */
    /** The pages with a menu item of their own under İçerik. */
    public const SINGLE = ['careers', 'faq', 'help', 'stockists'];

    public const GENERAL = ['care-hub', 'wholesale', 'loyalty-program', 'early-access', 'gift-card-balance', 'discovery-program', 'agreements', 'policies', 'selection-guide'];

    /** @var array<int, string> */
    protected array $translatable = ['title', 'description', 'lead', 'summary', 'body', 'updated_label'];

    /** Database defaults, mirrored so a new model reads them before it is refreshed. */
    protected $attributes = [
        'is_published' => true,
    ];

    protected function casts(): array
    {
        return [
            'effective_at' => 'date',
            'history' => 'array',
            'sections' => 'array',
            'is_published' => 'boolean',
        ];
    }

    /** The body for the view; it is cleaned when saved from the panel. */
    protected function bodyHtml(): Attribute
    {
        return Attribute::get(fn (): HtmlString => app(HtmlSanitizer::class)->html(CompanyTokens::fill((string) $this->body)));
    }

    public static function findByKey(string $key): ?self
    {
        return static::query()->where('key', $key)->where('is_published', true)->first();
    }

    /** @return list<string> */
    public static function legalKeys(): array
    {
        return [...self::POLICIES, ...self::AGREEMENTS];
    }

    /**
     * The legal pages that can be opened: the published ones, and the
     * application form, which works without a text of its own.
     *
     * @return list<string>
     */
    public static function openLegalKeys(): array
    {
        $open = SeoCache::remember('legal-keys', SeoCache::TTL, fn (): array => static::query()->published()->whereIn('key', self::legalKeys())->pluck('key')->all());

        return ['kvkk-request', ...array_values(array_diff($open, ['kvkk-request']))];
    }

    /** @return list<string> the service pages (İçerik › Hizmet Sayfaları, Kurumsal Sayfalar and Sayfalar) */
    public static function serviceKeys(): array
    {
        return ServicePageTexts::keys();
    }

    /** @return list<string> the pages with a list of their own in the panel, not in İçerik › Sayfalar */
    public static function listedElsewhere(): array
    {
        return [...self::legalKeys(), ...array_values(array_diff(self::serviceKeys(), self::GENERAL))];
    }

    /** @param  Builder<Page>  $query */
    public function scopePublished(Builder $query): void
    {
        $query->where('is_published', true);
    }
}
