<?php

namespace Tests\Feature\Pages\Legal;

use App\Domain\Content\HtmlSanitizer;
use Illuminate\Support\HtmlString;
use Tests\TestCase;

/**
 * The allow list for rich text (App\Domain\Content\HtmlSanitizer): the
 * store's own markup in the legal texts survives as it is, anything that
 * can run code or break the page does not.
 */
class HtmlSanitizerTest extends TestCase
{
    private HtmlSanitizer $sanitizer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sanitizer = new HtmlSanitizer;
    }

    public function test_every_seeded_legal_text_survives_unchanged(): void
    {
        $rows = json_decode((string) file_get_contents(database_path('data/seed/pages.json')), true, flags: JSON_THROW_ON_ERROR);
        $checked = 0;

        foreach ($rows as $row) {
            foreach ((array) $row['body'] as $locale => $body) {
                $this->assertSame($this->normalize($body), $this->normalize($this->sanitizer->clean($body)), "{$row['key']} ({$locale})");
                $checked++;
            }
        }

        $this->assertSame(34, $checked);
    }

    public function test_scripts_handlers_and_dangerous_addresses_are_removed(): void
    {
        $clean = $this->sanitizer->clean(
            '<p onclick="steal()" style="color:red">Merhaba<script>alert(1)</script>'
            .'<a href="javascript:alert(1)">a</a><a href=" JaVa&#x09;script:alert(2)">b</a><a href="vbscript:x">c</a>'
            .'<img src="data:image/svg+xml,x" onerror="alert(3)" alt="görsel"><span data-href="javascript:alert(4)">d</span></p>'
        );

        $this->assertSame('<p>Merhaba<a>a</a><a>b</a><a>c</a><img alt="görsel"><span>d</span></p>', $clean);
    }

    public function test_embedded_content_forms_and_foreign_elements_are_removed_with_their_content(): void
    {
        $clean = $this->sanitizer->clean(
            '<p>Metin</p><iframe src="https://example.com">x</iframe><style>p{}</style><form action="/x"><input type="checkbox"></form>'
            .'<math><mi>x</mi></math><object data="x"></object><template><p>gizli</p></template><!-- not -->'
        );

        $this->assertSame('<p>Metin</p>', $clean);
    }

    public function test_unknown_elements_are_unwrapped_and_the_page_heading_is_not_repeated(): void
    {
        $this->assertSame(
            '<p>Kalın <span>metin</span></p>Başlık',
            $this->sanitizer->clean('<p>Kalın <font color="red"><span>metin</span></font></p><h1>Başlık</h1>')
        );
    }

    public function test_only_sprite_icons_survive_inside_svg(): void
    {
        $clean = $this->sanitizer->clean(
            '<svg class="icon" aria-hidden="true" onload="x()"><use href="/assets/icons.svg#alert"/></svg>'
            .'<svg><use href="https://evil.example/s.svg#x"/><script>alert(1)</script><foreignObject><p>x</p></foreignObject></svg>'
        );

        $this->assertSame('<svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#alert"></use></svg><svg><use></use></svg>', $clean);
    }

    public function test_controls_are_limited_to_buttons_choices_and_switches(): void
    {
        $clean = $this->sanitizer->clean(
            '<button type="submit" formaction="/x" command="show-modal" commandfor="cookie-settings">Aç</button>'
            .'<input type="text" name="q"><input type="password" name="p"><input class="switch__input" type="checkbox" name="shortcuts" checked>'
            .'<textarea>x</textarea><select><option>1</option></select>'
        );

        $this->assertSame('<button type="button" command="show-modal" commandfor="cookie-settings">Aç</button><input class="switch__input" type="checkbox" name="shortcuts" checked>', $clean);
    }

    public function test_links_opening_a_new_tab_get_noopener_and_other_targets_are_dropped(): void
    {
        $this->assertSame(
            '<a href="https://www.iys.org.tr/" target="_blank" rel="external noopener">İYS</a><a href="/iletisim/">İletişim</a><a href="mailto:info@fevehan.com">E-posta</a><a href="tel:+908500000000">Telefon</a>',
            $this->sanitizer->clean('<a href="https://www.iys.org.tr/" target="_blank" rel="external">İYS</a><a href="/iletisim/" target="_top">İletişim</a><a href="mailto:info@fevehan.com">E-posta</a><a href="tel:+908500000000">Telefon</a>')
        );
    }

    public function test_the_result_is_always_well_formed(): void
    {
        $this->assertSame('<div><p>Açık kalan</p></div>', $this->sanitizer->clean('<div><p>Açık kalan</div></article></main>'));
        $this->assertSame('', $this->sanitizer->clean(null));
        $this->assertInstanceOf(HtmlString::class, $this->sanitizer->html('<p>x</p>'));
    }

    /** The same markup however it is written: self-closing use, the no-break space as a character. */
    private function normalize(string $html): string
    {
        $html = (string) preg_replace('#<use ([^>]*?)/>#', '<use $1></use>', $html);

        return str_replace('&nbsp;', "\u{00A0}", $html);
    }
}
