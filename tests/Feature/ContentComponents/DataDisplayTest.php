<?php

namespace Tests\Feature\ContentComponents;

class DataDisplayTest extends ContentComponentTestCase
{
    public function test_key_value_rows_with_numbers_and_an_action(): void
    {
        $html = $this->render('<x-kv :items="$items" variant="stacked grid" />', ['items' => [
            ['Sipariş No', 'MG-1042'],
            ['label' => 'Toplam', 'value' => '450,00 TL', 'numeric' => true],
            ['label' => 'Kart', 'value' => '•••• 4242', 'action' => ['href' => '/kart', 'hidden' => ': ödeme kartı']],
        ]]);

        $this->assertSame(
            '<dl class="kv kv--stacked kv--grid">'
            .'<div class="kv__row"><dt>Sipariş No</dt><dd>MG-1042</dd></div>'
            .'<div class="kv__row"><dt>Toplam</dt><dd class="numeric">450,00 TL</dd></div>'
            .'<div class="kv__row"><dt>Kart</dt><dd>•••• 4242<a class="text-link kv__action" href="/kart">Değiştir<span class="visually-hidden">: ödeme kartı</span></a></dd></div>'
            .'</dl>',
            $html,
        );
        $this->assertSame(
            '<dl class="kv"><div class="kv__row"><dt>Kargo</dt><dd>Ücretsiz</dd></div></dl>',
            $this->render('<x-kv :items="[\'Kargo\' => \'Ücretsiz\']" />'),
        );
    }

    public function test_summary_list_rows_link_to_their_step(): void
    {
        $this->assertSame(
            '<dl class="summary-list"><div class="summary-list__row"><dt class="summary-list__key">Adres</dt><dd class="summary-list__value">Moda Cad. 12, Kadıköy</dd>'
            .'<dd class="summary-list__action"><a class="text-link" href="/odeme/adres">Değiştir<span class="visually-hidden"> teslimat adresi</span></a></dd></div></dl>',
            $this->render('<x-summary-list :rows="$rows" />', ['rows' => [
                ['key' => 'Adres', 'value' => 'Moda Cad. 12, Kadıköy', 'href' => '/odeme/adres', 'hidden' => 'teslimat adresi'],
            ]]),
        );
    }

    public function test_progress_ring_draws_the_share_without_inline_style(): void
    {
        $this->assertSame(
            '<span class="ring ring--md" role="img" aria-label="Sonraki gönderime 58 gün"><svg class="ring__svg" viewBox="0 0 36 36" aria-hidden="true">'
            .'<circle class="ring__track" cx="18" cy="18" r="15.915"/><circle class="ring__value" cx="18" cy="18" r="15.915" pathLength="100" stroke-dasharray="36 100"/>'
            .'</svg><span class="ring__center" aria-hidden="true">58</span></span>',
            $this->render('<x-progress-ring :value="32" :max="90" label="Sonraki gönderime 58 gün" center="58" />'),
        );
        $this->assertStringContainsString('stroke-dasharray="100 100"', $this->render('<x-progress-ring :value="120" :max="90" label="Doldu" center="%100" size="lg" />'));
        $this->assertStringContainsString('stroke-dasharray="0 100"', $this->render('<x-progress-ring :value="5" :max="0" label="Yok" center="0" />'));
    }

