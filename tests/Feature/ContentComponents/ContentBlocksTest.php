<?php

namespace Tests\Feature\ContentComponents;

use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

class ContentBlocksTest extends ContentComponentTestCase
{
    public function test_certs_link_their_proof(): void
    {
        $this->assertSame(
            '<ul class="certs certs--plain" role="list">'
            .'<li class="cert">'.$this->icon('shield', class: 'cert__icon').'<span class="cert__body"><span class="cert__title">ETBİS’e Kayıtlı</span><span class="cert__meta">Ticaret Bakanlığı</span></span></li>'
            .'<li class="cert">'.$this->icon('leaf', class: 'cert__icon').'<span class="cert__body"><span class="cert__title"><a href="/urun-guvenligi">IFRA Standartlarına Uygun</a></span><span class="cert__meta">Koku güvenliği</span></span></li>'
            .'</ul>',
            $this->render('<x-certs :items="$items" plain />', ['items' => [
                ['shield', 'ETBİS’e Kayıtlı', 'Ticaret Bakanlığı'],
                ['icon' => 'leaf', 'title' => 'IFRA Standartlarına Uygun', 'meta' => 'Koku güvenliği', 'href' => '/urun-guvenligi'],
            ]]),
        );
    }

    public function test_feature_band_with_its_actions(): void
    {
        $button = $this->render('<x-button variant="inverse" href="/koku-bulucu">Koku Bulucuyu Dene</x-button>');

        $this->assertSame(
            '<div class="feature-band"><div class="feature-band__text"><p class="text-sm feature-band__lead">5 soru · yaklaşık 1 dakika</p>'
            .'<h2 class="title-md" id="nf-finder">Kokunuzu Birlikte Bulalım</h2><p class="feature-band__lead">Sevdiğiniz notalara göre önerelim.</p></div>'
            .'<div class="cluster">'.$button.'</div></div>',
            $this->render('<x-feature-band id="nf-finder" eyebrow="5 soru · yaklaşık 1 dakika" title="Kokunuzu Birlikte Bulalım" lead="Sevdiğiniz notalara göre önerelim."><x-slot:actions><x-button variant="inverse" href="/koku-bulucu">Koku Bulucuyu Dene</x-button></x-slot:actions></x-feature-band>'),
        );
        $this->assertSame(
            '<div class="feature-band"><div class="feature-band__text"><h2 class="title-md" id="kis-koleksiyonu">Kış Koleksiyonu</h2><p class="feature-band__lead">Sedir ve tarçın.</p></div></div>',
            $this->render('<x-feature-band title="Kış Koleksiyonu" lead="Sedir ve tarçın." />'),
        );
    }

    public function test_editorial_card_variants(): void
    {
        $article = [
            'title' => 'Mumunuz neden tünel yapıyor?',
            'category' => ['name' => 'Bakım'],
            'reading_minutes' => 4,
            'excerpt' => 'İlk yakışta 2 saat kuralı ve fitili 5 mm’de tutmanın önemi.',
            'published_at' => Carbon::parse('2026-12-02'),
            'url' => '/blog/mumunuz-neden-tunel-yapiyor',
            'shape' => 'jar',
            'tone' => 'wax',
        ];
        $text = '<span class="editorial-card__meta">Bakım · 4 dk okuma</span><h2 class="editorial-card__title"><a href="/blog/mumunuz-neden-tunel-yapiyor">Mumunuz neden tünel yapıyor?</a></h2>'
            .'<p class="editorial-card__excerpt">İlk yakışta 2 saat kuralı ve fitili 5 mm’de tutmanın önemi.</p>'
            .'<p class="editorial-card__byline"><span>Atölye Ekibi</span><span aria-hidden="true">·</span><time datetime="2026-12-02">2 Aralık 2026</time></p>';
        $arrow = '<span class="link-arrow" aria-hidden="true">Yazıyı Oku'.$this->icon('arrow-right', 'sm').'</span>';

        $this->assertSame(
            '<article class="editorial-card editorial-card--lead"><span class="media media--16x9" aria-hidden="true"><span class="mockup mockup--jar mockup--wax mockup--lit"><i></i></span></span>'
            .'<div class="editorial-card__body">'.$text.$arrow.'</div></article>',
            $this->render('<x-editorial-card :article="$article" lead />', ['article' => $article]),
        );
        $this->assertSame(
            '<article class="editorial-card editorial-card--featured"><span class="media media--3x2" aria-hidden="true"><span class="mockup mockup--jar mockup--wax mockup--lit"><i></i></span></span>'
            .'<div class="editorial-card__body">'.$text.$arrow.'</div></article>',
            $this->render('<x-editorial-card :article="$article" featured />', ['article' => $article]),
        );
        $this->assertSame(
            '<article class="editorial-card"><span class="media media--3x2" aria-hidden="true"><span class="mockup mockup--jar mockup--wax"><i></i></span></span>'
            .'<div class="editorial-card__body">'.$text.'</div></article>',
            $this->render('<x-editorial-card :article="$article" />', ['article' => $article]),
        );
        $this->assertSame(
            '<article class="editorial-card"><span class="editorial-card__meta">Bakım · 4 dk okuma</span><h3 class="editorial-card__title"><a href="/blog/mumunuz-neden-tunel-yapiyor">Mumunuz neden tünel yapıyor?</a></h3>'
            .'<p class="editorial-card__byline"><span>Atölye Ekibi</span><span aria-hidden="true">·</span><time datetime="2026-12-02">2 Aralık 2026</time></p></article>',
            $this->render('<x-editorial-card :article="$article" heading="h3" compact />', ['article' => $article]),
        );
    }

