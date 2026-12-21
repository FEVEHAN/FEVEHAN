<?php

namespace Tests\Feature\ContentComponents;

use Illuminate\Support\Facades\Cache;

class QrTest extends ContentComponentTestCase
{
    public function test_the_symbol_matches_the_design_systems_svg_module_for_module(): void
    {
        $expected = trim((string) file_get_contents(__DIR__.'/fixtures/qr-return-link.svg'));

        $this->assertSame(
            $expected,
            $this->render('<x-qr value="https://fevehan.com/iade/r-1042" label="İade kodunun karekodu" />'),
        );
    }

    public function test_the_svg_has_a_white_ground_a_quiet_zone_and_an_accessible_name(): void
    {
        $html = $this->render('<x-qr :value="$code" :label="$label" class="qr--sm" />', [
            'code' => 'YK-48213907',
            'label' => 'İade kodunun karekodu, YK-48 213 907',
        ]);

        $this->assertMatchesRegularExpression(
            '~^<svg class="qr qr--sm" viewBox="0 0 (\d+) \1" role="img" aria-label="İade kodunun karekodu, YK-48 213 907" shape-rendering="crispEdges">'
            .'<rect width="\1" height="\1" fill="#fff"/><path fill="#000" d="(M\d+ \d+h1v1h-1z)+"/></svg>$~',
            $html,
        );

        preg_match_all('~M(\d+) (\d+)h1v1h-1z~', $html, $modules);
        preg_match('~viewBox="0 0 (\d+)~', $html, $size);
        $this->assertGreaterThanOrEqual(4, min($modules[1]));
        $this->assertGreaterThanOrEqual(4, min($modules[2]));
        $this->assertLessThan((int) $size[1] - 4, max($modules[1]));
        $this->assertLessThan((int) $size[1] - 4, max($modules[2]));
    }

    public function test_the_drawing_is_cached_by_its_value(): void
    {
        Cache::flush();

        $first = $this->render('<x-qr value="https://fevehan.com/hediye/7f3a9c" label="Hediye fişi" />');

        $this->assertTrue(Cache::has('qr:'.hash('sha256', 'https://fevehan.com/hediye/7f3a9c')));
        $this->assertSame($first, $this->render('<x-qr value="https://fevehan.com/hediye/7f3a9c" label="Hediye fişi" />'));
        $this->assertNotSame($first, $this->render('<x-qr value="https://fevehan.com/hediye/7f3a9d" label="Hediye fişi" />'));
    }
}
