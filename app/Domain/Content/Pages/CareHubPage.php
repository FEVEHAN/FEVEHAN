<?php

namespace App\Domain\Content\Pages;

use App\Models\BlogPost;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/**
 * The care guide (design-system/src/pages_services.py › care_hub, CARE;
 * decision 0099): one panel per product type with its numbers, steps and
 * problems, the safe-use marks, and the journal's own care articles. The
 * words are ServicePageTexts' (İçerik › Sayfalar) with these tokens.
 */
class CareHubPage implements ContentPage
{
    /** The setting with the chosen articles' Turkish slugs. */
    public const SETTING = 'care_articles';

    /** The journal's care articles shown until others are chosen (pages_services.CARE_READS), Turkish slugs in order. */
    public const ARTICLES = ['mumunuz-neden-tunel-yapiyor', 'mum-kabi-nasil-temizlenir', 'tutsu-nasil-yakilir-nasil-sondurulur'];

    /** The product types, by anchor: the icon and the picture's mockup. */
    public const TYPES = [
        'mum' => ['icon' => 'flame', 'shape' => 'jar', 'tone' => 'wax', 'lit' => true],
        'difuzor' => ['icon' => 'drop', 'shape' => 'diffuser', 'tone' => 'stone', 'lit' => false],
        'sprey' => ['icon' => 'wind', 'shape' => 'bottle', 'tone' => 'sage', 'lit' => false],
        'tutsu' => ['icon' => 'sparkle', 'shape' => 'sticks', 'tone' => 'clay', 'lit' => false],
    ];

    /**
     * @return array{tokens: array<string, string>, articles: Collection<int, BlogPost>}
     */
    public function data(Request $request): array
    {
        return [
            'tokens' => ['points' => number_text(config('loyalty.container'))],
            'articles' => $this->articles(),
        ];
    }

    /** @return list<string> the chosen slugs, the built-in ones until some are chosen */
    public static function chosen(): array
    {
        $chosen = array_values(array_filter((array) Setting::get(self::SETTING), 'is_string'));

        return $chosen === [] ? self::ARTICLES : $chosen;
    }

    /**
     * The chosen articles that are published, in the chosen order.
     *
     * @return Collection<int, BlogPost>
     */
    private function articles(): Collection
    {
        $slugs = self::chosen();

        $posts = BlogPost::query()
            ->with(['category', 'author'])
            ->whereIn('slug->tr', $slugs)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->get()
            ->keyBy(fn (BlogPost $post): string => (string) $post->translate('slug', 'tr'));

        return new Collection(array_values(array_filter(array_map(
            fn (string $slug): ?BlogPost => $posts->get($slug),
            $slugs,
        ))));
    }
}