    public function test_inline_product_and_box_slots(): void
    {
        $button = $this->render('<x-button size="sm" href="/urun/amber-ve-sedir">İncele</x-button>');

        $this->assertSame(
            '<aside class="inline-product" aria-label="Yazıda geçen ürün"><span class="media media--1x1" aria-hidden="true"><span class="mockup mockup--jar mockup--wax"><i></i></span></span>'
            .'<div><p class="text-semibold">Amber ve Sedir</p><p class="text-sm text-secondary">Kokulu Mum · 220 g · '.money(45000).'</p></div>'.$button.'</aside>',
            $this->render('<x-inline-product :product="$product" />', ['product' => [
                'name' => 'Amber ve Sedir', 'kind_label' => 'Kokulu Mum', 'size_label' => '220 g', 'price' => 45000,
                'url' => '/urun/amber-ve-sedir', 'shape' => 'jar', 'tone' => 'wax',
            ]]),
        );

        $this->assertSame(
            '<ul class="box-slots" role="list" aria-label="Setinizdeki ürünler">'
            .'<li class="box-slot"><span class="media media--1x1" aria-hidden="true"><span class="mockup mockup--jar mockup--wax"><i></i></span></span><span class="box-slot__name">Amber ve Sedir</span></li>'
            .'<li class="box-slot box-slot--empty"><span class="box-slot__place">'.$this->icon('plus').'</span><span class="box-slot__name">2. Ürün</span></li>'
            .'<li class="box-slot box-slot--empty"><span class="box-slot__place">'.$this->icon('plus').'</span><span class="box-slot__name">3. Ürün</span></li>'
            .'</ul>',
            $this->render('<x-box-slots :items="[[\'name\' => \'Amber ve Sedir\', \'shape\' => \'jar\', \'tone\' => \'wax\']]" />'),
        );
    }

    public function test_action_tiles_safety_list_and_value_list(): void
    {
        $this->assertSame(
            '<ul class="action-tiles" role="list"><li><a class="action-tile" href="/siparis-takibi"><span class="icon-well">'.$this->icon('truck').'</span>'
            .'<span class="stack stack--xs"><span class="action-tile__title">Siparişim Nerede?</span><span class="action-tile__text">Kargo durumunu görün.</span></span></a></li></ul>',
            $this->render('<x-action-tiles :actions="[[\'truck\', \'Siparişim Nerede?\', \'Kargo durumunu görün.\', \'/siparis-takibi\']]" />'),
        );
        $this->assertSame(
            '<ul class="safety-list" role="list"><li class="safety-item">'.$this->icon('flame').'<span><strong>Gözetimsiz Bırakmayın</strong><span class="text-sm text-secondary">Yanan mumu yalnız bırakmayın.</span></span></li></ul>',
            $this->render('<x-safety-list :items="[[\'icon\' => \'flame\', \'title\' => \'Gözetimsiz Bırakmayın\', \'text\' => \'Yanan mumu yalnız bırakmayın.\']]" />'),
        );

        $values = $this->render('<x-value-list />');
        $this->assertStringStartsWith('<ul class="value-list" role="list"><li class="value-list__item">'.$this->icon('gift').'<span><span class="value-list__title">Ücretsiz Hediye Paketi</span>', $values);
        $this->assertStringContainsString("<span class=\"value-list__text\">Her 10\u{00A0}TL’ye 1 puan; 100 puandan itibaren indirim olarak kullanın.</span>", $values);
        $this->assertSame(
            '<ul class="value-list value-list--pair" role="list"><li class="value-list__item">'.$this->icon('gift').'<span><span class="value-list__title">Hediye</span><span class="value-list__text">Paket</span></span></li></ul>',
            $this->render('<x-value-list pair :items="[[\'gift\', \'Hediye\', \'Paket\']]" />'),
        );
    }

