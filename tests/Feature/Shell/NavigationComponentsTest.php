<?php

namespace Tests\Feature\Shell;

use App\Providers\ViewServiceProvider;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\ViewException;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * The navigation components against the design system's markup
 * (design-system/src/ui.py › breadcrumb, page_header, steps,
 * accordion_item, list_rows; the templates for tabs, toc, back link and
 * pagination). Whitespace between tags is the Blade files' indentation and
 * is left out of the comparison; icons and buttons come from their own
 * components.
 */
class NavigationComponentsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->register(ViewServiceProvider::class);
        $this->withoutVite();
        app()->setLocale('tr');
    }

    public function test_breadcrumb_marks_the_current_page_and_collapses(): void
    {
        $this->assertMarkup(
            '<nav aria-label="Sayfa konumu"><ol class="breadcrumb breadcrumb--collapse" role="list">'
            .'<li class="breadcrumb__item"><a href="/">FEVEHAN</a></li>'
            .'<li class="breadcrumb__item"><a href="/mum/">Mum</a></li>'
            .'<li class="breadcrumb__item"><span aria-current="page">Sedir &amp; Amber</span></li>'
            .'</ol></nav>',
            '<x-breadcrumb :items="$items" :ld="false" />',
            ['items' => [['Ana Sayfa', '/'], ['Mum', '/mum/'], ['Sedir & Amber', null]]],
        );

        $this->assertMarkup(
            '<nav aria-label="Sayfa konumu"><ol class="breadcrumb" role="list">'
            .'<li class="breadcrumb__item"><a href="/">FEVEHAN</a></li>'
            .'<li class="breadcrumb__item"><span aria-current="page">Mum</span></li>'
            .'</ol></nav>',
            '<x-breadcrumb :items="$items" :collapse="false" :ld="false" />',
            ['items' => [['Ana Sayfa', '/'], ['Mum', null]]],
        );
    }

    public function test_breadcrumb_list_json_ld_is_pushed_to_the_head(): void
    {
        $html = $this->render(
            '<x-breadcrumb :items="$items" :ld="true" />@stack(\'breadcrumb-ld\')',
            ['items' => [['Ana Sayfa', '/'], ['Mum', '/mum/'], ['Sedir', null]]],
        );

        $this->assertStringContainsString('<script type="application/ld+json">', $html);
        $this->assertStringContainsString('"@type": "BreadcrumbList"', $html);
        $this->assertStringContainsString('"item": "'.shop_url('mum/').'"', $html);
        $this->assertSame(3, substr_count($html, '"@type": "ListItem"'));
        $this->assertSame(2, substr_count($html, '"item":'), 'the current page has no item');
    }

    public function test_back_link(): void
    {
        $this->assertMarkup(
            '<a class="back-link" href="/hesabim/">'.$this->icon('chevron-left', 'sm').'Hesabım</a>',
            '<x-back-link href="/hesabim/">Hesabım</x-back-link>',
        );
    }

    public function test_tabs_with_counts_and_the_current_tab(): void
    {
        $this->assertMarkup(
            '<nav class="tabs" aria-label="Sipariş durumu">'
            .'<a class="tabs__tab" href="/siparisler/" aria-current="page">Tümü <span class="tabs__count">7</span></a>'
            .'<a class="tabs__tab" href="/siparisler/?durum=iade">İade ve İptal <span class="tabs__count">1</span></a>'
            .'</nav>',
            '<x-tabs label="Sipariş durumu" :tabs="$tabs" />',
            ['tabs' => [
                ['label' => 'Tümü', 'href' => '/siparisler/', 'count' => 7, 'current' => true],
                ['label' => 'İade ve İptal', 'href' => '/siparisler/?durum=iade', 'count' => 1],
            ]],
        );
    }

    public function test_steps_mark_the_completed_and_the_current_step(): void
    {
        $this->assertMarkup(
            '<ol class="steps" role="list" aria-label="Adımlar">'
            .'<li class="steps__item" data-state="complete"><span class="visually-hidden">Tamamlandı: </span><a href="/sepet/">Sepet</a></li>'
            .'<li class="steps__item" aria-current="step">Teslimat</li>'
            .'<li class="steps__item">Ödeme</li>'
            .'</ol>',
            '<x-steps :items="$items" :current="1" />',
            ['items' => [['Sepet', '/sepet/'], 'Teslimat', 'Ödeme']],
        );
    }

    public function test_accordion_item(): void
    {
        $this->assertMarkup(
            '<details class="accordion__item" name="faq" id="kargo" open><summary class="accordion__summary">Kargo<span class="accordion__summary-meta">2 soru</span></summary>'
            .'<div class="accordion__content"><p>14:00’e kadar aynı gün.</p></div></details>',
            '<x-accordion-item title="Kargo" name="faq" id="kargo" meta="2 soru" open><p>14:00’e kadar aynı gün.</p></x-accordion-item>',
        );

        $this->assertMarkup(
            '<details class="accordion__item"><summary class="accordion__summary">İade</summary><div class="accordion__content">14 gün.</div></details>',
            '<x-accordion-item title="İade">14 gün.</x-accordion-item>',
        );
    }

    public function test_list_rows_links_and_post_buttons(): void
    {
        $this->assertMarkup(
            '<ul class="list list--boxed" role="list">'
            .'<li class="list__item"><a class="list__row" href="/siparisler/" aria-current="page">'.$this->icon('box').'<span class="list__text"><span>Siparişlerim</span><span class="list__meta">3 sipariş</span></span><span class="list__end">Yeni</span></a></li>'
            .'<li class="list__item"><form action="/cikis/" method="post"><input type="hidden" name="_token" value="'.csrf_token().'" autocomplete="off"><button class="list__row list__row--danger" type="submit">'.$this->icon('logout').'<span class="list__text"><span>Çıkış Yap</span></span></button></form></li>'
            .'</ul>',
            '<x-list :rows="$rows" />',
            ['rows' => [
                ['label' => 'Siparişlerim', 'href' => '/siparisler/', 'meta' => '3 sipariş', 'end' => 'Yeni', 'icon' => 'box', 'current' => true],
                ['label' => 'Çıkış Yap', 'href' => '/cikis/', 'post' => true, 'icon' => 'logout', 'danger' => true],
            ]],
        );

        $this->assertMarkup(
            '<ul class="list" role="list" aria-label="Keşfedin"><li class="list__item"><a class="list__row" href="/yeni/"><span class="list__text"><span>Yeni Gelenler</span></span></a></li></ul>',
            '<x-list :rows="$rows" :boxed="false" label="Keşfedin" />',
            ['rows' => [['label' => 'Yeni Gelenler', 'href' => '/yeni/']]],
        );
    }

    public function test_table_of_contents_and_its_phone_form(): void
    {
        $items = [['Giriş', 'giris'], ['Bakım', 'bakim']];

        $this->assertMarkup(
            '<nav class="toc" aria-labelledby="toc-title" data-toc><p class="toc__title" id="toc-title">Bu Yazıda</p>'
            .'<ol class="toc__list" role="list"><li><a href="#giris">Giriş</a></li><li><a href="#bakim">Bakım</a></li></ol></nav>',
            '<x-toc :items="$items" />',
            ['items' => $items],
        );

        $this->assertMarkup(
            '<details class="accordion__item toc-mobile"><summary class="accordion__summary">İçindekiler</summary><div class="accordion__content">'
            .'<ol class="toc__list" role="list"><li><a href="#giris">Giriş</a></li><li><a href="#bakim">Bakım</a></li></ol></div></details>',
            '<x-toc :items="$items" title="İçindekiler" mobile />',
            ['items' => $items],
        );
    }

    public function test_page_header_band_and_page_intro(): void
    {
        $crumbs = '<nav aria-label="Sayfa konumu"><ol class="breadcrumb breadcrumb--collapse" role="list"><li class="breadcrumb__item"><a href="/">FEVEHAN</a></li><li class="breadcrumb__item"><span aria-current="page">Favorilerim</span></li></ol></nav>';

        $this->assertMarkup(
            '<header class="page-header"><div class="container page-header__inner"><div class="page-header__text">'
            .'<h1 class="title-lg">Favorilerim</h1><p class="page-header__description">Beğendiğiniz ürünler.</p>'.$crumbs
            .'</div></div></header>'
            .'<div class="page-intro"><div class="container page-intro__inner"><div class="page-intro__actions"><a href="/paylas/">Paylaş</a></div></div></div>',
            '<x-page-header title="Favorilerim" description="Beğendiğiniz ürünler." :crumbs="$crumbs" :ld="false"><x-slot:actions><a href="/paylas/">Paylaş</a></x-slot:actions></x-page-header>',
            ['crumbs' => [['Ana Sayfa', '/'], ['Favorilerim', null]]],
        );
    }

    public function test_compact_page_header_holds_only_the_breadcrumb(): void
    {
        $this->assertMarkup(
            '<header class="page-header page-header--compact"><div class="container page-header__inner">'
            .'<nav aria-label="Sayfa konumu"><ol class="breadcrumb breadcrumb--collapse" role="list"><li class="breadcrumb__item"><a href="/">FEVEHAN</a></li><li class="breadcrumb__item"><span aria-current="page">Sedir</span></li></ol></nav>'
            .'</div></header>',
            '<x-page-header :crumbs="$crumbs" :ld="false" />',
            ['crumbs' => [['Ana Sayfa', '/'], ['Sedir', null]]],
        );
    }

    public function test_page_header_rejects_an_unknown_tone(): void
    {
        try {
            $this->render('<x-page-header title="Mum" tone="dark" />');
            $this->fail('An unknown tone was accepted.');
        } catch (ViewException $exception) {
            $this->assertInstanceOf(InvalidArgumentException::class, $exception->getPrevious()?->getPrevious() ?? $exception->getPrevious());
        }
    }

    public function test_brand_mark_is_the_brand_name_until_a_logo_is_set(): void
    {
        config(['shop.logo' => null, 'shop.brand' => 'FEVEHAN']);

        $this->assertMarkup('<span class="brand-mark" translate="no">FEVEHAN</span>', '<x-brand-mark />');

        config(['shop.logo' => ['src' => '/logo.svg', 'inverse' => '/logo-inverse.svg', 'width' => 120, 'height' => 32]]);

        $this->assertMarkup('<img class="brand-mark" src="/logo-inverse.svg" alt="FEVEHAN" width="120" height="32">', '<x-brand-mark inverse />');
    }

    public function test_json_ld_is_indented_and_cannot_close_its_script(): void
    {
        $this->assertSame(
            "<script type=\"application/ld+json\">\n{\n  \"@type\": \"Thing\",\n  \"name\": \"Çay <\\/script>\"\n}\n</script>",
            trim($this->render('<x-json-ld :data="$data" />', ['data' => ['@type' => 'Thing', 'name' => 'Çay </script>']])),
        );
    }

    public function test_numbered_pagination_window_and_first_page_address(): void
    {
        $paginator = new LengthAwarePaginator(range(1, 10), 80, 10, 2, ['path' => 'http://localhost/blog']);

        $this->assertMarkup(
            '<nav class="pagination" aria-label="Sayfalar">'
            .'<a class="pagination__link" href="http://localhost/blog/" aria-label="Önceki sayfa">'.$this->icon('chevron-left', 'sm').'</a>'
            .'<a class="pagination__link" href="http://localhost/blog/">1</a>'
            .'<a class="pagination__link" href="http://localhost/blog/?page=2" aria-current="page">2</a>'
            .'<span class="pagination__gap">…</span>'
            .'<a class="pagination__link" href="http://localhost/blog/?page=8">8</a>'
            .'<a class="pagination__link" href="http://localhost/blog/?page=3" aria-label="Sonraki sayfa">'.$this->icon('chevron-right', 'sm').'</a>'
            .'</nav>',
            '<x-pagination :paginator="$paginator" />',
            ['paginator' => $paginator],
        );
    }

    public function test_pagination_renders_nothing_for_a_single_page(): void
    {
        $paginator = new LengthAwarePaginator(range(1, 5), 5, 10, 1, ['path' => 'http://localhost/blog']);

        $this->assertSame('', trim($this->render('<x-pagination :paginator="$paginator" />', ['paginator' => $paginator])));
    }

    public function test_load_more_is_a_real_link_to_the_next_page(): void
    {
        $paginator = new LengthAwarePaginator(range(1, 12), 14, 12, 1, ['path' => 'http://localhost/mum']);
        $paginator->appends(['sort' => 'price']);
        $button = $this->render('<x-button :href="$href">Daha Fazla Göster</x-button>', ['href' => 'http://localhost/mum/?sort=price&page=2']);

        $this->assertMarkup(
            '<div class="load-more"><p class="load-more__status" aria-live="polite">14 üründen 12 tanesini görüntülüyorsunuz.</p>'
            .'<progress class="progress__bar" max="14" value="12" aria-label="Görüntülenen ürünler">%86</progress>'
            .$button.'</div>',
            '<x-pagination :paginator="$paginator" mode="load-more" />',
            ['paginator' => $paginator],
        );
    }

    public function test_load_more_on_the_last_page_has_no_button(): void
    {
        $paginator = new LengthAwarePaginator(range(1, 2), 14, 12, 2, ['path' => 'http://localhost/mum']);

        $html = $this->render('<x-pagination :paginator="$paginator" mode="load-more" />', ['paginator' => $paginator]);

        $this->assertStringContainsString('14 üründen 14 tanesini görüntülüyorsunuz.', $html);
        $this->assertStringNotContainsString('Daha Fazla Göster', $html);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertMarkup(string $expected, string $template, array $data = []): void
    {
        $this->assertSame($expected, $this->normalize($this->render($template, $data)));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function render(string $template, array $data = []): string
    {
        return (string) $this->blade($template, $data);
    }

    private function normalize(string $html): string
    {
        return trim((string) preg_replace('/>\s+</', '><', $html));
    }

    private function icon(string $name, ?string $size = null): string
    {
        return $this->normalize($this->render('<x-icon :name="$name" :size="$size" />', ['name' => $name, 'size' => $size]));
    }
}
