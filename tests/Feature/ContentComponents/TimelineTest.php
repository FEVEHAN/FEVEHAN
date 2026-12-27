<?php

namespace Tests\Feature\ContentComponents;

use Illuminate\Support\Carbon;

class TimelineTest extends ContentComponentTestCase
{
    public function test_each_step_carries_its_state_and_the_current_one_is_marked(): void
    {
        $html = $this->render('<x-timeline :items="$items" />', ['items' => [
            ['title' => 'Sipariş Alındı', 'meta' => '2 Aralık, 10:42', 'state' => 'complete'],
            ['Kargoya Verildi', '3 Aralık, 16:05', 'current'],
            ['title' => 'Adres Bulunamadı', 'meta' => null, 'state' => 'problem'],
            ['title' => 'Teslim Edildi', 'meta' => '', 'state' => null],
        ]]);

        $this->assertSame(
            '<ol class="timeline" role="list">'
            .'<li class="timeline__item" data-state="complete"><span class="timeline__marker">'.$this->icon('check').'</span><span class="timeline__title">Sipariş Alındı</span><span class="timeline__meta">2 Aralık, 10:42</span></li>'
            .'<li class="timeline__item" data-state="current" aria-current="step"><span class="timeline__marker"></span><span class="timeline__title">Kargoya Verildi</span><span class="timeline__meta">3 Aralık, 16:05</span></li>'
            .'<li class="timeline__item" data-state="problem"><span class="timeline__marker">'.$this->icon('close').'</span><span class="timeline__title">Adres Bulunamadı</span></li>'
            .'<li class="timeline__item"><span class="timeline__marker"></span><span class="timeline__title">Teslim Edildi</span></li>'
            .'</ol>',
            $html,
        );
    }

    public function test_a_one_letter_prefix_word_never_breaks_at_its_hyphen(): void
    {
        $html = $this->render('<x-timeline :items="$items" />', ['items' => [
            ['e-Arşiv Fatura', 'Takip numarası e-postayla gelir.', null],
            ['Teslim Edildi', '26–28 Aralık · ORD-2026-000357 <b>', null],
        ]]);

        $this->assertStringContainsString('<span class="timeline__title"><span class="text-nowrap">e-Arşiv</span> Fatura</span>', $html);
        $this->assertStringContainsString('<span class="timeline__meta">Takip numarası <span class="text-nowrap">e-postayla</span> gelir.</span>', $html);
        $this->assertStringContainsString('<span class="timeline__meta">26–28 Aralık · ORD-2026-000357 &lt;b&gt;</span>', $html);
    }

    public function test_long_entries_stack_on_phones(): void
    {
        $this->assertStringStartsWith(
            '<ol class="timeline timeline--stack" role="list">',
            $this->render('<x-timeline :items="[[\'Sipariş Alındı\', null, null]]" stack />'),
        );
    }

    public function test_relative_time_keeps_the_exact_date_for_the_machine(): void
    {
        Carbon::setTestNow('2026-12-18 12:00:00');

        $this->assertSame(
            '<time datetime="2026-12-04" data-relative>2 hafta önce</time>',
            $this->render('<x-relative-time datetime="2026-12-04" />'),
        );
        $this->assertSame(
            '<time datetime="2026-12-18T09:30:00+03:00" class="text-sm" data-relative>2 saat önce</time>',
            $this->render('<x-relative-time :datetime="$at" class="text-sm" />', ['at' => Carbon::parse('2026-12-18 09:30:00')]),
        );

        app()->setLocale('en');
        $this->assertSame(
            '<time datetime="2026-12-04" data-relative>2 weeks ago</time>',
            $this->render('<x-relative-time datetime="2026-12-04" />'),
        );

        Carbon::setTestNow();
    }
}