    public function test_faq_group_sets_inline_answers_in_a_paragraph_and_keeps_block_html(): void
    {
        $this->assertSame(
            '<section class="faq__group" aria-labelledby="kargo"><h2 class="title-md cluster cluster--xs" id="kargo"><span class="icon-well">'.$this->icon('truck').'</span>Kargo</h2><div class="accordion">'
            .'<details class="accordion__item" name="kargo"><summary class="accordion__summary">Ne zaman gelir?</summary><div class="accordion__content"><div class="prose"><p>1–3 iş günü.</p></div></div></details>'
            .'<details class="accordion__item" name="kargo"><summary class="accordion__summary">Ücret?</summary><div class="accordion__content"><div class="prose"><ul><li>500 TL üstü ücretsiz.</li></ul></div></div></details>'
            .'</div></section>',
            $this->render('<x-faq-group title="Kargo" name="kargo" icon="truck" :items="$items" />', ['items' => [
                ['Ne zaman gelir?', '1–3 iş günü.'],
                ['question' => 'Ücret?', 'answer' => new HtmlString('<ul><li>500 TL üstü ücretsiz.</li></ul>')],
            ]]),
        );
    }

    public function test_care_guide_from_a_type(): void
    {
        $html = $this->render('<x-care-guide :type="$type" />', ['type' => [
            'key' => 'mum', 'title' => 'Kokulu Mum', 'icon' => 'flame', 'lead' => 'Doğru ilk yakış mumun ömrünü belirler.',
            'facts' => [['Bir Yakış', '2–4 saat']], 'steps' => [['İlk Yakışta 2 Saat', 'Yüzey kenara kadar erisin.']],
            'problems' => [['Mum tünel yaptı', 'İlk yakış kısa tutuldu.', 'Bir sonraki yakışı uzun tutun.']],
            'shape' => 'jar', 'tone' => 'wax', 'lit' => true,
        ]]);

        $this->assertSame(
            '<section class="care-guide" id="bk-mum" aria-labelledby="bk-mum-t"><div class="care-guide__aside">'
            .'<span class="media media--3x2" aria-hidden="true"><span class="mockup mockup--jar mockup--wax mockup--lit"><i></i></span></span>'
            .'<div class="stack stack--xs"><h2 class="title-md cluster cluster--xs" id="bk-mum-t"><span class="icon-well">'.$this->icon('flame').'</span>Kokulu Mum</h2><p class="text-sm text-secondary">Doğru ilk yakış mumun ömrünü belirler.</p></div>'
            .'<dl class="kv kv--stacked"><div class="kv__row"><dt>Bir Yakış</dt><dd>2–4 saat</dd></div></dl></div>'
            .'<div class="care-guide__body"><div class="stack stack--md"><h3 class="title-sm">Adım Adım</h3><ol class="care-list care-list--row" role="list"><li class="care-list__item"><div class="stack stack--xs"><p class="text-semibold">İlk Yakışta 2 Saat</p><p class="text-sm text-secondary">Yüzey kenara kadar erisin.</p></div></li></ol></div>'
            .'<div class="stack stack--sm"><h3 class="title-sm">Sorun mu Var?</h3><div class="accordion"><details class="accordion__item" name="issue-mum"><summary class="accordion__summary">Mum tünel yaptı</summary><div class="accordion__content">'
            .'<dl class="kv kv--stacked"><div class="kv__row"><dt>Neden</dt><dd>İlk yakış kısa tutuldu.</dd></div><div class="kv__row"><dt>Çözüm</dt><dd>Bir sonraki yakışı uzun tutun.</dd></div></dl></div></details></div></div></div></section>',
            $html,
        );
    }

