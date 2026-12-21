<?php

namespace Tests\Feature\Content;

use App\Domain\Content\CompanyTokens;
use Tests\TestCase;

class CompanyTokensTest extends TestCase
{
    public function test_the_company_details_are_filled_from_the_single_source(): void
    {
        config(['shop.company.legal' => 'Deneme A.Ş.', 'shop.company.phone' => '0850 111 22 33']);

        $html = CompanyTokens::fill('<p>[[company.legal]] · [[company.phone_nbsp]] · [[company.email]]</p>');

        $this->assertStringContainsString('Deneme A.Ş.', $html);
        $this->assertStringContainsString("0850\u{00A0}111\u{00A0}22\u{00A0}33", $html);
        $this->assertStringNotContainsString('[[company.', $html);
    }

    public function test_a_text_without_tokens_is_left_alone(): void
    {
        $this->assertSame('<p>Merhaba</p>', CompanyTokens::fill('<p>Merhaba</p>'));
    }
}