    public function test_bar_chart_names_every_value_in_text(): void
    {
        $html = $this->render('<x-chart.bar title="Aylık Satış" :series="[\'Mum\', \'Difüzör\']" :rows="$rows" unit=" adet" id="sales" />', [
            'rows' => [['Ekim', [12, 8]], ['label' => 'Kasım', 'values' => [1500, 0]]],
        ]);

        $this->assertStringStartsWith(
            '<figure class="chart" aria-labelledby="sales-title"><figcaption class="chart__title" id="sales-title">Aylık Satış</figcaption>'
            .'<ul class="chart__legend" role="list"><li class="chart__legend-item"><span class="chart__key" data-series="1" aria-hidden="true"></span>Mum</li>'
            .'<li class="chart__legend-item"><span class="chart__key" data-series="2" aria-hidden="true"></span>Difüzör</li></ul>',
            $html,
        );
        $this->assertStringContainsString(
            '<div class="chart__row"><span class="chart__label">Ekim</span><svg class="chart__bar" viewBox="0 0 100 10" preserveAspectRatio="none" role="img" aria-label="Ekim: Mum 12 adet, Difüzör 8 adet">'
            .'<rect class="chart__seg" data-series="1" x="0.00" y="0" width="0.80" height="10"><title>Mum: 12 adet</title></rect>'
            .'<rect class="chart__seg" data-series="2" x="0.80" y="0" width="0.53" height="10"><title>Difüzör: 8 adet</title></rect>'
            .'</svg><span class="chart__total">20 adet</span></div>',
            $html,
        );
        $this->assertStringContainsString('aria-label="Kasım: Mum 1.500 adet, Difüzör 0 adet"><rect class="chart__seg" data-series="1" x="0.00" y="0" width="100.00" height="10"><title>Mum: 1.500 adet</title></rect></svg>', $html);
        $this->assertStringContainsString(
            '<details class="chart__data"><summary>Tablo Olarak Göster</summary><div class="table-wrap"><table class="table"><caption class="visually-hidden">Aylık Satış</caption>'
            .'<thead><tr><th scope="col">Dönem</th><th scope="col" class="is-numeric">Mum</th><th scope="col" class="is-numeric">Difüzör</th><th scope="col" class="is-numeric">Toplam</th></tr></thead>'
            .'<tbody><tr><th scope="row">Ekim</th><td class="is-numeric">12 adet</td><td class="is-numeric">8 adet</td><td class="is-numeric">20 adet</td></tr>',
            $html,
        );
        $this->assertStringEndsWith('</tbody></table></div></details></figure>', $html);
    }

    public function test_heatmap_levels_and_its_scale(): void
    {
        $this->assertSame(
            '<figure class="chart" aria-labelledby="heat-title"><figcaption class="chart__title" id="heat-title">Saatlere Göre Sipariş</figcaption>'
            .'<div class="table-wrap"><table class="heatmap"><thead><tr><td></td><th scope="col">09</th><th scope="col">12</th></tr></thead>'
            .'<tbody><tr><th scope="row">Pzt</th><td class="heatmap__cell" data-level="1">2</td><td class="heatmap__cell" data-level="5">10</td></tr>'
            .'<tr><th scope="row">Sal</th><td class="heatmap__cell" data-level="1">0</td><td class="heatmap__cell" data-level="3">5</td></tr></tbody></table></div>'
            .'<div class="chart-scale"><span class="chart-scale__label">Az</span><span class="chart-scale__bar" aria-hidden="true"></span><span class="chart-scale__label">Çok</span></div></figure>',
            $this->render('<x-chart.heatmap title="Saatlere Göre Sipariş" :columns="[\'09\', \'12\']" :rows="[[\'Pzt\', [2, 10]], [\'Sal\', [0, 5]]]" low="Az" high="Çok" />'),
        );
        $this->assertSame(
            '<div class="chart-scale chart-scale--diverging"><span class="chart-scale__label">Düşük</span><span class="chart-scale__mid">Ortalama</span><span class="chart-scale__bar" aria-hidden="true"></span><span class="chart-scale__label">Yüksek</span></div>',
            $this->render('<x-chart.scale low="Düşük" high="Yüksek" mid="Ortalama" diverging />'),
        );
    }