    public function test_people_and_their_words(): void
    {
        $this->assertSame(
            '<figure class="quote"><blockquote><p>“Kokular çok doğal.”</p></blockquote><figcaption><strong>Elle Decoration</strong> · Kasım 2026</figcaption></figure>',
            $this->render('<x-quote text="Kokular çok doğal." source="Elle Decoration" meta="Kasım 2026" />'),
        );
        $this->assertSame(
            '<figure class="statement"><blockquote><p>Her mumu elle döküyoruz.</p></blockquote><figcaption><span class="avatar" aria-hidden="true">EK</span><span><strong>Elif Kaya</strong>Kurucu</span></figcaption></figure>',
            $this->render('<x-statement text="Her mumu elle döküyoruz." :author="[\'name\' => \'Elif Kaya\', \'role\' => \'Kurucu\']" />'),
        );
        $this->assertSame(
            '<ul class="team-grid" role="list"><li class="team-grid__member"><span class="avatar avatar--lg" aria-hidden="true">EK</span><h3 class="text-semibold">Elif Kaya</h3><p class="team-grid__role">Kurucu</p><p class="team-grid__text">Kokuları tasarlar.</p></li></ul>',
            $this->render('<x-team-grid :members="[[\'name\' => \'Elif Kaya\', \'role\' => \'Kurucu\', \'text\' => \'Kokuları tasarlar.\']]" />'),
        );
    }

    public function test_job_posting_applies_with_its_title(): void
    {
        $button = $this->render('<x-button href="/basvur/7" aria-label="Başvur: Mum Üretim Sorumlusu">Başvur</x-button>');

        $this->assertSame(
            '<article class="job" aria-labelledby="job-7"><div class="stack stack--sm"><h3 class="job__title" id="job-7">Mum Üretim Sorumlusu</h3><ul class="job__meta" role="list">'
            .'<li>'.$this->icon('clock', 'sm').'Tam zamanlı</li><li>'.$this->icon('map-pin', 'sm').'İstanbul</li><li>'.$this->icon('calendar', 'sm').'Başlangıç: Ocak 2027</li></ul>'
            .'<p>Atölyede üretim.</p></div><div>'.$button.'</div></article>',
            $this->render('<x-job :job="$job" />', ['job' => [
                'id' => 7, 'title' => 'Mum Üretim Sorumlusu', 'employment' => 'Tam zamanlı', 'location' => 'İstanbul',
                'start' => Carbon::parse('2027-01-15'), 'description' => 'Atölyede üretim.', 'apply_url' => '/basvur/7',
            ]]),
        );
    }

    public function test_link_rows_sitemap_and_contrast(): void
    {
        $this->assertSame(
            '<ul class="link-rows" role="list"><li><a href="/hakkimizda">Hakkımızda</a></li><li><a href="/iletisim">İletişim</a></li></ul>',
            $this->render('<x-link-rows :links="[\'Hakkımızda\' => \'/hakkimizda\', \'İletişim\' => \'/iletisim\']" />'),
        );
        $this->assertSame(
            '<div class="sitemap"><section class="sitemap__group" id="sm-shop" aria-labelledby="sm-shop-t"><div class="sitemap__head"><div><h2 class="sitemap__title" id="sm-shop-t">Alışveriş</h2><p class="sitemap__count">2 sayfa</p></div></div>'
            .'<ul class="link-rows" role="list"><li><a href="/mumlar">Mumlar</a></li><li><a href="/difuzorler">Difüzörler</a></li></ul></section></div>',
            $this->render('<x-sitemap :groups="$groups" />', ['groups' => [
                ['key' => 'shop', 'title' => 'Alışveriş', 'links' => ['Mumlar' => '/mumlar', 'Difüzörler' => '/difuzorler']],
            ]]),
        );
        $this->assertSame(
            '<div class="contrast"><section class="contrast__col contrast__col--yes" aria-labelledby="ct-yes"><h3 class="contrast__title" id="ct-yes">Kullanırız</h3><ul class="contrast__list" role="list"><li>'.$this->icon('check').'<span><strong>Soya mumu</strong><span>Temiz yanar.</span></span></li></ul></section>'
            .'<section class="contrast__col contrast__col--no" aria-labelledby="ct-no"><h3 class="contrast__title" id="ct-no">Kullanmayız</h3><ul class="contrast__list" role="list"><li>'.$this->icon('close').'<span><strong>Parafin</strong><span>Petrol türevi.</span></span></li></ul></section></div>',
            $this->render('<x-contrast :yes="[\'title\' => \'Kullanırız\', \'items\' => [[\'Soya mumu\', \'Temiz yanar.\']]]" :no="[\'title\' => \'Kullanmayız\', \'items\' => [[\'Parafin\', \'Petrol türevi.\']]]" />'),
        );
    }

