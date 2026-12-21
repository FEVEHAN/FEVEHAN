<?php

namespace Tests\Unit;

use App\Http\Middleware\TidyHtml;
use PHPUnit\Framework\TestCase;

class TidyHtmlTest extends TestCase
{
    public function test_the_framework_output_meets_the_html_rules(): void
    {
        $html = "<link rel=\"stylesheet\" href=\"/a.css\" />\n<input type=\"hidden\" name=\"_token\" value=\"x\" autocomplete=\"off\">   \n<input type=\"search\" autocomplete=\"off\">\n<a href=\"tel:1\">0850\u{00A0}000\u{00A0}00\u{00A0}00</a>\n<script>var a = \"1\u{00A0}2\";</script>";

        $tidy = TidyHtml::tidy($html);

        $this->assertStringContainsString('<link rel="stylesheet" href="/a.css">', $tidy);
        $this->assertStringContainsString('<input type="hidden" name="_token" value="x">'."\n", $tidy);
        $this->assertStringContainsString('<input type="search" autocomplete="off">', $tidy, 'only the hidden field loses it');
        $this->assertStringContainsString('0850&nbsp;000&nbsp;00&nbsp;00', $tidy);
        $this->assertStringContainsString("1\u{00A0}2", $tidy, 'scripts stay as written');
    }

    public function test_preformatted_text_keeps_its_blanks(): void
    {
        $this->assertSame("<pre>a  \nb</pre>", TidyHtml::tidy("<pre>a  \nb</pre>"));
    }
}
