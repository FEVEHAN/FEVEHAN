<?php

namespace Tests\Feature\Seo;

use App\Domain\Seo\PublicAddresses;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * llms.txt and llms-full.txt in the design system's format, from the pages
 * as they render (their own <title> and meta description). The address
 * list is the test pages; the shop's list is covered by SitemapTest.
 */
class LlmsTest extends MirrorPagesTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(PublicAddresses::class, new class extends PublicAddresses
        {
            public function cached(): array
            {
                $entry = fn (string $key, array $urls): array => ['key' => $key, 'urls' => $urls, 'lastmod' => null, 'images' => []];

                return [
                    $entry('mirror-test', ['tr' => shop_url('assets/seo-test/ayna/deneme/'), 'en' => shop_url('en/assets/seo-test/mirror/test/')]),
                    $entry('mirror-private', ['tr' => shop_url('assets/seo-test/ayna/gizli/')]),
                    $entry('mirror-state', ['tr' => shop_url('assets/seo-test/ayna/durum/')]),
                    $entry('missing', ['tr' => shop_url('boyle-bir-sayfa-yok/')]),
                ];
            }
        });
    }

    public function test_llms_txt_lists_every_public_page_with_its_own_title_and_description(): void
    {
        $response = $this->get('/llms.txt');

        $response->assertOk()->assertHeader('Content-Type', 'text/plain; charset=utf-8');

        $this->assertSame(implode("\n", [
            '# '.config('shop.brand'),
            '',
            '> Oda kokusu, mum ve tütsü: kokulu mum, oda spreyi, çubuklu difüzör, tütsü ve hediye setleri. Türkiye’den gönderim; Türkçe ve İngilizce.',
            '',
            'Her sayfanın Markdown karşılığı aynı adresin sonuna index.md eklenerek yayınlanır. Fiyatlar KDV dâhil, Türk lirası.',
            '',
            '## Türkçe',
            '',
            '- [Deneme Sayfası]('.shop_url('assets/seo-test/ayna/deneme/index.md').'): Deneme sayfasının açıklaması.',
            '',
            '## English',
            '',
            'Home fragrance, candles and incense: scented candles, room sprays, reed diffusers, incense and gift sets. Shipped from Türkiye. A Markdown copy of every page is published at the same address with index.md added. Prices include VAT and are in Turkish lira.',
            '',
            '- [Test Page]('.shop_url('en/assets/seo-test/mirror/test/index.md').'): Test page description.',
            '',
            '## Ek',
            '',
            '- [Tüm içerik tek dosyada]('.shop_url('llms-full.txt').'): bu sayfaların Markdown metinleri art arda',
            '- [All content in one file]('.shop_url('llms-full.txt').'): the Markdown text of these pages, one after another',
            '',
        ]), $response->getContent());
    }

    public function test_llms_full_txt_holds_every_mirror_turkish_then_english(): void
    {
        $response = $this->get('/llms-full.txt');

        $response->assertOk()->assertHeader('Content-Type', 'text/plain; charset=utf-8');

        $this->assertSame(
            '# '.config('shop.brand').": tüm içerik · all content\n\n".trim(self::turkishMarkdown())."\n\n---\n\n".trim(self::englishMarkdown())."\n",
            $response->getContent(),
        );
    }

    public function test_the_mirrors_built_for_llms_txt_serve_the_markdown_addresses(): void
    {
        $this->get('/llms-full.txt')->assertOk();

        $this->assertSame(self::turkishMarkdown(), $this->get('/assets/seo-test/ayna/deneme/index.md')->getContent());
    }
}