    public function test_video_callout_and_read_more(): void
    {
        $this->assertSame(
            '<figure class="video" aria-labelledby="v1-title"><video class="video__player" controls preload="none" playsinline poster="/video/mum.jpg" aria-labelledby="v1-title">'
            .'<source src="/video/mum.webm" type="video/webm"><source src="/video/mum.mp4" type="video/mp4"><track kind="captions" src="/video/mum.vtt" srclang="tr" label="Türkçe" default></video>'
            .'<figcaption class="video__caption"><span class="video__title" id="v1-title">Mum nasıl dökülür?</span><span class="video__meta">'.$this->icon('volume', 'sm').'Sesli, altyazılı</span><details class="video__transcript"><summary>Videonun Metni</summary><div class="prose"><p>Önce mumu eritiyoruz.</p></div></details></figcaption></figure>',
            $this->render('<x-video src="/video/mum.webm" mp4="/video/mum.mp4" poster="/video/mum.jpg" title="Mum nasıl dökülür?" captions="/video/mum.vtt" id="v1"><p>Önce mumu eritiyoruz.</p></x-video>'),
        );
        $this->assertSame(
            '<aside class="callout callout--warning" aria-label="Güvenlik">'.$this->icon('alert', class: 'callout__icon').'<div class="callout__body"><p class="callout__title">Güvenlik</p><p>Yanan mumu yalnız bırakmayın.</p></div></aside>',
            $this->render('<x-callout kind="warning" title="Güvenlik"><p>Yanan mumu yalnız bırakmayın.</p></x-callout>'),
        );
        $this->assertSame(
            '<div class="read-more" data-read-more><div class="read-more__content" id="rm"><p>Uzun metin.</p></div><button class="read-more__toggle text-link js-only" type="button" aria-expanded="false" aria-controls="rm" hidden>Devamını Oku</button></div>',
            $this->render('<x-read-more id="rm"><p>Uzun metin.</p></x-read-more>'),
        );
    }

    public function test_category_guide_renders_only_with_text(): void
    {
        $html = $this->render('<x-category-guide :category="$category" />', ['category' => ['guide' => [
            'title' => 'Mum Seçimi',
            'intro' => new HtmlString('<p>Kısa giriş.</p>'),
            'sections' => [['title' => 'Oda Büyüklüğü', 'body' => new HtmlString('<p>Küçük oda için 180 g.</p>')]],
        ]]]);

        $this->assertStringStartsWith('<section class="section" aria-labelledby="cg-guide"><div class="container"><div class="doc-layout"><div class="doc-layout__toc"><nav class="toc" aria-labelledby="cg-guide-toc" data-toc>', $html);
        $this->assertStringContainsString('<ol class="toc__list" role="list"><li><a href="#oda-buyuklugu">Oda Büyüklüğü</a></li></ol>', $html);
        $this->assertStringContainsString('<div class="read-more read-more--long" data-read-more><div class="read-more__content" id="cg-guide-text"><div class="prose"><p>Kısa giriş.</p><h3 id="oda-buyuklugu">Oda Büyüklüğü</h3><p>Küçük oda için 180 g.</p></div></div>', $html);
        $this->assertSame('', $this->render('<x-category-guide :category="[\'guide\' => null]" />'));
    }

    public function test_helpful_asks_once_and_thanks_after_an_answer(): void
    {
        $html = $this->render('<x-helpful question="Bu yazı işinize yaradı mı?" id="ar-helpful" action="/blog/tunel" />');

        $this->assertMatchesRegularExpression('~^<form class="helpful" action="/blog/tunel" method="post" data-helpful><input type="hidden" name="_token" value="[^"]*" autocomplete="off"><p class="helpful__question" id="ar-helpful-q">Bu yazı işinize yaradı mı\?</p>~', $html);
        $this->assertStringContainsString('<div class="helpful__answers" role="group" aria-labelledby="ar-helpful-q"><button', $html);
        $this->assertStringEndsWith('</div><p class="helpful__thanks" hidden data-helpful-thanks tabindex="-1">Teşekkürler, geri bildiriminiz bize ulaştı.</p></form>', $html);

        $answered = $this->render('<x-helpful question="Bu yazı işinize yaradı mı?" id="ar-helpful" action="/blog/tunel" answered />');
        $this->assertStringContainsString('<div class="helpful__answers" role="group" aria-labelledby="ar-helpful-q" hidden>', $answered);
        $this->assertStringContainsString('<p class="helpful__thanks" data-helpful-thanks tabindex="-1">', $answered);
    }

