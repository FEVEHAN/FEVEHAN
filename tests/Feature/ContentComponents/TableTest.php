<?php

namespace Tests\Feature\ContentComponents;

use Illuminate\Support\HtmlString;

class TableTest extends ContentComponentTestCase
{
    public function test_a_data_table_stacks_into_cards_and_keeps_its_roles(): void
    {
        $html = $this->render(
            '<x-table caption="Son Girişler" id="sec-history-table" :columns="$columns" :rows="$rows" :row-header="false" />',
            [
                'columns' => ['Tarih', 'Cihaz', 'Konum'],
                'rows' => [['16 Aralık 2026, 11:42', 'Mac · Safari', 'İstanbul']],
            ],
        );

        $this->assertSame(
            '<div class="table-wrap"><table class="table table--stack" role="table">'
            .'<caption id="sec-history-table-caption" class="visually-hidden">Son Girişler</caption>'
            .'<thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader">Tarih</th><th scope="col" role="columnheader">Cihaz</th><th scope="col" role="columnheader">Konum</th></tr></thead>'
            .'<tbody role="rowgroup"><tr role="row"><td role="cell" data-label="Tarih">16 Aralık 2026, 11:42</td><td role="cell" data-label="Cihaz">Mac · Safari</td><td role="cell" data-label="Konum">İstanbul</td></tr></tbody>'
            .'</table></div>',
            $html,
        );
    }

    public function test_the_first_cell_heads_its_row_and_a_selected_row_says_so(): void
    {
        $html = $this->render(
            '<x-table caption="Sipariş Özeti" :columns="$columns" :rows="$rows" :numeric="[1, 2]" />',
            [
                'columns' => ['Ürün', 'Adet', 'Tutar'],
                'rows' => [
                    ['Amber ve Sedir', '1', '450,00 TL'],
                    ['cells' => ['Kuru Gül', '2', '900,00 TL'], 'selected' => true],
                ],
            ],
        );

        $this->assertStringContainsString('<caption id="siparis-ozeti-caption" class="visually-hidden">Sipariş Özeti</caption>', $html);
        $this->assertStringContainsString('<th scope="col" role="columnheader" class="is-numeric">Adet</th>', $html);
        $this->assertStringContainsString(
            '<tr role="row"><th scope="row" role="rowheader">Amber ve Sedir</th><td role="cell" class="is-numeric" data-label="Adet">1</td><td role="cell" class="is-numeric" data-label="Tutar">450,00 TL</td></tr>',
            $html,
        );
        $this->assertStringContainsString(
            '<tr role="row" data-state="selected"><th scope="row" role="rowheader"><span class="visually-hidden">Seçili: </span>Kuru Gül</th>',
            $html,
        );
    }

    public function test_a_plain_table_without_stacking_has_no_aria_roles(): void
    {
        $this->assertSame(
            '<div class="table-wrap"><table class="table table--plain"><caption id="olculer-caption" class="visually-hidden">Ölçüler</caption>'
            .'<thead><tr><th scope="col">Boy</th><th scope="col">Ağırlık</th></tr></thead>'
            .'<tbody><tr><th scope="row">S</th><td>180 g</td></tr></tbody></table></div>',
            $this->render('<x-table caption="Ölçüler" :columns="[\'Boy\', \'Ağırlık\']" :rows="[[\'S\', \'180 g\']]" :stack="false" plain />'),
        );
    }

    public function test_hand_written_rows_go_inside_the_same_frame(): void
    {
        $html = $this->render('<x-table caption="Puan Geçmişi" class="table--compact"><thead><tr><th scope="col">Tarih</th></tr></thead><tbody><tr><td>2 Aralık</td></tr></tbody></x-table>');

        $this->assertSame(
            '<div class="table-wrap"><table class="table table--compact"><caption id="puan-gecmisi-caption" class="visually-hidden">Puan Geçmişi</caption>'
            .'<thead><tr><th scope="col">Tarih</th></tr></thead><tbody><tr><td>2 Aralık</td></tr></tbody></table></div>',
            $html,
        );
    }

    public function test_cell_text_is_escaped_and_html_cells_are_kept(): void
    {
        $html = $this->render('<x-table caption="Kodlar" :columns="$columns" :rows="$rows" />', [
            'columns' => ['Kod', new HtmlString('Durum <span class="visually-hidden">(güncel)</span>')],
            'rows' => [['<b>MUM10</b>', new HtmlString('<span class="badge">Geçerli</span>')]],
        ]);

        $this->assertStringContainsString('&lt;b&gt;MUM10&lt;/b&gt;', $html);
        $this->assertStringContainsString('data-label="Durum (güncel)"><span class="badge">Geçerli</span></td>', $html);
    }
}
