<?php

namespace Database\Seeders;

use App\Models\Author;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Campaign;
use App\Models\Page;
use Database\Seeders\Concerns\ReadsSeedData;
use Illuminate\Database\Seeder;

/**
 * Blog, campaigns and legal pages (pages_content › CATEGORIES, TOPICS,
 * TAGS, AUTHOR, TEAM, ARTICLES and the article "Mumunuz neden tünel
 * yapıyor?"; pages_promo › CAMPAIGNS and the ended campaign; the legal
 * templates' `prose prose--legal` text in Turkish and English, with their
 * links pointing at the real addresses).
 */
class ContentSeeder extends Seeder
{
    use ReadsSeedData;

    public function run(): void
    {
        $data = $this->seedData('content');

        $categories = [];

        foreach ($data['categories'] as $row) {
            $categories[$row['name']['tr']] = BlogCategory::query()->create([
                'name' => $row['name'],
                'slug' => $row['slug'],
                'description' => $row['description'],
                'icon' => $row['icon'],
                'sort' => $row['sort'],
                'seo_description' => $row['description'],
            ])->getKey();
        }

        $author = Author::query()->create([
            'name' => $data['author']['name'],
            'slug' => $data['author']['slug'],
            'role' => $data['author']['role'],
            'bio' => $data['author']['bio'],
            'members' => $data['author']['members'],
            'shape' => 'jar',
            'tone' => 'clay',
            'seo_description' => $data['author']['seo_description'],
        ]);

        foreach ($data['posts'] as $row) {
            BlogPost::query()->create([
                'blog_category_id' => $categories[$row['category']],
                'author_id' => $author->getKey(),
                'title' => $row['title'],
                'slug' => $row['slug'],
                'excerpt' => $row['excerpt'],
                'body' => $row['body'],
                'summary' => $row['summary'],
                'reading_minutes' => $row['reading_minutes'],
                'shape' => $row['shape'],
                'tone' => $row['tone'],
                'is_featured' => $row['is_featured'],
                'view_count' => $row['view_count'],
                'published_at' => $row['published_at'],
                'revised_at' => $row['revised_at'],
                'seo_description' => $row['seo_description'] ?? $row['excerpt'],
            ]);
        }

        foreach ($data['campaigns'] as $row) {
            Campaign::query()->create([
                'name' => $row['name'],
                'slug' => $row['slug'],
                'lead' => $row['lead'],
                'terms' => $row['terms'],
                'period_label' => $row['period_label'],
                'cta_label' => $row['cta_label'],
                'cta_url' => $row['cta_url'],
                'starts_at' => $row['starts_at'],
                'ends_at' => $row['ends_at'],
                'coupon_code' => $row['coupon_code'],
                'shape' => $row['shape'],
                'tone' => $row['tone'],
                'is_featured' => $row['is_featured'],
                'sort' => $row['sort'],
                'is_active' => $row['is_active'] ?? true,
                'seo_description' => $row['lead'],
            ]);
        }

        foreach ($this->seedData('pages') as $row) {
            Page::query()->create([
                'key' => $row['key'],
                'title' => $row['title'],
                'description' => $row['description'],
                'lead' => $row['lead'],
                'summary' => $row['summary'],
                'body' => $row['body'],
                'updated_label' => $row['updated_label'],
                'version' => $row['version'],
                'effective_at' => $row['version'] !== null ? ($row['effective_at'] ?? '2026-12-16') : null,
                'history' => array_map(fn (array $entry): array => [
                    'version' => $entry['version'],
                    'date' => ['tr' => $entry['date'], 'en' => $entry['date_en']],
                    'note' => ['tr' => $entry['note'], 'en' => $entry['note_en']],
                ], $row['history']),
            ]);
        }
    }
}