    public function test_plan_cards_sit_in_their_grid_or_alone(): void
    {
        $badge = $this->render('<x-badge variant="inverse">Önerilen</x-badge>');
        $button = $this->render('<x-button href="/abonelik">Seç</x-button>');

        $this->assertSame(
            '<ul class="plan-grid" role="list"><li><article class="plan-card plan-card--featured" aria-labelledby="plan-aylkkutu"><div class="plan-card__head">'
            .'<span class="plan-card__top"><span class="plan-card__eyebrow">Abonelik</span>'.$badge.'</span><h3 class="plan-card__title" id="plan-aylkkutu">Aylık Kutu</h3>'
            .'<p class="plan-card__price">450,00 TL <span class="plan-card__unit">/ ay</span></p></div>'
            .'<ul class="plan-card__list" role="list"><li>'.$this->icon('check', 'sm').'<span>Her ay bir mum</span></li></ul><div>'.$button.'</div></article></li></ul>',
            $this->render('<x-plan-grid><x-plan-card title="Aylık Kutu" eyebrow="Abonelik" price="450,00 TL" unit="/ ay" :items="[\'Her ay bir mum\']" featured flag="Önerilen"><x-slot:action><x-button href="/abonelik">Seç</x-button></x-slot:action></x-plan-card></x-plan-grid>'),
        );
        $this->assertSame(
            '<article class="plan-card" aria-labelledby="plan-altnyelik"><div class="plan-card__head"><h3 class="plan-card__title" id="plan-altnyelik">Altın Üyelik</h3></div>'
            .'<ul class="plan-card__list" role="list"><li>'.$this->icon('check', 'sm').'<span>Her 10 TL’ye 2 puan</span></li></ul></article>',
            $this->render('<x-plan-card title="Altın Üyelik" :items="[\'Her 10 TL’ye 2 puan\']" />'),
        );
    }

    public function test_photos_proof_and_label_preview_use_the_media_component(): void
    {
        $this->assertSame(
            '<ul class="ugc" role="list"><li><figure class="ugc__item"><span class="media media--1x1" role="img" aria-label="@elif.evde paylaşımı: Amber ve Sedir"><span class="mockup mockup--jar mockup--wax"><i></i></span></span>'
            .'<figcaption class="ugc__caption"><span class="ugc__handle" translate="no">@elif.evde</span><a href="/urun/amber-ve-sedir">Amber ve Sedir</a></figcaption></figure></li></ul>',
            $this->render('<x-customer-photos :photos="$photos" />', ['photos' => [
                ['handle' => '@elif.evde', 'product' => ['name' => 'Amber ve Sedir', 'url' => '/urun/amber-ve-sedir', 'shape' => 'jar', 'tone' => 'wax']],
            ]]),
        );

        $proof = $this->render('<x-delivery-proof image="/img/teslim.jpg" caption="Kapı önüne bırakıldı." />');
        $this->assertStringStartsWith('<figure class="delivery-proof"><span class="media media--3x2"><picture>', $proof);
        $this->assertStringContainsString('alt="Teslimat fotoğrafı" loading="lazy" decoding="async"></picture></span>', $proof);
        $this->assertStringEndsWith('<figcaption class="delivery-proof__caption">'.$this->icon('camera', 'sm').'<span>Kapı önüne bırakıldı.</span></figcaption></figure>', $proof);
        $this->assertSame('', $this->render('<x-delivery-proof :shipment="[\'proof_url\' => null]" />'));

        $this->assertSame(
            '<figure class="label-preview" data-style="hand" aria-labelledby="en-preview-caption"><span class="media media--4x5" aria-hidden="true"><span class="mockup mockup--jar mockup--wax"><i></i></span></span>'
            .'<p class="label-preview__text" aria-hidden="true" data-engrave-preview data-placeholder="Etiket metniniz">Elif’e</p>'
            .'<figcaption class="text-sm text-secondary" id="en-preview-caption">Ön izleme temsilidir; etiket gerçek boyutunda 6 × 3 cm.</figcaption></figure>',
            $this->render('<x-label-preview text="Elif’e" variant="hand" />'),
        );
    }
}
