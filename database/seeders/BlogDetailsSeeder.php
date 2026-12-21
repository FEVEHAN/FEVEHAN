<?php

namespace Database\Seeders;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Product;
use Illuminate\Database\Seeder;

/**
 * What the blog pages of the design system show beyond ContentSeeder
 * (pages_content.py › journal, blog_category, article): the
 * products each article talks about (the journal's “Yazılarda Geçen
 * Ürünler”, the article's inline product and
 * aside), the article's cover text, video and reviewer, the care topic's
 * lead.
 * Runs after ContentSeeder and CatalogSeeder.
 */
class BlogDetailsSeeder extends Seeder
{
    /** Post (Turkish slug) → products (Turkish slug), lead product first; * marks the one shown inside the text. */
    private const PRODUCTS = [
        'mumunuz-neden-tunel-yapiyor' => ['*amber-ve-sedir', 'kuru-gul'],
        'tutsu-nasil-yakilir-nasil-sondurulur' => ['beyaz-ada-cayi'],
        'hangi-odaya-hangi-koku' => ['yesil-incir'],
        'ust-orta-ve-alt-notalar-ne-demek' => ['amber-ve-sedir'],
        'koku-hediye-ederken-5-ipucu' => ['kesif-seti'],
        'dolumla-ne-kadar-ambalaj-tasarruf-edilir' => ['amber-ve-sedir-dolum'],
        'mum-kabi-nasil-temizlenir' => ['siyah-tutun'],
        'difuzor-cubuklari-ne-siklikla-cevrilir' => ['kuru-gul'],
        'iki-kokuyu-ayni-odada-kullanmak' => ['beyaz-kil'],
        'tutsuluk-nasil-temizlenir' => ['yesil-cay'],
        'yeni-eve-tasinana-ne-hediye-edilir' => ['kesif-seti'],
        'kucuk-banyoda-koku-nasil-kalici-olur' => ['sicak-amber'],
    ];

    public function run(): void
    {
        $products = Product::query()->get()->keyBy(fn (Product $product): string => (string) $product->translate('slug', 'tr'));
        $posts = BlogPost::query()->get()->keyBy(fn (BlogPost $post): string => (string) $post->translate('slug', 'tr'));

        foreach (self::PRODUCTS as $post => $slugs) {
            if (! $posts->has($post)) {
                continue;
            }

            $attach = [];

            foreach (array_values($slugs) as $sort => $slug) {
                $inline = str_starts_with($slug, '*');
                $product = $products->get(ltrim($slug, '*'));

                if ($product !== null) {
                    $attach[$product->getKey()] = ['sort' => $sort, 'is_inline' => $inline];
                }
            }

            $posts[$post]->products()->sync($attach);
        }

        BlogCategory::query()->get()
            ->first(fn (BlogCategory $category): bool => $category->translate('slug', 'tr') === 'bakim')
            ?->forceFill([
                'lead' => $this->json([
                    'tr' => 'Mumunuzun, difüzörünüzün ve tütsünüzün daha uzun ve temiz kullanılması için kısa rehberler.',
                    'en' => 'Short guides to help you use your candle, diffuser and incense for longer and more cleanly.',
                ]),
                'seo_description' => [
                    'tr' => 'Mum, difüzör ve tütsü bakımı: tünel yapan mum, kap temizliği, çubuk çevirme.',
                    'en' => 'Candle, diffuser and incense care: tunnelling candles, cleaning vessels, flipping reeds.',
                ],
            ])->save();

        $posts->get('mumunuz-neden-tunel-yapiyor')?->forceFill([
            'reviewer' => 'Kerem Şahin',
            'cover_alt' => $this->json([
                'tr' => 'Yüzeyi eşit erimiş bir kokulu mum',
                'en' => 'A scented candle with an evenly melted surface',
            ]),
            'media_after' => 4,
            'video' => $this->json([
                'id' => 'v-first-burn',
                'src' => '/assets/video/hero-glow.webm',
                'poster' => '/assets/video/hero-glow.jpg',
                'captions' => '/assets/video/hero-glow.tr.vtt',
                'srclang' => 'tr',
                'title' => [
                    'tr' => 'İlk Yakış: Kenara Kadar Erime',
                    'en' => 'First Burn: Melting to the Edge',
                ],
                'transcript' => [
                    'tr' => '<p>Ses yok. Kavanozdaki mum yanıyor; alev sakin. Eriyen tabaka kabın kenarına ulaşıyor: ilk yakış tamam, mum söndürülebilir.</p>',
                    'en' => '<p>No sound. The candle burns in its jar; the flame is calm. The melt pool reaches the edge of the jar: the first burn is done and the candle can be put out.</p>',
                ],
            ]),
        ])->save();
    }

    /** A JSON column the model does not cast (read with translate()). @param  array<string, mixed>  $value */
    private function json(array $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