    public function test_status_board_says_the_thirty_days_in_one_sentence(): void
    {
        $html = $this->render('<x-status-board :services="$services" />', ['services' => [
            ['name' => 'Kargo Takibi', 'description' => 'Sipariş durumu ve bildirimler', 'tone' => 'warning', 'days' => ['ok', 'minor', 'major', 'ok'], 'uptime' => 99.4],
            ['name' => 'E-posta ve SMS', 'description' => 'Bildirimler', 'days' => ['ok', 'ok'], 'uptime' => 100],
        ]]);

        $this->assertStringContainsString(
            '<li class="status-board__row"><div class="status-board__head"><h3 class="status-board__name">Kargo Takibi<span class="status-board__desc">Sipariş durumu ve bildirimler</span></h3><span class="status status--warning">Gecikmeli</span></div>'
            .'<div class="uptime" role="img" aria-label="Kargo Takibi, son 30 gün: %99,40 erişilebilir, 2 günde sorun"><span class="uptime__day"></span><span class="uptime__day" data-state="minor"></span><span class="uptime__day" data-state="major"></span><span class="uptime__day"></span></div>'
            .'<div class="status-board__scale" aria-hidden="true"><span>30 gün önce</span><span>%99,40 erişilebilir</span><span>Bugün</span></div></li>',
            $html,
        );
        $this->assertStringContainsString('<span class="status status--success">Çalışıyor</span></div><div class="uptime" role="img" aria-label="E-posta ve SMS, son 30 gün: %100 erişilebilir">', $html);
        $this->assertStringStartsWith('<ul class="status-board" role="list">', $html);
    }

    public function test_copy_field_and_avatar(): void
    {
        $button = $this->render('<x-button size="sm" icon-start="copy" class="js-only" data-copy="MUM10" aria-label="İndirim kodu kopyala"><span class="copy-field__text">Kopyala</span></x-button>');

        $this->assertSame(
            '<div class="copy-field"><span class="copy-field__value">MUM10</span>'.$button.'</div>',
            $this->render('<x-copy-field value="MUM10" label="İndirim kodu" />'),
        );
        $this->assertStringStartsWith(
            '<div class="copy-field copy-field--long copy-field--url"><span class="copy-field__value">fevehan.com/davet/elif</span>',
            $this->render('<x-copy-field value="https://fevehan.com/davet/elif" label="Davet bağlantısı" url />'),
        );
        $this->assertSame('<span class="avatar avatar--lg" aria-hidden="true">EK</span>', $this->render('<x-avatar initials="EK" size="lg" />'));
    }

    public function test_az_index_groups_by_the_turkish_alphabet(): void
    {
        $html = $this->render('<x-az-index :items="$items" />', ['items' => [
            ['name' => 'Çam', 'url' => '/notalar/cam'],
            ['name' => 'İncir', 'url' => '/notalar/incir'],
            ['name' => 'Amber', 'url' => '/notalar/amber'],
            ['name' => 'Ylang Ylang', 'url' => '/notalar/ylang'],
        ]]);

        $this->assertSame(
            '<div class="az-index">'
            .'<section class="az-group" aria-labelledby="harf-0"><h3 class="az-group__letter" id="harf-0" translate="no">A</h3><ul class="az-group__list" role="list"><li><a href="/notalar/amber">Amber</a></li></ul></section>'
            .'<section class="az-group" aria-labelledby="harf-3"><h3 class="az-group__letter" id="harf-3" translate="no">Ç</h3><ul class="az-group__list" role="list"><li><a href="/notalar/cam">Çam</a></li></ul></section>'
            .'<section class="az-group" aria-labelledby="harf-11"><h3 class="az-group__letter" id="harf-11" translate="no">İ</h3><ul class="az-group__list" role="list"><li><a href="/notalar/incir">İncir</a></li></ul></section>'
            .'<section class="az-group" aria-labelledby="harf-27"><h3 class="az-group__letter" id="harf-27" translate="no">Y</h3><ul class="az-group__list" role="list"><li><a href="/notalar/ylang">Ylang Ylang</a></li></ul></section>'
            .'</div>',
            $html,
        );
    }
}
