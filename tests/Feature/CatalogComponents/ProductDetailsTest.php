<?php

namespace Tests\Feature\CatalogComponents;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Fluent;
use Tests\Feature\CatalogComponents\Concerns\BuildsCatalogFixtures;
use Tests\TestCase;

class ProductDetailsTest extends TestCase
{
    use BuildsCatalogFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app()->setLocale('tr');
    }

    public function test_the_meter_fills_its_level_and_reads_it_out(): void
    {
        $this->assertSame(
            '<div class="meter" data-level="2"><div class="meter__header"><span>Koku Yoğunluğu</span><span class="meter__value">Hafif</span></div>'
            .'<div class="meter__track" role="img" aria-label="Koku Yoğunluğu: 5 üzerinden 2, Hafif">'
            .str_repeat('<span class="meter__segment"></span>', 5).'</div>'
            .'<div class="meter__scale" aria-hidden="true"><span>Hafif</span><span>Yoğun</span></div></div>',
            (string) $this->blade('<x-meter label="Koku Yoğunluğu" :level="2" />'),
        );

        $this->blade('<x-meter label="Sıcaklık" :level="9" :scale="[\'Ferah\', \'Sıcak\']" :names="[5 => \'Çok sıcak\']" />')
            ->assertSee('data-level="5"', false)
            ->assertSee('<span class="meter__value">Çok sıcak</span>', false)
            ->assertSee('<span>Ferah</span><span>Sıcak</span>', false);
    }

    public function test_scent_notes_group_the_models_by_tier_and_link_the_notes(): void
    {
        $notes = [
            new Fluent(['name' => 'Sedir', 'url' => '/notalar/sedir/', 'pivot' => ['tier' => 'base', 'sort' => 1]]),
            new Fluent(['name' => 'Bergamot', 'url' => null, 'pivot' => ['tier' => 'top', 'sort' => 0]]),
            new Fluent(['name' => 'Kakule', 'url' => null, 'pivot' => ['tier' => 'top', 'sort' => 1]]),
            new Fluent(['name' => 'Amber', 'url' => '/notalar/amber/', 'pivot' => ['tier' => 'base', 'sort' => 2]]),
        ];

        $this->assertSame(
            '<dl class="scent-notes"><div class="scent-notes__tier"><dt class="scent-notes__label">Üst Notalar</dt><dd class="scent-notes__values">Bergamot, kakule</dd></div>'
            .'<div class="scent-notes__tier"><dt class="scent-notes__label">Alt Notalar</dt><dd class="scent-notes__values"><a href="/notalar/sedir/">Sedir</a>, <a href="/notalar/amber/">amber</a></dd></div></dl>',
            (string) $this->blade('<x-scent-notes :notes="$notes" />', ['notes' => $notes]),
        );
    }

    public function test_scent_notes_also_take_plain_tiers(): void
    {
        $html = (string) $this->blade('<x-scent-notes :notes="$notes" />', ['notes' => [
            ['top', 'Bergamot, limon'],
            ['Orta Notalar', ['Yasemin', 'Gül']],
        ]]);

        $this->assertSame(
            '<dl class="scent-notes"><div class="scent-notes__tier"><dt class="scent-notes__label">Üst Notalar</dt><dd class="scent-notes__values">Bergamot, limon</dd></div>'
            .'<div class="scent-notes__tier"><dt class="scent-notes__label">Orta Notalar</dt><dd class="scent-notes__values">Yasemin, gül</dd></div></dl>',
            $html,
        );
    }

    public function test_spec_grid_care_list_and_safety_note(): void
    {
        $specs = [['flame', 'Yanma Süresi', '45–50 saat'], ['icon' => null, 'label' => 'Ağırlık', 'value' => '220 g']];

        $grid = (string) $this->blade('<x-spec-grid :specs="$specs" />', ['specs' => $specs]);

        $this->assertStringStartsWith('<dl class="spec-grid"><div class="spec-grid__item"><dt><svg class="icon icon--sm"', $grid);
        $this->assertStringContainsString('Yanma Süresi</dt><dd>45–50 saat</dd></div>', $grid);
        $this->assertStringContainsString('<div class="spec-grid__item"><dt>Ağırlık</dt><dd>220 g</dd></div></dl>', $grid);

        $this->assertSame(
            '<ol class="care-list" role="list"><li class="care-list__item">Fitili 5 mm’ye kesin.</li><li class="care-list__item">İlk yakışta yüzey tamamen erisin.</li></ol>',
            (string) $this->blade('<x-product.care-list :steps="[\'Fitili 5 mm’ye kesin.\', \'İlk yakışta yüzey tamamen erisin.\']" />'),
        );

        $note = (string) $this->blade('<x-product.safety-note warning="Yanan mumu gözetimsiz bırakmayın." statements="H317, P102" />');

        $this->assertStringStartsWith('<div class="safety-note"><svg', $note);
        $this->assertStringContainsString('<p><strong>Uyarı.</strong> Yanan mumu gözetimsiz bırakmayın.</p><p class="text-sm text-secondary">H317, P102</p></div></div>', $note);
    }

    public function test_the_hazard_label_names_the_maker_and_the_data_sheet(): void
    {
        $template = '<x-product.hazard signal="Dikkat" :pictograms="[[\'candle-unattended\', \'Gözetimsiz bırakmayın\']]" allergens="linalool, limonene" warning="Alerjik reaksiyona neden olabilir." sku="MUM-AMB-220" />';
        $html = $this->squish((string) $this->blade($template));

        $this->assertStringContainsString('<ul class="hazard-list" role="list" aria-label="Güvenlik işaretleri"><li class="hazard">', $html);
        $this->assertStringContainsString('<span>Gözetimsiz bırakmayın</span></li></ul>', $html);
        $this->assertStringContainsString('<p class="hazard-signal">Dikkat</p>', $html);
        $this->assertStringContainsString('<ul class="text-sm hazard-allergens"><li>Linalool</li><li>Limonene</li></ul>', $html);
        $this->assertStringContainsString('<dt>İmalatçı</dt><dd>'.e(config('shop.company.legal')).', '.e(config('shop.company.address')).'</dd>', $html);
        $this->assertStringContainsString('<dd>MUM-AMB-220 · parti numarası ürünün altında</dd>', $html);
        $this->assertStringNotContainsString('Güvenlik Bilgi Formu (PDF)', $html, 'no file, no link');

        Storage::fake('local');
        Storage::disk('local')->put('legal/gbf/mum-amb-220.pdf', '%PDF-1.4');
        $html = $this->squish((string) $this->blade($template));

        $this->assertStringContainsString('href="'.e(route('product-safety', ['gbf' => 'mum-amb-220'])).'"', $html);
        $this->assertStringContainsString('Güvenlik Bilgi Formu (PDF)', $html);
    }

    public function test_the_size_guide_draws_each_size(): void
    {
        $html = (string) $this->blade('<x-product.size-guide :sizes="$sizes" />', ['sizes' => [
            ['small', 'Küçük', '120 g · 7 × 6 cm', '25–30 saat', '10 m²’ye kadar'],
            ['code' => 'large', 'name' => 'Büyük', 'meta' => '400 g · 10 × 9 cm', 'burn' => '80–90 saat', 'room' => '40 m² ve üzeri'],
        ]]);

        $this->assertStringStartsWith('<details class="size-guide"><summary class="size-guide__summary">', $html);
        $this->assertStringContainsString('Boyutları ve Oda Büyüklüğünü Karşılaştırın</summary><ul class="size-compare" role="list">', $html);
        $this->assertStringContainsString('<li class="size-compare__item size-compare__item--small">', $html);
        $this->assertStringContainsString('<li class="size-compare__item size-compare__item--large">', $html);
        $this->assertStringContainsString('<span class="size-compare__name">Büyük</span><span class="size-compare__meta">400 g · 10 × 9 cm</span>', $html);
    }

    public function test_layering_shows_at_most_two_pairs_linked_to_the_second_product(): void
    {
        $first = $this->product();
        $second = $this->product(['name' => 'Beyaz Ada Çayı Kokulu Mum', 'url' => 'https://shop.test/beyaz-ada-cayi-kokulu-mum', 'tone' => 'sage']);
        $pairs = [[$first, $second, 'Akşam salonda.'], ['products' => [$first, $second], 'name' => 'Sabah ve akşam'], [$first, $second]];

        $html = (string) $this->blade('<x-product.layering :pairs="$pairs" />', ['pairs' => $pairs]);

        $this->assertStringContainsString('<section class="stack stack--md" aria-labelledby="layer-title">', $html);
        $this->assertStringContainsString('<h2 class="title-md" id="layer-title">Katmanlayın</h2>', $html);
        $this->assertSame(2, substr_count($html, '<li class="layering__item">'));
        $this->assertStringContainsString('<a class="layering__title" href="https://shop.test/beyaz-ada-cayi-kokulu-mum">Amber ve Sedir Kokulu Mum + Beyaz Ada Çayı Kokulu Mum</a><p class="text-sm text-secondary">Akşam salonda.</p>', $html);
        $this->assertStringContainsString('>Sabah ve akşam</a>', $html);

        $this->assertSame('', trim((string) $this->blade('<x-product.layering :pairs="[]" />')));
    }

    public function test_questions_show_the_answer_and_who_gave_it(): void
    {
        $questions = [['question' => 'Kapağı var mı?', 'answer' => 'Evet, ahşap kapakla gelir.', 'answered_at' => now()->subWeeks(2)]];

        $html = $this->squish((string) $this->blade('<x-product.questions :questions="$questions" />', ['questions' => $questions]));

        $this->assertStringContainsString('<h2 class="title-md" id="qa-title">Soru ve Cevap</h2>', $html);
        $this->assertStringContainsString('<li class="qa"><p class="qa__question">Kapağı var mı?</p><p class="qa__answer">Evet, ahşap kapakla gelir.</p><p class="qa__meta">Mağaza · <time', $html);
        $this->assertStringContainsString('href="'.e(route('contact', ['topic' => 'product'])).'"', $html);
        $this->assertStringContainsString('<a class="text-link" href="'.route('faq').'">Sıkça Sorulanlar</a>', $html);
    }
}
