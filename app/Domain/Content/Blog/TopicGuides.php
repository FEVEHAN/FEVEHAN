<?php

namespace App\Domain\Content\Blog;

use App\Domain\Content\LinkTargets;
use App\Domain\Settings\LocalizedText;
use App\Models\BlogCategory;
use App\Models\Setting;

/**
 * A topic whose subject has a guide covering all of it links to that guide
 * under its posts (pages_content.py › blog_category: “Bakımın tamamı tek
 * sayfada: Bakım Rehberi”). Keyed by the topic's Turkish slug. GUIDES are
 * the built-in ones; the panel (Ayarlar › Sayfa Listeleri) replaces them
 * with the setting "topic_guides": a list of {slug, route, line: {tr, en}}
 * where the line carries its link as <0>text</0>.
 */
final class TopicGuides
{
    /** The setting the panel saves its guides in. */
    public const SETTING = 'topic_guides';

    /** @var array<string, array{line: string, route: string}> */
    public const GUIDES = [
        'bakim' => ['line' => 'Bakımın tamamı tek sayfada: <0>Bakım Rehberi</0>', 'route' => 'care-hub'],
    ];

    /**
     * The line and its link, or null when the topic has no guide.
     *
     * @return array{line: string, href: string}|null
     */
    public static function for(BlogCategory $category): ?array
    {
        $slug = (string) $category->translate('slug', 'tr');
        $stored = Setting::get(self::SETTING);

        if (is_array($stored) && $stored !== []) {
            $guide = collect($stored)->first(fn (mixed $guide): bool => is_array($guide) && ($guide['slug'] ?? null) === $slug);
            $href = is_array($guide) ? LinkTargets::url($guide['route'] ?? null, $guide['anchor'] ?? null) : null;
            $line = is_array($guide) ? LocalizedText::of($guide['line'] ?? '') : '';

            return $href !== null && $line !== '' ? ['line' => $line, 'href' => $href] : null;
        }

        $guide = self::GUIDES[$slug] ?? null;

        if ($guide === null) {
            return null;
        }

        return ['line' => __($guide['line']), 'href' => route($guide['route'])];
    }
}
